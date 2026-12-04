<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Db;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;

defined( 'ABSPATH' ) || exit;

/**
 * Accès aux données des Établissements (Crèches & Micro-crèches).
 */
final class Creche_Repository {

	public function find_by_id( int $id ): ?object {
		global $wpdb;
		$table = Schema::creches_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ) );
		return $row ?: null;
	}

	public function find_by_code_c( string $code_c ): ?object {
		global $wpdb;
		$table = Schema::creches_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE code_c = %s LIMIT 1", Slugger::normalize_code_c( $code_c ) )
		);
		return $row ?: null;
	}

	public function find_by_slug( string $slug ): ?object {
		global $wpdb;
		$table = Schema::creches_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", Slugger::code_c_slug( $slug ) )
		);
		return $row ?: null;
	}

	public function insert( array $data ): int {
		global $wpdb;
		$now = current_time( 'mysql' );

		$payload = array_merge(
			array(
				'statut'                   => 'hors_ligne',
				'etat_contractuel'         => '',
				'is_partenaire'            => 1,
				'gestionnaire'             => '',
				'franchise'                => '',
				'adresse'                  => '',
				'type_etablissement'       => 'creche_collective',
				'type_libelle'             => 'Crèche collective',
				'statut_juridique'         => '',
				'horaires'                 => '',
				'date_ouverture'           => '',
				'surface'                  => '',
				'coordonnees_verrouillees' => 0,
				'geocode_status'           => 'pending',
				'is_incomplete'            => 0,
				'created_at'               => $now,
				'updated_at'               => $now,
			),
			$data
		);

		if ( ( $payload['statut'] ?? 'hors_ligne' ) === 'en_ligne' && empty( $payload['published_at'] ) ) {
			$payload['published_at'] = $now;
		}

		$wpdb->insert( Schema::creches_table(), $payload );
		$id = (int) $wpdb->insert_id;

		$this->sync_nullable_columns( $id, $payload );
		return $id;
	}

	public function update( int $id, array $data ): bool {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql' );

		if ( ( $data['statut'] ?? '' ) === 'en_ligne' && empty( $data['published_at'] ) ) {
			$existing = $this->find_by_id( $id );
			if ( $existing && empty( $existing->published_at ) ) {
				$data['published_at'] = $data['updated_at'];
			}
		}

		$res = $wpdb->update(
			Schema::creches_table(),
			$data,
			array( 'id' => $id )
		);

		if ( $res !== false ) {
			$this->sync_nullable_columns( $id, $data );
		}

		return $res !== false;
	}

	public function delete( int $id ): bool {
		global $wpdb;
		$res = $wpdb->delete( Schema::creches_table(), array( 'id' => $id ), array( '%d' ) );
		return $res !== false;
	}

	/**
	 * Assure les vrais NULL SQL pour latitude/longitude/capacite lorsqu'ils sont explicitement null.
	 */
	private function sync_nullable_columns( int $id, array $data ): void {
		global $wpdb;
		if ( $id <= 0 ) {
			return;
		}
		$table = Schema::creches_table();
		$sets  = array();
		foreach ( array( 'latitude', 'longitude', 'capacite' ) as $col ) {
			if ( array_key_exists( $col, $data ) && $data[ $col ] === null ) {
				$sets[] = "{$col} = NULL";
			}
		}
		if ( $sets ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET " . implode( ', ', $sets ) . ' WHERE id = %d', $id ) );
		}
	}

	/**
	 * Construit le chemin canonique d'une fiche crèche.
	 */
	public function build_public_path( object $creche, object $ville ): string {
		$dept = Departments_Data::get_by_code( (string) $ville->departement_code );
		if ( ! $dept ) {
			return '';
		}
		return '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' . $creche->slug . '/';
	}

	/**
	 * Liste les crèches d'une ville.
	 *
	 * @return array<int, object>
	 */
	public function get_by_ville( int $ville_id, bool $online_only = true ): array {
		global $wpdb;
		$table      = Schema::creches_table();
		$status_sql = $online_only ? "AND statut = 'en_ligne'" : '';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE ville_id = %d {$status_sql} ORDER BY nom ASC",
				$ville_id
			)
		);
	}

	/**
	 * Recherche géographique indexée (bounding box + Haversine) sur les fiches en ligne.
	 *
	 * @return array<int, object>
	 */
	public function search_radius( float $lat, float $lng, float $radius_km, ?string $type = null, int $limit = 100 ): array {
		global $wpdb;
		$creches_table = Schema::creches_table();
		$villes_table  = Schema::villes_table();

		$lat_delta = $radius_km / 111.045;
		$lng_delta = $radius_km / max( 1.0, 111.045 * cos( deg2rad( $lat ) ) );

		$min_lat = $lat - $lat_delta;
		$max_lat = $lat + $lat_delta;
		$min_lng = $lng - $lng_delta;
		$max_lng = $lng + $lng_delta;

		$type_sql = '';
		$params   = array( $lat, $lng, $lat, $min_lat, $max_lat, $min_lng, $max_lng );

		if ( $type !== null && $type !== '' ) {
			$type_sql = 'AND c.type_etablissement = %s';
			$params[] = $type;
		}
		$params[] = $radius_km;
		$params[] = max( 1, $limit );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, v.slug AS ville_slug, v.nom AS ville_canonique,
				 (6371 * ACOS(
				   LEAST(1.0, GREATEST(-1.0,
				     COS(RADIANS(%f)) * COS(RADIANS(c.latitude)) * COS(RADIANS(c.longitude) - RADIANS(%f)) +
				     SIN(RADIANS(%f)) * SIN(RADIANS(c.latitude))
				   ))
				 )) AS distance_km
				 FROM {$creches_table} c
				 INNER JOIN {$villes_table} v ON v.id = c.ville_id
				 WHERE c.statut = 'en_ligne'
				   AND c.latitude IS NOT NULL AND c.longitude IS NOT NULL
				   AND c.latitude BETWEEN %f AND %f
				   AND c.longitude BETWEEN %f AND %f
				   {$type_sql}
				 HAVING distance_km <= %f
				 ORDER BY distance_km ASC
				 LIMIT %d",
				...$params
			)
		);
	}

	/**
	 * Retourne 4 à 8 crèches publiées les plus proches (exclut la fiche courante).
	 *
	 * @return array<int, object>
	 */
	public function get_nearby( object $creche, int $limit = 6 ): array {
		if ( $creche->latitude === null || $creche->longitude === null ) {
			return array();
		}

		$results = $this->search_radius(
			(float) $creche->latitude,
			(float) $creche->longitude,
			30.0,
			null,
			$limit + 1
		);

		return array_values(
			array_slice(
				array_filter(
					$results,
					static fn( object $item ): bool => (int) $item->id !== (int) $creche->id
				),
				0,
				$limit
			)
		);
	}

	/**
	 * Crèches limitrophes publiées situées hors d'une ville donnée (anti Thin Content sur communes à 1 crèche).
	 *
	 * @return array<int, object>
	 */
	public function get_nearby_outside_ville( object $ville, float $radius_km = 15.0, int $limit = 6 ): array {
		if ( $ville->latitude === null || $ville->longitude === null ) {
			return array();
		}

		$results = $this->search_radius(
			(float) $ville->latitude,
			(float) $ville->longitude,
			$radius_km,
			null,
			$limit + 12
		);

		return array_values(
			array_slice(
				array_filter(
					$results,
					static fn( object $item ): bool => (int) $item->ville_id !== (int) $ville->id
				),
				0,
				$limit
			)
		);
	}

	/**
	 * Recherche textuelle fallback sur les fiches en ligne (CP, ville, nom, adresse).
	 *
	 * @return array<int, object>
	 */
	public function search_text( string $query, ?string $type = null, int $limit = 80 ): array {
		global $wpdb;
		$creches_table = Schema::creches_table();
		$villes_table  = Schema::villes_table();

		$clean = trim( $query );
		$where = array( "c.statut = 'en_ligne'" );
		$params = array();

		if ( $clean !== '' ) {
			$like     = '%' . $wpdb->esc_like( $clean ) . '%';
			$where[]  = '(c.code_postal LIKE %s OR c.ville_nom LIKE %s OR v.nom LIKE %s OR c.nom LIKE %s OR c.adresse LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		if ( $type !== null && $type !== '' ) {
			$where[]  = 'c.type_etablissement = %s';
			$params[] = $type;
		}

		$params[] = max( 1, $limit );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.*, v.slug AS ville_slug, v.nom AS ville_canonique
				 FROM {$creches_table} c
				 INNER JOIN {$villes_table} v ON v.id = c.ville_id
				 WHERE " . implode( ' AND ', $where ) . '
				 ORDER BY c.ville_nom ASC, c.nom ASC
				 LIMIT %d',
				...$params
			)
		);
	}

	/**
	 * Liste paginée filtrable pour le back-office.
	 *
	 * @return array<int, object>
	 */
	public function list_admin( array $args = array() ): array {
		global $wpdb;
		$creches_table = Schema::creches_table();
		$villes_table  = Schema::villes_table();

		[ $where_sql, $params ] = $this->build_admin_where( $args );

		$limit  = max( 1, (int) ( $args['limit'] ?? 30 ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$sql = "SELECT c.*, v.slug AS ville_slug
				FROM {$creches_table} c
				LEFT JOIN {$villes_table} v ON v.id = c.ville_id
				WHERE {$where_sql}
				ORDER BY (c.statut = 'en_ligne') DESC, c.id DESC
				LIMIT {$limit} OFFSET {$offset}";

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}

		return $wpdb->get_results( $sql );
	}

	public function count_admin( array $args = array() ): int {
		global $wpdb;
		$creches_table          = Schema::creches_table();
		[ $where_sql, $params ] = $this->build_admin_where( $args, false );

		$sql = "SELECT COUNT(*) FROM {$creches_table} c WHERE {$where_sql}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}

		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function build_admin_where( array $args, bool $with_join = true ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['statut'] ) ) {
			$where[]  = 'c.statut = %s';
			$params[] = (string) $args['statut'];
		}

		if ( ! empty( $args['departement_code'] ) ) {
			$where[]  = 'c.departement_code = %s';
			$params[] = (string) $args['departement_code'];
		}

		if ( ! empty( $args['type_etablissement'] ) ) {
			$where[]  = 'c.type_etablissement = %s';
			$params[] = (string) $args['type_etablissement'];
		}

		if ( isset( $args['is_incomplete'] ) && $args['is_incomplete'] !== '' ) {
			$where[]  = 'c.is_incomplete = %d';
			$params[] = (int) $args['is_incomplete'];
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(c.code_c LIKE %s OR c.nom LIKE %s OR c.ville_nom LIKE %s OR c.code_postal LIKE %s OR c.gestionnaire LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Statistiques globales de l'annuaire.
	 *
	 * @return array{total: int, en_ligne: int, hors_ligne: int, incomplete: int, geocode_pending: int, villes_total: int, villes_actives: int, depts_actifs: int, redirects: int}
	 */
	public function get_stats(): array {
		global $wpdb;
		$c = Schema::creches_table();
		$v = Schema::villes_table();
		$r = Schema::redirects_table();

		$row = $wpdb->get_row(
			"SELECT
				COUNT(*) AS total,
				SUM(CASE WHEN statut = 'en_ligne' THEN 1 ELSE 0 END) AS en_ligne,
				SUM(CASE WHEN statut = 'hors_ligne' THEN 1 ELSE 0 END) AS hors_ligne,
				SUM(CASE WHEN is_incomplete = 1 THEN 1 ELSE 0 END) AS incomplete,
				SUM(CASE WHEN geocode_status = 'pending' THEN 1 ELSE 0 END) AS geocode_pending
			 FROM {$c}"
		);

		$villes_total   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$v}" );
		$villes_actives = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT ville_id) FROM {$c} WHERE statut = 'en_ligne'" );
		$depts_actifs   = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT departement_code) FROM {$c} WHERE statut = 'en_ligne'" );
		$redirects      = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$r}" );

		return array(
			'total'           => (int) ( $row->total ?? 0 ),
			'en_ligne'        => (int) ( $row->en_ligne ?? 0 ),
			'hors_ligne'      => (int) ( $row->hors_ligne ?? 0 ),
			'incomplete'      => (int) ( $row->incomplete ?? 0 ),
			'geocode_pending' => (int) ( $row->geocode_pending ?? 0 ),
			'villes_total'    => $villes_total,
			'villes_actives'  => $villes_actives,
			'depts_actifs'    => $depts_actifs,
			'redirects'       => $redirects,
		);
	}
}
