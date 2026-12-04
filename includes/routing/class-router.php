<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Routing;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Ville_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Routeur d'URLs /creche/... et gestionnaire des redirections 301 / 410.
 */
final class Router {

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'init', array( self::class, 'register_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_request' ), 1 );
	}

	public static function register_rewrite_rules(): void {
		add_rewrite_rule(
			'^creche/?$',
			'index.php?cad_view=search',
			'top'
		);
		add_rewrite_rule(
			'^creche/proposer/?$',
			'index.php?cad_view=mod_add',
			'top'
		);
		add_rewrite_rule(
			'^creche/modifier/([^/]+)/?$',
			'index.php?cad_view=mod_edit&cad_code_c=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^creche/supprimer/([^/]+)/?$',
			'index.php?cad_view=mod_delete&cad_code_c=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^creche/([^/]+)/?$',
			'index.php?cad_view=departement&cad_dept=$matches[1]',
			'top'
		);
		add_rewrite_rule(
			'^creche/([^/]+)/([^/]+)/?$',
			'index.php?cad_view=ville&cad_dept=$matches[1]&cad_ville=$matches[2]',
			'top'
		);
		add_rewrite_rule(
			'^creche/([^/]+)/([^/]+)/([^/]+)/?$',
			'index.php?cad_view=fiche&cad_dept=$matches[1]&cad_ville=$matches[2]&cad_code_c=$matches[3]',
			'top'
		);
	}

	/**
	 * @param array<int, string> $vars
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'cad_view';
		$vars[] = 'cad_dept';
		$vars[] = 'cad_ville';
		$vars[] = 'cad_code_c';
		return $vars;
	}

	/**
	 * Intercepte les redirections 301/410, la casse et les accès aux fiches/villes hors ligne.
	 */
	public function handle_request(): void {
		if ( is_admin() ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( (string) $_SERVER['REQUEST_URI'] ) : '/';
		$raw_path    = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$norm_path   = Slugger::normalize_path( $raw_path );

		// 1) Vérifie d'abord la table des redirections 301 / 410 (en 1 seul saut).
		$redirects = new Redirect_Repository();
		$rule      = $redirects->find_by_source( $norm_path );
		if ( $rule ) {
			if ( (int) $rule->status_code === 410 ) {
				status_header( 410 );
				nocache_headers();
				wp_die(
					esc_html__( 'Cette page a été définitivement supprimée.', 'creche-adoree-directory' ),
					esc_html__( 'Contenu supprimé (410)', 'creche-adoree-directory' ),
					array( 'response' => 410 )
				);
			}
			if ( ! empty( $rule->target_path ) ) {
				wp_safe_redirect( home_url( (string) $rule->target_path ), 301 );
				exit;
			}
		}

		$view = (string) get_query_var( 'cad_view', '' );
		if ( $view === '' ) {
			return;
		}

		// 2) Normalisation 301 de casse sur les URLs /creche/... (ex. /C0147/ -> /c0147/).
		if ( $raw_path !== $norm_path && str_starts_with( $norm_path, '/creche/' ) ) {
			$qs  = (string) wp_parse_url( $request_uri, PHP_URL_QUERY );
			$url = home_url( $norm_path ) . ( $qs !== '' ? '?' . $qs : '' );
			wp_safe_redirect( $url, 301 );
			exit;
		}

		$villes  = new Ville_Repository();
		$creches = new Creche_Repository();

		if ( in_array( $view, array( 'mod_edit', 'mod_delete' ), true ) ) {
			$code_slug = (string) get_query_var( 'cad_code_c', '' );
			$creche    = $creches->find_by_slug( $code_slug );
			if ( ! $creche || $creche->statut !== 'en_ligne' ) {
				$this->send_404();
				return;
			}
			return;
		}

		if ( $view === 'departement' ) {
			$dept_slug = (string) get_query_var( 'cad_dept', '' );
			$dept      = Departments_Data::get_by_slug( $dept_slug );
			if ( ! $dept || count( $villes->get_active_villes_by_dept( $dept['code'] ) ) === 0 ) {
				$this->send_404();
				return;
			}
			return;
		}

		if ( $view === 'ville' ) {
			$dept_slug  = (string) get_query_var( 'cad_dept', '' );
			$ville_slug = (string) get_query_var( 'cad_ville', '' );
			$dept       = Departments_Data::get_by_slug( $dept_slug );
			$ville      = $villes->find_by_slug( $ville_slug );

			if ( ! $dept || ! $ville || $ville->departement_code !== $dept['code'] ) {
				$this->send_404();
				return;
			}

			if ( ! empty( $ville->is_plm_parent ) ) {
				if ( count( $villes->get_active_arrondissements( (int) $ville->id ) ) === 0 ) {
					$this->send_404();
					return;
				}
			} elseif ( count( $creches->get_by_ville( (int) $ville->id, true ) ) === 0 ) {
				$this->send_404();
				return;
			}
			return;
		}

		if ( $view === 'fiche' ) {
			$dept_slug  = (string) get_query_var( 'cad_dept', '' );
			$ville_slug = (string) get_query_var( 'cad_ville', '' );
			$code_slug  = (string) get_query_var( 'cad_code_c', '' );

			$creche = $creches->find_by_slug( $code_slug );
			if ( ! $creche || $creche->statut !== 'en_ligne' ) {
				$this->send_404();
				return;
			}

			$ville = $villes->find_by_id( (int) $creche->ville_id );
			$dept  = $ville ? Departments_Data::get_by_code( (string) $ville->departement_code ) : null;
			if ( ! $ville || ! $dept ) {
				$this->send_404();
				return;
			}

			// Vérifie la cohérence de la hiérarchie URL ; si le slug ville/dépt ne correspond pas, redirige en 301 vers le chemin canonique.
			if ( $dept['slug'] !== Slugger::slugify( $dept_slug ) || $ville->slug !== Slugger::slugify( $ville_slug ) ) {
				$canonical = $creches->build_public_path( $creche, $ville );
				if ( $canonical !== '' ) {
					wp_safe_redirect( home_url( $canonical ), 301 );
					exit;
				}
			}
		}
	}

	private function send_404(): void {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
