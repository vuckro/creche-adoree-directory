<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Db;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;

defined( 'ABSPATH' ) || exit;

/**
 * Accès aux données des Villes et Arrondissements PLM.
 */
final class Ville_Repository {

	public function find_by_id( int $id ): ?object {
		global $wpdb;
		$table = Schema::villes_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ) );
		return $row ?: null;
	}

	public function find_by_slug( string $slug ): ?object {
		global $wpdb;
		$table = Schema::villes_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", Slugger::slugify( $slug ) ) );
		return $row ?: null;
	}

	/**
	 * Trouve ou crée une ville/arrondissement à partir du code postal et du nom.
	 * Gère automatiquement PLM (y compris 75116 -> 75016-paris-16e) et les villes multi-CP.
	 */
	public function find_or_create_from_cp_and_name( string $cp, string $ville_nom ): ?object {
		global $wpdb;
		$cp = Slugger::normalize_cp( $cp );
		if ( ! Slugger::is_valid_cp( $cp ) ) {
			return null;
		}

		$table = Schema::villes_table();
		$plm   = Departments_Data::resolve_plm( $cp );

		if ( $plm !== null ) {
			// 1) Assure l'existence de la ville mère PLM (Paris / Lyon / Marseille).
			$parent = $this->find_by_slug( $plm['parent_slug'] );
			if ( ! $parent ) {
				$now = current_time( 'mysql' );
				$wpdb->insert(
					$table,
					array(
						'slug'                  => $plm['parent_slug'],
						'nom'                   => $plm['parent_nom'],
						'departement_code'      => $plm['dept_code'],
						'code_postal_principal' => $plm['parent_cp'],
						'codes_postaux'         => wp_json_encode( array( $plm['parent_cp'] ) ),
						'ville_mere_id'         => null,
						'is_plm_parent'         => 1,
						'created_at'            => $now,
						'updated_at'            => $now,
					),
					array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
				);
				// wpdb->insert avec null sur ville_mere_id : corrige explicitement en NULL si besoin.
				$parent_id = (int) $wpdb->insert_id;
				$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ville_mere_id = NULL WHERE id = %d", $parent_id ) );
				$parent = $this->find_by_id( $parent_id );
			}

			// 2) Trouve ou crée l'arrondissement.
			$existing = $this->find_by_slug( $plm['slug'] );
			if ( $existing ) {
				$this->append_cp_if_missing( $existing, $cp );
				return $this->find_by_id( (int) $existing->id );
			}

			$cps = array_values( array_unique( array( $plm['cp_principal'], $cp ) ) );
			$now = current_time( 'mysql' );
			$wpdb->insert(
				$table,
				array(
					'slug'                  => $plm['slug'],
					'nom'                   => $plm['nom'],
					'departement_code'      => $plm['dept_code'],
					'code_postal_principal' => $plm['cp_principal'],
					'codes_postaux'         => wp_json_encode( $cps ),
					'ville_mere_id'         => $parent ? (int) $parent->id : 0,
					'is_plm_parent'         => 0,
					'created_at'            => $now,
					'updated_at'            => $now,
				),
				array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
			);

			return $this->find_by_id( (int) $wpdb->insert_id );
		}

		// Commune standard hors PLM.
		$dept_code = Departments_Data::departement_code_from_cp( $cp );
		if ( $dept_code === null ) {
			return null;
		}

		$ville_clean = trim( $ville_nom );
		if ( $ville_clean === '' ) {
			return null;
		}

		$slug     = Slugger::ville_slug( $cp, $ville_clean );
		$existing = $this->find_by_slug( $slug );
		if ( $existing ) {
			return $existing;
		}

		// Vérifie si la même commune (nom normalisé + même département) existe déjà avec un autre CP principal (ville multi-CP).
		$name_slug  = Slugger::slugify( $ville_clean );
		$candidates = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE departement_code = %s AND is_plm_parent = 0 AND slug LIKE %s",
				$dept_code,
				'%-' . $wpdb->esc_like( $name_slug )
			)
		);
		foreach ( $candidates as $cand ) {
			if ( substr( (string) $cand->slug, 6 ) === $name_slug ) {
				$this->append_cp_if_missing( $cand, $cp );
				return $this->find_by_id( (int) $cand->id );
			}
		}

		$now = current_time( 'mysql' );
		$wpdb->insert(
			$table,
			array(
				'slug'                  => $slug,
				'nom'                   => $ville_clean,
				'departement_code'      => $dept_code,
				'code_postal_principal' => $cp,
				'codes_postaux'         => wp_json_encode( array( $cp ) ),
				'ville_mere_id'         => null,
				'is_plm_parent'         => 0,
				'created_at'            => $now,
				'updated_at'            => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		$new_id = (int) $wpdb->insert_id;
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ville_mere_id = NULL WHERE id = %d", $new_id ) );

		return $this->find_by_id( $new_id );
	}

	private function append_cp_if_missing( object $ville, string $cp ): void {
		global $wpdb;
		$cps = json_decode( (string) ( $ville->codes_postaux ?? '[]' ), true );
		if ( ! is_array( $cps ) ) {
			$cps = array();
		}
		if ( in_array( $cp, $cps, true ) ) {
			return;
		}
		$cps[] = $cp;
		sort( $cps );
		$wpdb->update(
			Schema::villes_table(),
			array(
				'codes_postaux' => wp_json_encode( array_values( $cps ) ),
				'updated_at'    => current_time( 'mysql' ),
			),
			array( 'id' => (int) $ville->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	public function update_seo_text( int $ville_id, string $texte_seo, ?string $meta_description = null ): bool {
		global $wpdb;
		$data    = array(
			'texte_seo'  => $texte_seo,
			'updated_at' => current_time( 'mysql' ),
		);
		$formats = array( '%s', '%s' );

		if ( $meta_description !== null ) {
			$data['meta_description'] = $meta_description;
			$formats[]                = '%s';
		}

		$res = $wpdb->update(
			Schema::villes_table(),
			$data,
			array( 'id' => $ville_id ),
			$formats,
			array( '%d' )
		);
		return $res !== false;
	}

	/**
	 * Compteurs de crèches d'une ville (une ville mère PLM agrège ses arrondissements).
	 *
	 * @return array{en_ligne: int, total: int}
	 */
	public function count_creches( object $ville ): array {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();

		$row = ! empty( $ville->is_plm_parent )
			? $wpdb->get_row(
				$wpdb->prepare(
					"SELECT SUM(CASE WHEN c.statut = 'en_ligne' THEN 1 ELSE 0 END) AS en_ligne, COUNT(c.id) AS total
					 FROM {$creches_table} c INNER JOIN {$villes_table} v ON v.id = c.ville_id
					 WHERE v.ville_mere_id = %d",
					(int) $ville->id
				)
			)
			: $wpdb->get_row(
				$wpdb->prepare(
					"SELECT SUM(CASE WHEN statut = 'en_ligne' THEN 1 ELSE 0 END) AS en_ligne, COUNT(id) AS total
					 FROM {$creches_table} WHERE ville_id = %d",
					(int) $ville->id
				)
			);

		return array(
			'en_ligne' => (int) ( $row->en_ligne ?? 0 ),
			'total'    => (int) ( $row->total ?? 0 ),
		);
	}

	/**
	 * Départements ayant au moins 1 crèche en ligne, avec le compteur.
	 *
	 * @return array<int, array{code: string, nom: string, slug: string, count: int}>
	 */
	public function get_active_departments(): array {
		global $wpdb;
		$creches_table = Schema::creches_table();
		$rows          = $wpdb->get_results(
			"SELECT departement_code, COUNT(*) AS cnt FROM {$creches_table} WHERE statut = 'en_ligne' GROUP BY departement_code"
		);

		$result = array();
		foreach ( $rows as $row ) {
			$dept = Departments_Data::get_by_code( (string) $row->departement_code );
			if ( $dept ) {
				$dept['count'] = (int) $row->cnt;
				$result[]      = $dept;
			}
		}

		usort(
			$result,
			static fn( array $a, array $b ): int => strcmp( $a['code'], $b['code'] )
		);

		return $result;
	}

	/**
	 * Villes d'un département ayant au moins 1 crèche en ligne.
	 *
	 * @return array<int, object>
	 */
	public function get_active_villes_by_dept( string $dept_code ): array {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.*, COUNT(c.id) AS creche_count
				 FROM {$villes_table} v
				 INNER JOIN {$creches_table} c ON c.ville_id = v.id AND c.statut = 'en_ligne'
				 WHERE v.departement_code = %s
				 GROUP BY v.id
				 ORDER BY v.nom ASC",
				$dept_code
			)
		);
	}

	/**
	 * Arrondissements PLM actifs pour une ville mère (Paris, Lyon, Marseille).
	 *
	 * @return array<int, object>
	 */
	public function get_active_arrondissements( int $parent_ville_id ): array {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.*, COUNT(c.id) AS creche_count
				 FROM {$villes_table} v
				 INNER JOIN {$creches_table} c ON c.ville_id = v.id AND c.statut = 'en_ligne'
				 WHERE v.ville_mere_id = %d
				 GROUP BY v.id
				 ORDER BY v.code_postal_principal ASC",
				$parent_ville_id
			)
		);
	}

	/**
	 * Liste des villes avec compteurs pour l'admin et l'export.
	 *
	 * @return array<int, object>
	 */
	public function get_all_with_counts( array $args = array() ): array {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['departement_code'] ) ) {
			$where[]  = 'v.departement_code = %s';
			$params[] = (string) $args['departement_code'];
		}

		if ( isset( $args['has_seo'] ) && $args['has_seo'] !== '' ) {
			if ( $args['has_seo'] === '1' ) {
				$where[] = "(v.texte_seo IS NOT NULL AND v.texte_seo != '')";
			} elseif ( $args['has_seo'] === '0' ) {
				$where[] = "(v.texte_seo IS NULL OR v.texte_seo = '')";
			}
		}

		if ( isset( $args['active_only'] ) && $args['active_only'] === '1' ) {
			$where[] = "(
				EXISTS (SELECT 1 FROM {$creches_table} ca WHERE ca.ville_id = v.id AND ca.statut = 'en_ligne')
				OR (v.is_plm_parent = 1 AND EXISTS (
					SELECT 1 FROM {$villes_table} vc2
					INNER JOIN {$creches_table} ca2 ON ca2.ville_id = vc2.id
					WHERE vc2.ville_mere_id = v.id AND ca2.statut = 'en_ligne'
				))
			)";
		}

		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(v.nom LIKE %s OR v.slug LIKE %s OR v.code_postal_principal LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$limit_sql = '';
		if ( ! empty( $args['limit'] ) ) {
			$limit     = max( 1, (int) $args['limit'] );
			$offset    = max( 0, (int) ( $args['offset'] ?? 0 ) );
			$limit_sql = " LIMIT {$limit} OFFSET {$offset}";
		}

		$sql = "SELECT v.*,
				SUM(CASE WHEN c.statut = 'en_ligne' THEN 1 ELSE 0 END) AS nb_en_ligne,
				COUNT(c.id) AS nb_total
				FROM {$villes_table} v
				LEFT JOIN {$villes_table} vc ON v.is_plm_parent = 1 AND vc.ville_mere_id = v.id
				LEFT JOIN {$creches_table} c ON c.ville_id = COALESCE(vc.id, v.id)
				WHERE " . implode( ' AND ', $where ) . "
				GROUP BY v.id
				ORDER BY v.departement_code ASC, v.is_plm_parent DESC, CASE WHEN v.ville_mere_id IS NOT NULL THEN v.code_postal_principal ELSE '' END ASC, v.nom ASC{$limit_sql}";

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}

		return $wpdb->get_results( $sql );
	}

	public function count_all( array $args = array() ): int {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();
		$where         = array( '1=1' );
		$params        = array();

		if ( ! empty( $args['departement_code'] ) ) {
			$where[]  = 'departement_code = %s';
			$params[] = (string) $args['departement_code'];
		}
		if ( isset( $args['has_seo'] ) && $args['has_seo'] !== '' ) {
			$where[] = $args['has_seo'] === '1'
				? "(texte_seo IS NOT NULL AND texte_seo != '')"
				: "(texte_seo IS NULL OR texte_seo = '')";
		}
		if ( isset( $args['active_only'] ) && $args['active_only'] === '1' ) {
			$where[] = "(
				EXISTS (SELECT 1 FROM {$creches_table} ca WHERE ca.ville_id = {$villes_table}.id AND ca.statut = 'en_ligne')
				OR ({$villes_table}.is_plm_parent = 1 AND EXISTS (
					SELECT 1 FROM {$villes_table} vc2
					INNER JOIN {$creches_table} ca2 ON ca2.ville_id = vc2.id
					WHERE vc2.ville_mere_id = {$villes_table}.id AND ca2.statut = 'en_ligne'
				))
			)";
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$where[]  = '(nom LIKE %s OR slug LIKE %s OR code_postal_principal LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sql = "SELECT COUNT(*) FROM {$villes_table} WHERE " . implode( ' AND ', $where );
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}
		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * Calcule les centroïdes (latitude/longitude) manquants des villes à partir des crèches géocodées.
	 */
	public function refresh_centroids(): void {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();
		$now           = current_time( 'mysql' );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$villes_table} v
				 INNER JOIN (
				   SELECT ville_id, AVG(latitude) AS avg_lat, AVG(longitude) AS avg_lng
				   FROM {$creches_table}
				   WHERE latitude IS NOT NULL AND longitude IS NOT NULL
				   GROUP BY ville_id
				 ) agg ON agg.ville_id = v.id
				 SET v.latitude = agg.avg_lat, v.longitude = agg.avg_lng, v.updated_at = %s
				 WHERE v.latitude IS NULL OR v.longitude IS NULL",
				$now
			)
		);
	}

	/**
	 * Retourne les villes actives les plus proches (≥ 1 crèche en ligne, hors ville courante et villes mères PLM).
	 *
	 * @return array<int, object>
	 */
	public function get_nearby_active_villes( object $ville, int $limit = 6 ): array {
		global $wpdb;
		if ( $ville->latitude === null || $ville->longitude === null ) {
			return array();
		}

		$villes_table  = Schema::villes_table();
		$creches_table = Schema::creches_table();
		$lat           = (float) $ville->latitude;
		$lng           = (float) $ville->longitude;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.*, COUNT(c.id) AS creche_count,
				 (6371 * ACOS(
				   LEAST(1.0, GREATEST(-1.0,
				     COS(RADIANS(%f)) * COS(RADIANS(v.latitude)) * COS(RADIANS(v.longitude) - RADIANS(%f)) +
				     SIN(RADIANS(%f)) * SIN(RADIANS(v.latitude))
				   ))
				 )) AS distance_km
				 FROM {$villes_table} v
				 INNER JOIN {$creches_table} c ON c.ville_id = v.id AND c.statut = 'en_ligne'
				 WHERE v.id != %d
				   AND v.is_plm_parent = 0
				   AND v.latitude IS NOT NULL AND v.longitude IS NOT NULL
				 GROUP BY v.id
				 HAVING distance_km <= 40
				 ORDER BY distance_km ASC
				 LIMIT %d",
				$lat,
				$lng,
				$lat,
				(int) $ville->id,
				max( 1, $limit )
			)
		);
	}

	/**
	 * Retourne les villes d'un département structurées (sépare la ville mère PLM + ses arrondissements des autres communes).
	 *
	 * @return array{plm_parent: ?object, arrondissements: array<int, object>, standard: array<int, object>}
	 */
	public function get_active_villes_by_dept_grouped( string $dept_code ): array {
		global $wpdb;
		$villes_table  = Schema::villes_table();
		$active        = $this->get_active_villes_by_dept( $dept_code );
		$plm_parent    = null;
		$arronds       = array();
		$standard      = array();

		$parent_ids = array();
		foreach ( $active as $v ) {
			if ( ! empty( $v->ville_mere_id ) ) {
				$parent_ids[ (int) $v->ville_mere_id ] = true;
			}
		}

		if ( $parent_ids ) {
			$first_parent_id = (int) array_key_first( $parent_ids );
			$plm_parent      = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$villes_table} WHERE id = %d LIMIT 1", $first_parent_id )
			) ?: null;
		}

		foreach ( $active as $v ) {
			if ( ! empty( $v->ville_mere_id ) ) {
				$arronds[] = $v;
			} else {
				$standard[] = $v;
			}
		}

		if ( $arronds ) {
			usort(
				$arronds,
				static fn( object $a, object $b ): int => strcmp( (string) $a->code_postal_principal, (string) $b->code_postal_principal )
			);
		}

		return array(
			'plm_parent'      => $plm_parent,
			'arrondissements' => $arronds,
			'standard'        => $standard,
		);
	}
}
