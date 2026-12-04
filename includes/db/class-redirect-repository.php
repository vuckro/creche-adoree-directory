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
}
