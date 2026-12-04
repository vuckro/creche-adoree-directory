<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory;

use CrecheAdoree\Directory\Admin\Admin_Menu;
use CrecheAdoree\Directory\Batch\Batch_Publisher;
use CrecheAdoree\Directory\Cli\Cli_Commands;
use CrecheAdoree\Directory\Db\Schema;
use CrecheAdoree\Directory\Frontend\Template_Loader;
use CrecheAdoree\Directory\Rest\Directory_Rest;
use CrecheAdoree\Directory\Routing\Router;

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
		flush_rewrite_rules();
	}

	/**
	 * Exécuté à la désactivation du plugin.
	 */
	public static function deactivate(): void {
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
		Directory_Rest::instance()->init();
		Router::instance()->init();
		Template_Loader::instance()->init();

		if ( is_admin() ) {
			Admin_Menu::instance()->init();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Cli_Commands::register();
		}
	}
}
