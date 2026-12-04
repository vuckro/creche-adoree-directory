<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Seo;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Db\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Sitemaps XML segmentés (pages/articles/catégories Slim SEO + départements, villes et fiches en ligne).
 */
final class Sitemap_Generator {

	private const PER_PAGE = 5000;

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		// Priorité 10000 (> 9999 de Slim SEO) pour prendre la main sur /sitemap.xml en conservant les sous-sitemaps Slim SEO.
		add_action( 'init', array( self::class, 'register_rewrite_rules' ), 10000 );
		add_filter( 'query_vars', array( $this, 'register_query_vars' ) );
		add_action( 'template_redirect', array( $this, 'handle_request' ), -1 );
	}

	public static function register_rewrite_rules(): void {
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?cad_sitemap=index', 'top' );
		add_rewrite_rule( '^sitemaps\.xml$', 'index.php?cad_sitemap=alias_301', 'top' );
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?cad_sitemap=alias_301', 'top' );
		add_rewrite_rule( '^sitemap-departements\.xml$', 'index.php?cad_sitemap=departements', 'top' );
		add_rewrite_rule( '^sitemap-villes\.xml$', 'index.php?cad_sitemap=villes', 'top' );
		add_rewrite_rule( '^sitemap-creches-([0-9]+)\.xml$', 'index.php?cad_sitemap=creches&cad_sitemap_page=$matches[1]', 'top' );
	}

	/**
	 * @param array<int, string> $vars
	 * @return array<int, string>
	 */
	public function register_query_vars( array $vars ): array {
		$vars[] = 'cad_sitemap';
		$vars[] = 'cad_sitemap_page';
		return $vars;
	}

	public function handle_request(): void {
		$type = (string) get_query_var( 'cad_sitemap', '' );
		if ( $type === '' && (string) get_query_var( 'ss_sitemap', '' ) === 'index' ) {
			$type = 'index';
		}
		if ( $type === '' ) {
			return;
		}

		if ( $type === 'alias_301' ) {
			wp_safe_redirect( home_url( '/sitemap.xml' ), 301 );
			exit;
		}

		if ( $type === 'index' ) {
			$this->output_index();
			exit;
		}

		if ( $type === 'departements' ) {
			$this->output_departements();
			exit;
		}

		if ( $type === 'villes' ) {
			$this->output_villes();
			exit;
		}

		if ( $type === 'creches' ) {
			$page = max( 1, (int) get_query_var( 'cad_sitemap_page', 1 ) );
			$this->output_creches( $page );
			exit;
		}
	}

	private function send_xml_headers(): void {
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8', true );
		header( 'X-Robots-Tag: noindex, follow', true );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
	}

	private function format_lastmod( ?string $mysql_date ): string {
		if ( ! $mysql_date || str_starts_with( $mysql_date, '0000' ) ) {
			return '';
		}
		// Les dates sont stockées en heure locale (current_time) : conversion fuseau WordPress → W3C.
		$formatted = mysql2date( 'c', $mysql_date, false );
		return is_string( $formatted ) ? $formatted : '';
	}

	private function output_index(): void {
		global $wpdb;
		$c_table = Schema::creches_table();

		$online_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$c_table} WHERE statut = 'en_ligne'" );
		$last_global  = (string) $wpdb->get_var( "SELECT MAX(updated_at) FROM {$c_table} WHERE statut = 'en_ligne'" );
		$lastmod      = $this->format_lastmod( $last_global );

		$sitemaps = array(
			array( 'loc' => home_url( '/sitemap-post-type-page.xml' ), 'lastmod' => '' ),
			array( 'loc' => home_url( '/sitemap-post-type-post.xml' ), 'lastmod' => '' ),
			array( 'loc' => home_url( '/sitemap-taxonomy-category.xml' ), 'lastmod' => '' ),
		);

		if ( $online_count > 0 ) {
			$sitemaps[] = array( 'loc' => home_url( '/sitemap-departements.xml' ), 'lastmod' => $lastmod );
			$sitemaps[] = array( 'loc' => home_url( '/sitemap-villes.xml' ), 'lastmod' => $lastmod );
			$slices     = (int) ceil( $online_count / self::PER_PAGE );
			for ( $i = 1; $i <= $slices; $i++ ) {
				$sitemaps[] = array(
					'loc'     => home_url( sprintf( '/sitemap-creches-%d.xml', $i ) ),
					'lastmod' => $lastmod,
				);
			}
		}

		$this->send_xml_headers();
		echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $sitemaps as $sm ) {
			echo "\t<sitemap>\n";
			echo "\t\t<loc>" . esc_url( $sm['loc'] ) . "</loc>\n";
			if ( $sm['lastmod'] !== '' ) {
				echo "\t\t<lastmod>" . esc_html( $sm['lastmod'] ) . "</lastmod>\n";
			}
			echo "\t</sitemap>\n";
		}
		echo '</sitemapindex>';
	}

	private function output_departements(): void {
		global $wpdb;
		$c_table = Schema::creches_table();

		$rows = $wpdb->get_results(
			"SELECT departement_code, MAX(updated_at) AS last_mod
			 FROM {$c_table}
			 WHERE statut = 'en_ligne'
			 GROUP BY departement_code
			 ORDER BY departement_code ASC"
		);

		$global_mod = (string) $wpdb->get_var( "SELECT MAX(updated_at) FROM {$c_table} WHERE statut = 'en_ligne'" );

		$this->send_xml_headers();
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		if ( ! empty( $rows ) ) {
			$this->print_url_node( home_url( '/creche/' ), $this->format_lastmod( $global_mod ) );
		}

		foreach ( $rows as $row ) {
			$dept = Departments_Data::get_by_code( (string) $row->departement_code );
			if ( ! $dept ) {
				continue;
			}
			$this->print_url_node(
				home_url( '/creche/' . $dept['slug'] . '/' ),
				$this->format_lastmod( (string) $row->last_mod )
			);
		}

		echo '</urlset>';
	}

	private function output_villes(): void {
		global $wpdb;
		$v_table = Schema::villes_table();
		$c_table = Schema::creches_table();

		$villes = $wpdb->get_results(
			"SELECT v.id, v.slug, v.departement_code, v.ville_mere_id,
			        GREATEST(v.updated_at, MAX(c.updated_at)) AS last_mod
			 FROM {$v_table} v
			 INNER JOIN {$c_table} c ON c.ville_id = v.id AND c.statut = 'en_ligne'
			 GROUP BY v.id
			 ORDER BY v.departement_code ASC, v.slug ASC"
		);

		$parent_ids = array();
		foreach ( $villes as $v ) {
			if ( ! empty( $v->ville_mere_id ) ) {
				$pid = (int) $v->ville_mere_id;
				if ( ! isset( $parent_ids[ $pid ] ) || (string) $v->last_mod > $parent_ids[ $pid ] ) {
					$parent_ids[ $pid ] = (string) $v->last_mod;
				}
			}
		}

		$this->send_xml_headers();
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

		// Villes mères PLM actives (Paris / Lyon / Marseille).
		if ( ! empty( $parent_ids ) ) {
			$id_list = implode( ',', array_map( 'intval', array_keys( $parent_ids ) ) );
			$parents = $wpdb->get_results( "SELECT id, slug, departement_code, updated_at FROM {$v_table} WHERE id IN ({$id_list})" );
			foreach ( $parents as $pv ) {
				$dept = Departments_Data::get_by_code( (string) $pv->departement_code );
				if ( ! $dept ) {
					continue;
				}
				$lm = max( (string) $pv->updated_at, $parent_ids[ (int) $pv->id ] ?? '' );
				$this->print_url_node( home_url( '/creche/' . $dept['slug'] . '/' . $pv->slug . '/' ), $this->format_lastmod( $lm ) );
			}
		}

		foreach ( $villes as $v ) {
			$dept = Departments_Data::get_by_code( (string) $v->departement_code );
			if ( ! $dept ) {
				continue;
			}
			$this->print_url_node(
				home_url( '/creche/' . $dept['slug'] . '/' . $v->slug . '/' ),
				$this->format_lastmod( (string) $v->last_mod )
			);
		}

		echo '</urlset>';
	}

	private function output_creches( int $page ): void {
		global $wpdb;
		$c_table = Schema::creches_table();
		$v_table = Schema::villes_table();

		$offset = ( $page - 1 ) * self::PER_PAGE;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.slug, v.departement_code, c.updated_at, v.slug AS ville_slug
				 FROM {$c_table} c
				 INNER JOIN {$v_table} v ON v.id = c.ville_id
				 WHERE c.statut = 'en_ligne'
				 ORDER BY c.id ASC
				 LIMIT %d OFFSET %d",
				self::PER_PAGE,
				$offset
			)
		);

		if ( empty( $rows ) ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		$this->send_xml_headers();
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $rows as $row ) {
			$dept = Departments_Data::get_by_code( (string) $row->departement_code );
			if ( ! $dept || empty( $row->ville_slug ) ) {
				continue;
			}
			$this->print_url_node(
				home_url( '/creche/' . $dept['slug'] . '/' . $row->ville_slug . '/' . $row->slug . '/' ),
				$this->format_lastmod( (string) $row->updated_at )
			);
		}
		echo '</urlset>';
	}

	private function print_url_node( string $loc, string $lastmod ): void {
		echo "\t<url>\n";
		echo "\t\t<loc>" . esc_url( $loc ) . "</loc>\n";
		if ( $lastmod !== '' ) {
			echo "\t\t<lastmod>" . esc_html( $lastmod ) . "</lastmod>\n";
		}
		echo "\t</url>\n";
	}
}
