<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Frontend;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Moderation\Moderation_Service;
use CrecheAdoree\Directory\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Résout le contexte front-end des pages /creche/... , gère les balises SEO head,
 * les assets conditionnels et le rendu SSR via le wrapper Etch V8.
 */
final class Template_Loader {

	private static ?self $instance = null;

	/** @var array<string, mixed>|null */
	private ?array $context = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'template_redirect', array( $this, 'resolve_context' ), 20 );
		add_filter( 'template_include', array( $this, 'include_template' ), 99 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_action( 'admin_bar_menu', array( $this, 'add_admin_bar_links' ), 85 );
		add_filter( 'pre_get_document_title', array( $this, 'filter_document_title' ), 99 );
		add_action( 'wp_head', array( $this, 'render_seo_head' ), 1 );
		add_filter( 'slim_seo_meta_title', array( $this, 'filter_slim_seo_title' ), 99 );
		add_filter( 'slim_seo_canonical_url', array( $this, 'filter_slim_seo_canonical' ), 99 );
		add_filter( 'slim_seo_meta_description', array( $this, 'filter_slim_seo_description' ), 99 );
		add_filter( 'slim_seo_robots_index', array( $this, 'filter_slim_seo_robots_index' ), 99 );
		add_filter( 'slim_seo_open_graph_title', array( $this, 'filter_slim_seo_title' ), 99 );
		add_filter( 'slim_seo_open_graph_description', array( $this, 'filter_slim_seo_og_description' ), 99 );
		add_filter( 'slim_seo_open_graph_url', array( $this, 'filter_slim_seo_og_url' ), 99 );
		add_filter( 'slim_seo_open_graph_type', array( $this, 'filter_slim_seo_og_type' ), 99 );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	public function get_context(): ?array {
		return $this->context;
	}

	public function resolve_context(): void {
		if ( is_admin() || is_404() ) {
			return;
		}

		$view = (string) get_query_var( 'cad_view', '' );
		if ( $view === '' ) {
			return;
		}

		$villes  = new Ville_Repository();
		$creches = new Creche_Repository();

		if ( $view === 'search' ) {
			$q     = isset( $_GET['q'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['q'] ) ) : '';
			$lat   = isset( $_GET['lat'] ) && is_numeric( $_GET['lat'] ) ? (float) $_GET['lat'] : null;
			$lng   = isset( $_GET['lng'] ) && is_numeric( $_GET['lng'] ) ? (float) $_GET['lng'] : null;
			$rayon = isset( $_GET['rayon'] ) ? (int) $_GET['rayon'] : 10;
			$rayon = in_array( $rayon, array( 5, 10, 20, 30 ), true ) ? $rayon : 10;
			$type  = isset( $_GET['type'] ) ? sanitize_key( (string) wp_unslash( $_GET['type'] ) ) : '';
			$type  = in_array( $type, array( 'creche_collective', 'micro_creche' ), true ) ? $type : '';

			// Toute URL /creche/ avec paramètres (recherche, utm_*, fbclid…) est noindex + canonique vers /creche/.
			$has_params = ! empty( $_GET );
			$results    = array();
			if ( $lat !== null && $lng !== null && $lat !== 0.0 && $lng !== 0.0 ) {
				$results = $creches->search_radius( $lat, $lng, (float) $rayon, $type !== '' ? $type : null, 100 );
			} elseif ( $q !== '' || $type !== '' ) {
				$results = $creches->search_text( $q, $type !== '' ? $type : null, 80 );
			}

			$this->context = array(
				'view'         => 'search',
				'title'        => 'Rechercher une crèche en France | Crèche Adorée',
				'description'  => 'Trouvez une place en crèche ou micro-crèche parmi notre réseau de partenaires partout en France. Recherche par ville, adresse et rayon.',
				'canonical'    => home_url( '/creche/' ),
				'noindex'      => $has_params,
				'has_map'      => true,
				'query'        => array(
					'q'     => $q,
					'lat'   => $lat,
					'lng'   => $lng,
					'rayon' => $rayon,
					'type'  => $type,
				),
				'has_params'   => $has_params,
				'results'      => $results,
				'departments'  => $villes->get_active_departments(),
				'total_online' => (int) ( $creches->get_stats()['en_ligne'] ?? 0 ),
			);
			return;
		}

		if ( $view === 'departement' ) {
			$dept_slug = (string) get_query_var( 'cad_dept', '' );
			$dept      = Departments_Data::get_by_slug( $dept_slug );
			if ( ! $dept ) {
				return;
			}

			$grouped = $villes->get_active_villes_by_dept_grouped( $dept['code'] );
			if ( empty( $grouped['arrondissements'] ) && empty( $grouped['standard'] ) ) {
				return;
			}

			$in_dept = Departments_Data::in_label( $dept['code'] );

			$this->context = array(
				'view'        => 'departement',
				'title'       => sprintf( 'Crèches %s : liste des villes | Crèche Adorée', $in_dept ),
				'description' => sprintf( 'Découvrez les établissements et arrondissements ou villes disposant de crèches et micro-crèches %s (%s) : adresses et inscription en ligne.', $in_dept, $dept['code'] ),
				'canonical'   => home_url( '/creche/' . $dept['slug'] . '/' ),
				'noindex'     => false,
				'has_map'     => false,
				'dept'        => $dept,
				'grouped'     => $grouped,
			);
			return;
		}

		if ( $view === 'ville' ) {
			$dept_slug  = (string) get_query_var( 'cad_dept', '' );
			$ville_slug = (string) get_query_var( 'cad_ville', '' );
			$dept       = Departments_Data::get_by_slug( $dept_slug );
			$ville      = $villes->find_by_slug( $ville_slug );
			if ( ! $dept || ! $ville ) {
				return;
			}

			$is_plm_parent   = ! empty( $ville->is_plm_parent );
			$arrondissements = $is_plm_parent ? $villes->get_active_arrondissements( (int) $ville->id ) : array();
			$ville_creches   = $is_plm_parent ? array() : $creches->get_by_ville( (int) $ville->id, true );
			$parent_ville    = ! empty( $ville->ville_mere_id ) ? $villes->find_by_id( (int) $ville->ville_mere_id ) : null;
			$nearby_villes   = $villes->get_nearby_active_villes( $ville, 12 );
			$limitrophes     = ( ! $is_plm_parent && count( $ville_creches ) === 1 )
				? $creches->get_nearby_outside_ville( $ville, 15.0, 6 )
				: array();

			$count        = count( $ville_creches );
			$creches_lbl  = Departments_Data::pluralize( $count, 'crèche', 'crèches' );
			$etab_lbl     = Departments_Data::pluralize( $count, 'crèche et micro-crèche', 'crèches et micro-crèches' );
			$title        = $is_plm_parent
				? sprintf( 'Crèche à %s : arrondissements | Crèche Adorée', $ville->nom )
				: sprintf( 'Crèche à %s (%s) : %s et micro-crèches | Crèche Adorée', $ville->nom, $ville->code_postal_principal, $creches_lbl );
			$desc         = $is_plm_parent
				? sprintf( 'Trouvez une crèche ou micro-crèche à %s par arrondissement : liste complète et inscription en ligne.', $ville->nom )
				: ( ! empty( $ville->meta_description )
					? (string) $ville->meta_description
					: sprintf( 'Découvrez %s à %s (%s) : carte interactive, adresses et inscription en ligne.', $etab_lbl, $ville->nom, $ville->code_postal_principal ) );

			$this->context = array(
				'view'            => 'ville',
				'title'           => $title,
				'description'     => $desc,
				'canonical'       => home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' ),
				'noindex'         => false,
				'has_map'         => ! $is_plm_parent,
				'dept'            => $dept,
				'ville'           => $ville,
				'parent_ville'    => $parent_ville,
				'is_plm_parent'   => $is_plm_parent,
				'arrondissements' => $arrondissements,
				'creches'         => $ville_creches,
				'nearby_villes'   => $nearby_villes,
				'limitrophes'     => $limitrophes,
			);
			return;
		}

		if ( in_array( $view, array( 'mod_add', 'mod_edit', 'mod_delete' ), true ) ) {
			// Les formulaires embarquent un nonce : ils ne doivent jamais être servis depuis un cache de pages.
			nocache_headers();
			$req_map = array(
				'mod_add'    => 'add',
				'mod_edit'   => 'edit',
				'mod_delete' => 'delete',
			);
			$req_type = $req_map[ $view ];
			$creche   = null;
			$ville    = null;
			$dept     = null;

			if ( $view !== 'mod_add' ) {
				$code_slug = (string) get_query_var( 'cad_code_c', '' );
				$creche    = $creches->find_by_slug( $code_slug );
				if ( ! $creche || $creche->statut !== 'en_ligne' ) {
					return;
				}
				$ville = $villes->find_by_id( (int) $creche->ville_id );
				$dept  = $ville ? Departments_Data::get_by_code( (string) $ville->departement_code ) : null;
			}

			$form_result = null;
			$post_values = array();
			if ( $_SERVER['REQUEST_METHOD'] === 'POST' && ! empty( $_POST['cad_mod_nonce'] ) ) {
				$nonce = sanitize_text_field( (string) wp_unslash( $_POST['cad_mod_nonce'] ) );
				if ( wp_verify_nonce( $nonce, 'cad_mod_form_' . $req_type ) ) {
					$post_values = wp_unslash( $_POST );
					$form_result = Moderation_Service::instance()->submit_request( $req_type, $creche, $post_values );
				} else {
					$form_result = array( 'ok' => false, 'error' => 'Session expirée, merci de recharger la page et réessayer.', 'request_id' => 0 );
				}
			}

			$title_map = array(
				'add'    => 'Proposer une nouvelle crèche | Crèche Adorée',
				'edit'   => sprintf( 'Proposer une modification — %s | Crèche Adorée', $creche ? $creche->nom : '' ),
				'delete' => sprintf( 'Signaler une fermeture — %s | Crèche Adorée', $creche ? $creche->nom : '' ),
			);

			$this->context = array(
				'view'          => $view,
				'request_type'  => $req_type,
				'title'         => $title_map[ $req_type ],
				'description'   => 'Formulaire de contribution annuaire Crèche Adorée (soumis à validation avant publication).',
				'canonical'     => $view === 'mod_add'
					? home_url( '/creche/proposer/' )
					: home_url( '/creche/' . ( $req_type === 'edit' ? 'modifier' : 'supprimer' ) . '/' . ( $creche ? $creche->slug : '' ) . '/' ),
				'noindex'       => true,
				'robots_content'=> 'noindex, nofollow',
				'has_map'       => false,
				'has_turnstile' => trim( (string) Settings::get( 'turnstile_site_key', '' ) ) !== '',
				'creche'        => $creche,
				'ville'         => $ville,
				'dept'          => $dept,
				'form_result'   => $form_result,
				'post_values'   => $post_values,
			);
			return;
		}

		if ( $view === 'fiche' ) {
			$code_slug = (string) get_query_var( 'cad_code_c', '' );
			$creche    = $creches->find_by_slug( $code_slug );
			if ( ! $creche || $creche->statut !== 'en_ligne' ) {
				return;
			}

			$ville = $villes->find_by_id( (int) $creche->ville_id );
			$dept  = $ville ? Departments_Data::get_by_code( (string) $ville->departement_code ) : null;
			if ( ! $ville || ! $dept ) {
				return;
			}

			$parent_ville = ! empty( $ville->ville_mere_id ) ? $villes->find_by_id( (int) $ville->ville_mere_id ) : null;
			$nearby       = $creches->get_nearby( $creche, 6 );
			$short_type   = $creche->type_etablissement === 'micro_creche' ? 'Micro-crèche' : 'Crèche';
			$cap_part     = $creche->capacite !== null ? sprintf( ', %d places', (int) $creche->capacite ) : '';
			$has_gps      = $creche->latitude !== null && $creche->longitude !== null;

			$desc = ! empty( $creche->meta_description )
				? (string) $creche->meta_description
				: sprintf( '%s %s à %s (%s)%s. Informations pratiques, horaires et inscription en ligne avec Crèche Adorée.', $short_type, $creche->nom, $creche->ville_nom, $creche->code_postal, $cap_part );

			$this->context = array(
				'view'         => 'fiche',
				'title'        => sprintf( '%s %s à %s (%s) | Crèche Adorée', $short_type, $creche->nom, $creche->ville_nom, $creche->code_postal ),
				'description'  => $desc,
				'canonical'    => home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' . $creche->slug . '/' ),
				'noindex'      => false,
				'has_map'      => $has_gps,
				'dept'         => $dept,
				'ville'        => $ville,
				'parent_ville' => $parent_ville,
				'creche'       => $creche,
				'short_type'   => $short_type,
				'nearby'       => $nearby,
			);
		}
	}

	public function include_template( string $template ): string {
		if ( $this->context === null || is_404() ) {
			return $template;
		}
		if ( isset( $GLOBALS['wp_query'] ) && $GLOBALS['wp_query'] instanceof \WP_Query ) {
			$GLOBALS['wp_query']->max_num_pages = 1;
		}
		return CAD_PLUGIN_DIR . 'templates/wrapper.php';
	}

	public function enqueue_assets(): void {
		if ( $this->context === null || is_404() ) {
			return;
		}

		wp_enqueue_style(
			'cad-directory',
			CAD_PLUGIN_URL . 'assets/css/directory.css',
			array(),
			CAD_VERSION
		);

		if ( ! empty( $this->context['has_map'] ) || in_array( $this->context['view'], array( 'search', 'departement', 'ville' ), true ) ) {
			wp_enqueue_script(
				'cad-directory-map',
				CAD_PLUGIN_URL . 'assets/js/directory-map.js',
				array(),
				CAD_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);

			$config = array(
				'restUrl'          => esc_url_raw( rest_url( 'cad/v1' ) ),
				'searchUrl'        => esc_url_raw( home_url( '/creche/' ) ),
				'ignTileUrl'       => (string) Settings::get( 'ign_tile_url' ),
				'banCompletionUrl' => (string) Settings::get( 'ban_completion_url' ),
				'banGeocodeUrl'    => (string) Settings::get( 'ban_geocode_url' ),
			);

			wp_add_inline_script(
				'cad-directory-map',
				'window.CAD_CONFIG = ' . wp_json_encode( $config ) . ';',
				'before'
			);
		}

		if ( ! empty( $this->context['has_turnstile'] ) ) {
			wp_enqueue_script(
				'cad-turnstile',
				'https://challenges.cloudflare.com/turnstile/v0/api.js',
				array(),
				null,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	public function add_admin_bar_links( \WP_Admin_Bar $bar ): void {
		if ( is_admin() || ! current_user_can( 'manage_options' ) || $this->context === null ) {
			return;
		}

		$view = (string) ( $this->context['view'] ?? '' );

		if ( $view === 'fiche' && ! empty( $this->context['creche']->id ) ) {
			$bar->add_node(
				array(
					'id'    => 'cad-edit-current',
					'title' => __( 'Modifier cette crèche', 'creche-adoree-directory' ),
					'href'  => admin_url( 'admin.php?page=cad-creches&action=edit&id=' . (int) $this->context['creche']->id ),
				)
			);
			if ( ! empty( $this->context['ville']->id ) ) {
				$bar->add_node(
					array(
						'id'     => 'cad-edit-ville',
						'parent' => 'cad-edit-current',
						'title'  => __( 'Éditer la ville (SEO)', 'creche-adoree-directory' ),
						'href'   => admin_url( 'admin.php?page=cad-villes&action=edit&id=' . (int) $this->context['ville']->id ),
					)
				);
			}
			return;
		}

		if ( $view === 'ville' && ! empty( $this->context['ville']->id ) ) {
			$bar->add_node(
				array(
					'id'    => 'cad-edit-current',
					'title' => __( 'Éditer cette ville (SEO)', 'creche-adoree-directory' ),
					'href'  => admin_url( 'admin.php?page=cad-villes&action=edit&id=' . (int) $this->context['ville']->id ),
				)
			);
			$bar->add_node(
				array(
					'id'     => 'cad-manage-creches',
					'parent' => 'cad-edit-current',
					'title'  => __( 'Voir les crèches du département', 'creche-adoree-directory' ),
					'href'   => admin_url( 'admin.php?page=cad-creches&dept=' . rawurlencode( (string) ( $this->context['dept']['code'] ?? '' ) ) ),
				)
			);
			return;
		}

		if ( in_array( $view, array( 'departement', 'search' ), true ) ) {
			$dept_code = (string) ( $this->context['dept']['code'] ?? '' );
			$bar->add_node(
				array(
					'id'    => 'cad-edit-current',
					'title' => __( 'Gérer l\'annuaire', 'creche-adoree-directory' ),
					'href'  => admin_url( 'admin.php?page=cad-creches' . ( $dept_code !== '' ? '&dept=' . rawurlencode( $dept_code ) : '' ) ),
				)
			);
			$bar->add_node(
				array(
					'id'     => 'cad-manage-villes',
					'parent' => 'cad-edit-current',
					'title'  => __( 'Villes & Textes SEO', 'creche-adoree-directory' ),
					'href'   => admin_url( 'admin.php?page=cad-villes' . ( $dept_code !== '' ? '&dept=' . rawurlencode( $dept_code ) : '' ) ),
				)
			);
		}
	}

	public function filter_document_title( string $title ): string {
		if ( $this->context !== null && ! empty( $this->context['title'] ) ) {
			return (string) $this->context['title'];
		}
		return $title;
	}

	public function render_seo_head(): void {
		if ( $this->context === null || is_404() ) {
			return;
		}
		if ( ! empty( $this->context['description'] ) ) {
			printf( '<meta name="description" content="%s" />' . "\n", esc_attr( (string) $this->context['description'] ) );
		}
		if ( ! empty( $this->context['canonical'] ) ) {
			printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( (string) $this->context['canonical'] ) );
		}
		if ( ! empty( $this->context['noindex'] ) ) {
			$robots = (string) ( $this->context['robots_content'] ?? 'noindex, follow' );
			printf( '<meta name="robots" content="%s" />' . "\n", esc_attr( $robots ) );
		}
	}

	public function filter_slim_seo_title( string $title ): string {
		if ( $this->context !== null && ! empty( $this->context['title'] ) ) {
			return (string) $this->context['title'];
		}
		return $title;
	}

	public function filter_slim_seo_canonical( string $url ): string {
		return $this->context !== null ? '' : $url;
	}

	public function filter_slim_seo_description( string $desc ): string {
		return $this->context !== null ? '' : $desc;
	}

	public function filter_slim_seo_og_description( string $desc ): string {
		if ( $this->context !== null && ! empty( $this->context['description'] ) ) {
			return (string) $this->context['description'];
		}
		return $desc;
	}

	public function filter_slim_seo_og_url( string $url ): string {
		if ( $this->context !== null && ! empty( $this->context['canonical'] ) ) {
			return (string) $this->context['canonical'];
		}
		return $url;
	}

	public function filter_slim_seo_og_type( string $type ): string {
		if ( $this->context !== null ) {
			return 'website';
		}
		return $type;
	}

	public function filter_slim_seo_robots_index( mixed $index ): mixed {
		if ( $this->context !== null && ! empty( $this->context['noindex'] ) ) {
			return false;
		}
		return $index;
	}
}
