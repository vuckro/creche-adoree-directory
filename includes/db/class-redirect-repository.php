<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Db;

use CrecheAdoree\Directory\Data\Slugger;

defined( 'ABSPATH' ) || exit;

/**
 * Gestionnaire des redirections 301 sans chaîne et des codes 410 Gone.
 */
final class Redirect_Repository {

	public function find_by_source( string $source_path ): ?object {
		global $wpdb;
		$table = Schema::redirects_table();
		$clean = Slugger::normalize_path( $source_path );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE source_path = %s LIMIT 1", $clean ) );
		return $row ?: null;
	}

	/**
	 * Crée ou met à jour une redirection en écrasant toute chaîne intermédiaire (A -> B puis B -> C => A -> C et B -> C).
	 */
	public function upsert_redirect(
		string $source_path,
		?string $target_path,
		int $status_code = 301,
		string $entity_type = '',
		?int $entity_id = null
	): bool {
		global $wpdb;
		$table  = Schema::redirects_table();
		$source = Slugger::normalize_path( $source_path );
		$target = $target_path !== null && $target_path !== '' ? Slugger::normalize_path( $target_path ) : null;

		if ( $status_code === 301 && $source === $target ) {
			return false;
		}

		$now = current_time( 'mysql' );

		// Collapse anti-chaîne : si d'anciennes règles pointaient vers $source, les faire pointer directement vers $target.
		if ( $status_code === 301 && $target !== null ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET target_path = %s, updated_at = %s WHERE target_path = %s AND status_code = 301",
					$target,
					$now,
					$source
				)
			);
			// Si $target avait lui-même une ancienne redirection active, on la retire pour éviter toute boucle.
			$this->delete_for_source( $target );
		} elseif ( $status_code === 410 ) {
			$target = null;
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table} SET target_path = NULL, status_code = 410, updated_at = %s WHERE target_path = %s",
					$now,
					$source
				)
			);
		}

		$existing = $this->find_by_source( $source );
		if ( $existing ) {
			$res = $wpdb->update(
				$table,
				array(
					'target_path' => $target,
					'status_code' => $status_code,
					'entity_type' => $entity_type,
					'entity_id'   => $entity_id,
					'updated_at'  => $now,
				),
				array( 'id' => (int) $existing->id )
			);
			return $res !== false;
		}

		$res = $wpdb->insert(
			$table,
			array(
				'source_path' => $source,
				'target_path' => $target,
				'status_code' => $status_code,
				'entity_type' => $entity_type,
				'entity_id'   => $entity_id,
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);

		return $res !== false;
	}

	public function delete_for_source( string $source_path ): bool {
		global $wpdb;
		$res = $wpdb->delete(
			Schema::redirects_table(),
			array( 'source_path' => Slugger::normalize_path( $source_path ) ),
			array( '%s' )
		);
		return $res !== false;
	}

	/**
	 * Une fiche (re)publiée doit répondre en 200 : retire les anciennes règles 301/410
	 * qui masqueraient sa propre URL ou celle de sa page ville (ex. ville retombée à 0 puis repeuplée).
	 *
	 * @param string $creche_path Chemin public de la fiche, ex. /creche/paris/75011-paris-11e/c812/
	 */
	public function clear_for_live_path( string $creche_path ): void {
		if ( $creche_path === '' ) {
			return;
		}
		$clean = Slugger::normalize_path( $creche_path );
		$this->delete_for_source( $clean );

		$segments = array_values( array_filter( explode( '/', trim( $clean, '/' ) ) ) );
		if ( count( $segments ) >= 3 ) {
			$this->delete_for_source( '/' . $segments[0] . '/' . $segments[1] . '/' . $segments[2] . '/' );
		}
	}

	/**
	 * Version par lots de clear_for_live_path() pour les publications massives (requêtes groupées par 500).
	 *
	 * @param array<int, int> $creche_ids
	 */
	public function clear_for_creche_ids( array $creche_ids ): void {
		global $wpdb;
		$creches_table   = Schema::creches_table();
		$villes_table    = Schema::villes_table();
		$redirects_table = Schema::redirects_table();

		foreach ( array_chunk( array_map( 'intval', $creche_ids ), 500 ) as $chunk ) {
			$in   = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT c.slug, v.slug AS ville_slug, v.departement_code
					 FROM {$creches_table} c INNER JOIN {$villes_table} v ON v.id = c.ville_id
					 WHERE c.id IN ({$in})",
					...$chunk
				)
			);

			$paths = array();
			foreach ( $rows as $row ) {
				$dept = \CrecheAdoree\Directory\Data\Departments_Data::get_by_code( (string) $row->departement_code );
				if ( ! $dept ) {
					continue;
				}
				$ville_path           = '/creche/' . $dept['slug'] . '/' . $row->ville_slug . '/';
				$paths[ $ville_path ] = true;
				$paths[ $ville_path . $row->slug . '/' ] = true;
			}
			if ( ! $paths ) {
				continue;
			}

			$list = array_keys( $paths );
			$ph   = implode( ',', array_fill( 0, count( $list ), '%s' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$redirects_table} WHERE source_path IN ({$ph})", ...$list ) );
		}
	}
}
