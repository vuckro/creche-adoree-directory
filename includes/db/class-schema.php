<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Db;

defined( 'ABSPATH' ) || exit;

/**
 * Schéma SQL indexé de l'annuaire Crèche Adorée.
 */
final class Schema {

	public static function villes_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'cad_villes';
	}

	public static function creches_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'cad_creches';
	}

	public static function redirects_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'cad_redirects';
	}

	public static function moderation_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'cad_moderation';
	}

	/**
	 * Crée ou met à jour les 4 tables personnalisées via dbDelta().
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		$villes_table     = self::villes_table();
		$creches_table    = self::creches_table();
		$redirects_table  = self::redirects_table();
		$moderation_table = self::moderation_table();

		$sql_villes = "CREATE TABLE {$villes_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			slug VARCHAR(190) NOT NULL,
			nom VARCHAR(190) NOT NULL,
			departement_code VARCHAR(3) NOT NULL,
			code_postal_principal VARCHAR(5) NOT NULL,
			codes_postaux TEXT NULL,
			ville_mere_id BIGINT UNSIGNED NULL DEFAULT NULL,
			is_plm_parent TINYINT(1) NOT NULL DEFAULT 0,
			latitude DECIMAL(10,7) NULL DEFAULT NULL,
			longitude DECIMAL(10,7) NULL DEFAULT NULL,
			texte_seo LONGTEXT NULL,
			meta_description TEXT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY departement_code (departement_code),
			KEY ville_mere_id (ville_mere_id),
			KEY code_postal_principal (code_postal_principal)
		) {$charset_collate};";

		$sql_creches = "CREATE TABLE {$creches_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			code_c VARCHAR(32) NOT NULL,
			slug VARCHAR(32) NOT NULL,
			statut VARCHAR(20) NOT NULL DEFAULT 'hors_ligne',
			etat_contractuel VARCHAR(80) NOT NULL DEFAULT '',
			is_partenaire TINYINT(1) NOT NULL DEFAULT 1,
			nom VARCHAR(255) NOT NULL,
			gestionnaire VARCHAR(255) NOT NULL DEFAULT '',
			franchise VARCHAR(255) NOT NULL DEFAULT '',
			adresse VARCHAR(255) NOT NULL DEFAULT '',
			code_postal VARCHAR(5) NOT NULL,
			ville_nom VARCHAR(150) NOT NULL,
			ville_id BIGINT UNSIGNED NOT NULL,
			departement_code VARCHAR(3) NOT NULL,
			type_etablissement VARCHAR(32) NOT NULL DEFAULT 'creche_collective',
			type_libelle VARCHAR(100) NOT NULL DEFAULT '',
			statut_juridique VARCHAR(50) NOT NULL DEFAULT '',
			capacite SMALLINT UNSIGNED NULL DEFAULT NULL,
			horaires VARCHAR(255) NOT NULL DEFAULT '',
			date_ouverture VARCHAR(64) NOT NULL DEFAULT '',
			surface VARCHAR(64) NOT NULL DEFAULT '',
			description LONGTEXT NULL,
			avantages TEXT NULL,
			latitude DECIMAL(10,7) NULL DEFAULT NULL,
			longitude DECIMAL(10,7) NULL DEFAULT NULL,
			coordonnees_verrouillees TINYINT(1) NOT NULL DEFAULT 0,
			geocode_status VARCHAR(20) NOT NULL DEFAULT 'pending',
			is_incomplete TINYINT(1) NOT NULL DEFAULT 0,
			meta_description TEXT NULL,
			published_at DATETIME NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY code_c (code_c),
			UNIQUE KEY slug (slug),
			KEY idx_statut_ville (statut, ville_id),
			KEY idx_statut_dept (statut, departement_code),
			KEY idx_statut_geo (statut, latitude, longitude),
			KEY idx_statut_type (statut, type_etablissement),
			KEY idx_incomplete (is_incomplete)
		) {$charset_collate};";

		$sql_redirects = "CREATE TABLE {$redirects_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			source_path VARCHAR(255) NOT NULL,
			target_path VARCHAR(255) NULL DEFAULT NULL,
			status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
			entity_type VARCHAR(20) NOT NULL DEFAULT '',
			entity_id BIGINT UNSIGNED NULL DEFAULT NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY source_path (source_path),
			KEY target_path (target_path)
		) {$charset_collate};";

		$sql_moderation = "CREATE TABLE {$moderation_table} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			request_type VARCHAR(20) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			creche_id BIGINT UNSIGNED NULL DEFAULT NULL,
			payload_json LONGTEXT NOT NULL,
			reason TEXT NULL,
			reporter_name VARCHAR(150) NOT NULL DEFAULT '',
			reporter_email VARCHAR(190) NOT NULL DEFAULT '',
			reporter_phone VARCHAR(40) NOT NULL DEFAULT '',
			reporter_ip_hash VARCHAR(64) NOT NULL DEFAULT '',
			has_suspicious_links TINYINT(1) NOT NULL DEFAULT 0,
			reviewed_by BIGINT UNSIGNED NULL DEFAULT NULL,
			reviewed_at DATETIME NULL DEFAULT NULL,
			review_note TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_status_type (status, request_type),
			KEY creche_id (creche_id)
		) {$charset_collate};";

		dbDelta( $sql_villes );
		dbDelta( $sql_creches );
		dbDelta( $sql_redirects );
		dbDelta( $sql_moderation );
	}
}
