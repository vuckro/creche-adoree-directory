<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Cli;

use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Import\Creche_Importer;
use CrecheAdoree\Directory\Import\Ville_Importer;
use CrecheAdoree\Directory\Routing\Router;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Commandes WP-CLI sous le namespace `wp cad`.
 */
final class Cli_Commands {

	public static function register(): void {
		if ( ! class_exists( 'WP_CLI' ) ) {
			return;
		}
		WP_CLI::add_command( 'cad', self::class );
	}

	/**
	 * Affiche les compteurs de l'annuaire Crèche Adorée.
	 *
	 * ## EXAMPLES
	 *
	 *     wp cad status
	 */
	public function status(): void {
		$stats = ( new Creche_Repository() )->get_stats();
		WP_CLI::line( '=== Crèche Adorée — Annuaire ===' );
		foreach ( $stats as $k => $v ) {
			WP_CLI::line( sprintf( '%-18s: %d', $k, $v ) );
		}
	}

	/**
	 * Importe un fichier CSV ou XLSX d'établissements.
	 *
	 * @subcommand import-creches
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Chemin du fichier CSV ou XLSX.
	 *
	 * [--mode=<mode>]
	 * : Mode d'import : create ou update (défaut: create).
	 *
	 * [--status=<status>]
	 * : Statut par défaut si absent : hors_ligne ou en_ligne (défaut: hors_ligne).
	 *
	 * [--dry-run]
	 * : Simulation sans écriture en base.
	 */
	public function import_creches( array $args, array $assoc_args ): void {
		$file = (string) ( $args[0] ?? '' );
		$mode = (string) ( $assoc_args['mode'] ?? 'create' );
		$def  = (string) ( $assoc_args['status'] ?? 'hors_ligne' );
		$dry  = isset( $assoc_args['dry-run'] );

		$importer = new Creche_Importer();
		if ( $mode === 'update' ) {
			$res = $dry
				? $importer->preview_update( $file )
				: $importer->import_update( $file );

			WP_CLI::success(
				sprintf(
					'Mode=%s | total=%d | will_update=%d | updated=%d | unchanged=%d | rejected=%d | addr_changes=%d',
					$dry ? 'preview' : 'update',
					$res['total_rows'],
					$res['will_update'],
					$res['updated'],
					$res['unchanged'],
					$res['rejected'],
					$res['address_changes']
				)
			);
			foreach ( array_slice( $res['errors'], 0, 20 ) as $err ) {
				WP_CLI::line( sprintf( '  ERR L%d [%s] %s: %s', $err['row_num'], $err['code_c'], $err['column'], $err['reason'] ) );
			}
			return;
		}

		$res = $importer->import_create(
			$file,
			array(
				'default_status' => $def,
				'dry_run'        => $dry,
			)
		);

		WP_CLI::success(
			sprintf(
				'Mode=create%s | total=%d | created=%d | rejected=%d | incomplete=%d | geocode_pending=%d | report=%s',
				$dry ? ' (dry-run)' : '',
				$res['total_rows'],
				$res['created'],
				$res['rejected'],
				$res['incomplete'],
				$res['geocode_pending'],
				$res['report_filename'] ?: 'none'
			)
		);
		foreach ( array_slice( $res['errors'], 0, 20 ) as $err ) {
			WP_CLI::line( sprintf( '  ERR L%d [%s] %s: %s', $err['row_num'], $err['code_c'], $err['column'], $err['reason'] ) );
		}
	}

	/**
	 * Importe un fichier CSV ou XLSX de textes SEO villes.
	 *
	 * @subcommand import-villes
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Chemin du fichier CSV ou XLSX.
	 */
	public function import_villes( array $args ): void {
		$file = (string) ( $args[0] ?? '' );
		$res  = ( new Ville_Importer() )->import_villes( $file );

		WP_CLI::success(
			sprintf(
				'Villes | total=%d | updated=%d | skipped_empty=%d | errors=%d',
				$res['total_rows'],
				$res['updated'],
				$res['skipped_empty'],
				count( $res['errors'] )
			)
		);
		foreach ( array_slice( $res['errors'], 0, 20 ) as $err ) {
			WP_CLI::line( sprintf( '  ERR L%d [%s]: %s', $err['row_num'], $err['label'], $err['reason'] ) );
		}
	}

	/**
	 * Réenregistre et vide les règles de réécriture WordPress.
	 */
	public function flush(): void {
		Router::register_rewrite_rules();
		flush_rewrite_rules();
		WP_CLI::success( 'Rewrite rules flushed.' );
	}
}
