<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Rest;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Schema;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints REST légers pour le chargement des marqueurs par zone visible (bbox) et la recherche par rayon.
 */
final class Directory_Rest {

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			'cad/v1',
			'/markers',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_markers' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'cad/v1',
			'/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'search' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	public function get_markers( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$min_lat  = (float) $request->get_param( 'min_lat' );
		$max_lat  = (float) $request->get_param( 'max_lat' );
		$min_lng  = (float) $request->get_param( 'min_lng' );
		$max_lng  = (float) $request->get_param( 'max_lng' );
		$type     = sanitize_key( (string) $request->get_param( 'type' ) );
		$ville_id = (int) $request->get_param( 'ville_id' );
		$limit    = max( 1, min( 500, (int) ( $request->get_param( 'limit' ) ?: 300 ) ) );

		$creches_table = Schema::creches_table();
		$villes_table  = Schema::villes_table();

		$where  = array(
			"c.statut = 'en_ligne'",
			'c.latitude IS NOT NULL',
			'c.longitude IS NOT NULL',
		);
		$params = array();

		if ( $ville_id > 0 ) {
			$where[]  = 'c.ville_id = %d';
			$params[] = $ville_id;
		} else {
			if ( $min_lat === 0.0 && $max_lat === 0.0 ) {
				return new WP_REST_Response( array( 'markers' => array() ), 200 );
			}
			$where[]  = 'c.latitude BETWEEN %f AND %f';
			$where[]  = 'c.longitude BETWEEN %f AND %f';
			$params[] = min( $min_lat, $max_lat );
			$params[] = max( $min_lat, $max_lat );
			$params[] = min( $min_lng, $max_lng );
			$params[] = max( $min_lng, $max_lng );
		}

		if ( in_array( $type, array( 'creche_collective', 'micro_creche' ), true ) ) {
			$where[]  = 'c.type_etablissement = %s';
			$params[] = $type;
		}

		$params[] = $limit;

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.id, c.code_c, c.slug, c.nom, c.adresse, c.code_postal, c.ville_nom, v.departement_code,
				        c.type_etablissement, c.type_libelle, c.latitude, c.longitude, c.is_partenaire,
				        v.slug AS ville_slug
				 FROM {$creches_table} c
				 INNER JOIN {$villes_table} v ON v.id = c.ville_id
				 WHERE " . implode( ' AND ', $where ) . '
				 LIMIT %d',
				...$params
			)
		);

		return new WP_REST_Response( array( 'markers' => self::format_markers( $rows ) ), 200 );
	}

	public function search( WP_REST_Request $request ): WP_REST_Response {
		$lat   = (float) $request->get_param( 'lat' );
		$lng   = (float) $request->get_param( 'lng' );
		$rayon = (float) ( $request->get_param( 'rayon' ) ?: 10 );
		$rayon = in_array( (int) $rayon, array( 5, 10, 20, 30 ), true ) ? $rayon : 10.0;
		$type  = sanitize_key( (string) $request->get_param( 'type' ) );
		$type  = in_array( $type, array( 'creche_collective', 'micro_creche' ), true ) ? $type : null;
		$limit = max( 1, min( 150, (int) ( $request->get_param( 'limit' ) ?: 60 ) ) );

		if ( $lat === 0.0 || $lng === 0.0 ) {
			return new WP_REST_Response( array( 'results' => array() ), 200 );
		}

		$rows = ( new Creche_Repository() )->search_radius( $lat, $lng, $rayon, $type, $limit );
		return new WP_REST_Response( array( 'results' => self::format_markers( $rows ) ), 200 );
	}

	/**
	 * @param array<int, object> $rows
	 * @return array<int, array<string, mixed>>
	 */
	public static function format_markers( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			if ( $r->latitude === null || $r->longitude === null ) {
				continue;
			}
			$dept = Departments_Data::get_by_code( (string) $r->departement_code );
			if ( ! $dept || empty( $r->ville_slug ) ) {
				continue;
			}
			$url   = home_url( '/creche/' . $dept['slug'] . '/' . $r->ville_slug . '/' . $r->slug . '/' );
			$out[] = array(
				'id'         => (int) $r->id,
				'code_c'     => (string) $r->code_c,
				'nom'        => (string) $r->nom,
				'type'       => (string) $r->type_etablissement,
				'type_label' => (string) ( $r->type_libelle !== '' ? $r->type_libelle : ( $r->type_etablissement === 'micro_creche' ? 'Micro-crèche' : 'Crèche collective' ) ),
				'adresse'    => (string) $r->adresse,
				'cp'         => (string) $r->code_postal,
				'ville'      => (string) $r->ville_nom,
				'lat'        => (float) $r->latitude,
				'lng'        => (float) $r->longitude,
				'partenaire' => ! empty( $r->is_partenaire ),
				'url'        => $url,
				'distance'   => isset( $r->distance_km ) ? round( (float) $r->distance_km, 1 ) : null,
			);
		}
		return $out;
	}
}
