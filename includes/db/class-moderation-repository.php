<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Accès aux demandes visiteurs en attente de modération et purge RGPD.
 */
final class Moderation_Repository {

	public function insert( array $data ): int {
		global $wpdb;
		$payload = array_merge(
			array(
				'request_type'         => 'edit',
				'status'               => 'pending',
				'creche_id'            => null,
				'payload_json'         => '{}',
				'reason'               => '',
				'reporter_name'        => '',
				'reporter_email'       => '',
				'reporter_phone'       => '',
				'reporter_ip_hash'     => '',
				'has_suspicious_links' => 0,
				'created_at'           => current_time( 'mysql' ),
			),
			$data
		);

		$wpdb->insert( Schema::moderation_table(), $payload );
		$id = (int) $wpdb->insert_id;

		if ( $id > 0 && $payload['creche_id'] === null ) {
			$table = Schema::moderation_table();
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET creche_id = NULL WHERE id = %d", $id ) );
		}

		return $id;
	}

	public function find_by_id( int $id ): ?object {
		global $wpdb;
		$table = Schema::moderation_table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ) );
		return $row ?: null;
	}

	public function count_pending(): int {
		global $wpdb;
		$table = Schema::moderation_table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending'" );
	}

	/**
	 * @return array<int, object>
	 */
	public function list_admin( array $args = array() ): array {
		global $wpdb;
		$m_table = Schema::moderation_table();
		$c_table = Schema::creches_table();

		[ $where_sql, $params ] = $this->build_where( $args );

		$limit  = max( 1, (int) ( $args['limit'] ?? 30 ) );
		$offset = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$sql = "SELECT m.*, c.code_c AS current_code_c, c.nom AS current_nom, c.ville_nom AS current_ville
				FROM {$m_table} m
				LEFT JOIN {$c_table} c ON c.id = m.creche_id
				WHERE {$where_sql}
				ORDER BY CASE WHEN m.status = 'pending' THEN 0 ELSE 1 END, m.id DESC
				LIMIT {$limit} OFFSET {$offset}";

		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}

		return $wpdb->get_results( $sql );
	}

	public function count_admin( array $args = array() ): int {
		global $wpdb;
		$m_table                = Schema::moderation_table();
		[ $where_sql, $params ] = $this->build_where( $args );

		$sql = "SELECT COUNT(*) FROM {$m_table} m WHERE {$where_sql}";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, ...$params );
		}

		return (int) $wpdb->get_var( $sql );
	}

	/**
	 * @return array{0: string, 1: array<int, mixed>}
	 */
	private function build_where( array $args ): array {
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['status'] ) && $args['status'] !== 'all' ) {
			$where[]  = 'm.status = %s';
			$params[] = (string) $args['status'];
		}

		if ( ! empty( $args['request_type'] ) ) {
			$where[]  = 'm.request_type = %s';
			$params[] = (string) $args['request_type'];
		}

		return array( implode( ' AND ', $where ), $params );
	}

	public function mark_reviewed( int $id, string $status, int $user_id, string $note = '' ): bool {
		global $wpdb;
		$res = $wpdb->update(
			Schema::moderation_table(),
			array(
				'status'      => $status,
				'reviewed_by' => $user_id,
				'reviewed_at' => current_time( 'mysql' ),
				'review_note' => $note,
			),
			array( 'id' => $id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		return $res !== false;
	}

	/**
	 * Anonymise les données personnelles des déclarants au-delà de $days jours (RGPD).
	 */
	public function purge_expired_personal_data( int $days ): int {
		global $wpdb;
		$table  = Schema::moderation_table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 7, $days ) * DAY_IN_SECONDS );

		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table}
				 SET reporter_name = '[RGPD]', reporter_email = '', reporter_phone = '', reporter_ip_hash = ''
				 WHERE created_at < %s AND (reporter_email != '' OR reporter_phone != '' OR reporter_ip_hash != '')",
				$cutoff
			)
		);
	}
}
