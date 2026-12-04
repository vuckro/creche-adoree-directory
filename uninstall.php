<?php
/**
 * Désinstallation propre du plugin Crèche Adorée — Annuaire.
 *
 * Par sécurité, les données ne sont supprimées que si l'option
 * `cad_delete_data_on_uninstall` est explicitement activée.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( get_option( 'cad_delete_data_on_uninstall', '0' ) !== '1' ) {
	return;
}

global $wpdb;

$tables = array(
	$wpdb->prefix . 'cad_moderation',
	$wpdb->prefix . 'cad_redirects',
	$wpdb->prefix . 'cad_creches',
	$wpdb->prefix . 'cad_villes',
);

foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
}

delete_option( 'cad_db_version' );
delete_option( 'cad_settings' );
delete_option( 'cad_delete_data_on_uninstall' );
