<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory;

use CrecheAdoree\Directory\Admin\Admin_Menu;
use CrecheAdoree\Directory\Batch\Batch_Publisher;
use CrecheAdoree\Directory\Cli\Cli_Commands;
use CrecheAdoree\Directory\Db\Schema;
use CrecheAdoree\Directory\Frontend\Template_Loader;
use CrecheAdoree\Directory\Geo\Geocoder;
use CrecheAdoree\Directory\Moderation\Moderation_Service;
use CrecheAdoree\Directory\Rest\Directory_Rest;
use CrecheAdoree\Directory\Routing\Router;
use CrecheAdoree\Directory\Seo\Schema_Markup;
use CrecheAdoree\Directory\Seo\Sitemap_Generator;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrateur principal du plugin Crèche Adorée — Annuaire.
 */
final class Plugin {

	private static ?self $instance = null;

	private bool $initialized = false;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Exécuté à l'activation du plugin : crée/met à jour le schéma SQL et enregistre les règles de réécriture.
	 */
	public static function activate(): void {
		Schema::create_tables();
		update_option( 'cad_db_version', CAD_DB_VERSION, false );
		Settings::ensure_defaults();
		Router::register_rewrite_rules();
		Sitemap_Generator::register_rewrite_rules();
		flush_rewrite_rules();
	}

	/**
	 * Exécuté à la désactivation du plugin.
	 */
	public static function deactivate(): void {
		// Retire les tâches récurrentes (purge RGPD, file de géocodage) ; les lots planifiés par l'admin sont conservés.
		foreach ( array( 'cad_rgpd_purge', 'cad_geocode_batch' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook );
			}
		}
		flush_rewrite_rules();
	}

	/**
	 * Initialise les composants du plugin selon le contexte (front, admin, WP-CLI).
	 */
	public function init(): void {
		if ( $this->initialized ) {
			return;
		}
		$this->initialized = true;

		if ( get_option( 'cad_db_version' ) !== CAD_DB_VERSION ) {
			Schema::create_tables();
			update_option( 'cad_db_version', CAD_DB_VERSION, false );
		}

		Settings::instance()->init();
		Batch_Publisher::instance()->init();
		Geocoder::instance()->init();
		Moderation_Service::instance()->init();
		Directory_Rest::instance()->init();
		Router::instance()->init();
		Template_Loader::instance()->init();
		Schema_Markup::instance()->init();
		Sitemap_Generator::instance()->init();

		if ( is_admin() ) {
			Admin_Menu::instance()->init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli_Commands::register();
		}
	}
}
