<?php
/**
 * Plugin Name:       Crèche Adorée — Annuaire
 * Plugin URI:        https://crecheadoree.fr/
 * Description:       Annuaire SEO des crèches et micro-crèches partenaires, import/export CSV & XLSX, redirections 301/410 et modération.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            WaasKit
 * Author URI:        https://waaskit.com/
 * Text Domain:       creche-adoree-directory
 */

declare(strict_types=1);

namespace CrecheAdoree\Directory;

defined( 'ABSPATH' ) || exit;

define( 'CAD_VERSION', '0.1.0' );
define( 'CAD_DB_VERSION', '1.0.0' );
define( 'CAD_PLUGIN_FILE', __FILE__ );
define( 'CAD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'CAD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = substr( $class_name, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$class    = array_pop( $parts );

		$dirs = array_map(
			static fn( string $segment ): string => strtolower( str_replace( '_', '-', $segment ) ),
			$parts
		);

		$file_name = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		$sub_path  = $dirs ? implode( DIRECTORY_SEPARATOR, $dirs ) . DIRECTORY_SEPARATOR : '';
		$full_path = CAD_PLUGIN_DIR . 'includes' . DIRECTORY_SEPARATOR . $sub_path . $file_name;

		if ( is_readable( $full_path ) ) {
			require_once $full_path;
		}
	}
);

register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::instance()->init();
	}
);
