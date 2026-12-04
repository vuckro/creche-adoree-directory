<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Batch;

use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Schema;
use CrecheAdoree\Directory\Directory_Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Publication progressive par lots (immédiate ou planifiée via Action Scheduler / WP-Cron).
 */
final class Batch_Publisher {

	public const HOOK_RUN_BATCH = 'cad_run_scheduled_batch';
	private const AS_GROUP    = 'cad-batch';

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( self::HOOK_RUN_BATCH, array( $this, 'handle_scheduled_batch' ), 10, 1 );
	}

	public function handle_scheduled_batch( mixed $payload ): void {
		if ( ! is_array( $payload ) ) {
			return;
		}
		$filters       = is_array( $payload['filters'] ?? null ) ? $payload['filters'] : array();
		$target_status = (string) ( $payload['target_status'] ?? 'en_ligne' );
		$this->publish_now( $filters, $target_status );
	}

	/**
	 * Compte le nombre de crèches correspondant aux critères (sans dépasser `limit` si fourni).
	 */
	public function count_matching( array $filters ): int {
		global $wpdb;
		$table                  = Schema::creches_table();
		[ $where_sql, $params ] = $this->build_where( $filters );

		$sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}

		$count = (int) $wpdb->get_var( $sql );
		if ( ! empty( $filters['limit'] ) && (int) $filters['limit'] > 0 ) {
			return min( $count, (int) $filters['limit'] );
		}
		return $count;
	}

	/**
	 * Exécute immédiatement la mise à jour de statut sur un lot filtré.
	 *
	 * @return array{affected: int, target_status: string}
	 */
	public function publish_now( array $filters, string $target_status = 'en_ligne' ): array {
		global $wpdb;

		$target_status = $target_status === 'hors_ligne' ? 'hors_ligne' : 'en_ligne';
		$table         = Schema::creches_table();
		[ $where_sql, $params ] = $this->build_where( $filters );

		$limit_sql = '';
		if ( ! empty( $filters['limit'] ) && (int) $filters['limit'] > 0 ) {
			$limit_sql = ' LIMIT ' . (int) $filters['limit'];
		}

		$id_sql = "SELECT id FROM {$table} WHERE {$where_sql} ORDER BY id ASC{$limit_sql}";
		if ( $params ) {
			$id_sql = $wpdb->prepare( $id_sql, ...$params );
		}

		$ids = array_map( 'intval', (array) $wpdb->get_col( $id_sql ) );
		if ( empty( $ids ) ) {
			return array(
				'affected'      => 0,
				'target_status' => $target_status,
			);
		}

		$now          = current_time( 'mysql' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		if ( $target_status === 'en_ligne' ) {
			$update_params = array_merge( array( $target_status, $now, $now ), $ids );
			$affected      = (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table}
					 SET statut = %s,
					     published_at = COALESCE(published_at, %s),
					     updated_at = %s
					 WHERE id IN ({$placeholders})",
					...$update_params
				)
			);
		} else {
			$update_params = array_merge( array( $target_status, $now ), $ids );
			$affected      = (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table}
					 SET statut = %s,
					     updated_at = %s
					 WHERE id IN ({$placeholders})",
					...$update_params
				)
			);
		}

		if ( $target_status === 'en_ligne' ) {
			( new Redirect_Repository() )->clear_for_creche_ids( $ids );
		}
		Directory_Cache::invalidate();

		return array(
			'affected'      => $affected,
			'target_status' => $target_status,
		);
	}

	/**
	 * Planifie la publication d'un lot à un timestamp Unix donné.
	 */
	public function schedule_batch( array $filters, int $timestamp, string $target_status = 'en_ligne' ): int {
		$payload = array(
			'filters'       => $filters,
			'target_status' => $target_status === 'hors_ligne' ? 'hors_ligne' : 'en_ligne',
		);

		if ( function_exists( 'as_schedule_single_action' ) ) {
			return (int) as_schedule_single_action( $timestamp, self::HOOK_RUN_BATCH, array( $payload ), self::AS_GROUP );
		}

		wp_schedule_single_event( $timestamp, self::HOOK_RUN_BATCH, array( $payload ) );
		return 1;
	}

	/**
	 * Retourne les lots planifiés en attente dans Action Scheduler.
	 *
	 * @return array<int, array{id: int, scheduled: string, payload: array<string, mixed>}>
	 */
	public function get_scheduled_batches(): array {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return array();
		}

		$actions = as_get_scheduled_actions(
			array(
				'hook'     => self::HOOK_RUN_BATCH,
				'group'    => self::AS_GROUP,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 25,
				'orderby'  => 'scheduled_date',
				'order'    => 'ASC',
			)
		);

		$out = array();
		foreach ( $actions as $action_id => $action ) {
			$args    = $action->get_args();
			$date    = $action->get_schedule()->get_date();
			$out[]   = array(
				'id'        => (int) $action_id,
				'scheduled' => $date ? wp_date( 'd/m/Y H:i', $date->getTimestamp() ) : '',
				'payload'   => is_array( $args[0] ?? null ) ? $args[0] : array(),
			);
		}

		return $out;
	}

	/**
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function build_where( array $filters ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['current_status'] ) ) {
			$where[]  = 'statut = %s';
			$params[] = (string) $filters['current_status'];
		}

		if ( ! empty( $filters['departement_code'] ) ) {
			$where[]  = 'departement_code = %s';
			$params[] = strtoupper( trim( (string) $filters['departement_code'] ) );
		}

		if ( ! empty( $filters['ville_id'] ) ) {
			$where[]  = 'ville_id = %d';
			$params[] = (int) $filters['ville_id'];
		}

		if ( ! empty( $filters['type_etablissement'] ) ) {
			$where[]  = 'type_etablissement = %s';
			$params[] = (string) $filters['type_etablissement'];
		}

		if ( ! empty( $filters['etat_contractuel'] ) ) {
			$where[]  = 'etat_contractuel LIKE %s';
			$params[] = '%' . $wpdb->esc_like( (string) $filters['etat_contractuel'] ) . '%';
		}

		if ( ! empty( $filters['only_partenaire'] ) ) {
			$where[] = 'is_partenaire = 1';
		}

		return array( implode( ' AND ', $where ), $params );
	}
}
