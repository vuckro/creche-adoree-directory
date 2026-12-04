<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Cli;

use CrecheAdoree\Directory\Batch\Batch_Publisher;
use CrecheAdoree\Directory\Data\V1_Redirects_Data;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Geo\Geocoder;
use CrecheAdoree\Directory\Import\Creche_Importer;
use CrecheAdoree\Directory\Import\Ville_Importer;
use CrecheAdoree\Directory\Routing\Router;
use CrecheAdoree\Directory\Seo\Sitemap_Generator;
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
	 * Publie ou dépublie un lot filtré de crèches.
	 *
	 * @subcommand publish-batch
	 *
	 * ## OPTIONS
	 *
	 * [--dept=<dept>]
	 * : Code département (ex: 75, 92).
	 *
	 * [--type=<type>]
	 * : Type (creche_collective ou micro_creche).
	 *
	 * [--limit=<limit>]
	 * : Nombre maximum de fiches.
	 *
	 * [--status=<status>]
	 * : Statut cible : en_ligne ou hors_ligne (défaut: en_ligne).
	 */
	public function publish_batch( array $args, array $assoc_args ): void {
		$target  = (string) ( $assoc_args['status'] ?? 'en_ligne' );
		$current = $target === 'en_ligne' ? 'hors_ligne' : 'en_ligne';

		$filters = array(
			'current_status'     => $current,
			'departement_code'   => (string) ( $assoc_args['dept'] ?? '' ),
			'type_etablissement' => (string) ( $assoc_args['type'] ?? '' ),
			'limit'              => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 0,
		);

		$res = Batch_Publisher::instance()->publish_now( $filters, $target );
		WP_CLI::success( sprintf( 'Lot traité : %d fiche(s) passée(s) en statut %s.', $res['affected'], $res['target_status'] ) );
	}

	/**
	 * Lance le géocodage BAN/IGN sur les fiches en attente (ou en échec).
	 *
	 * @subcommand geocode
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<limit>]
	 * : Nombre maximum de fiches à traiter (défaut: 50).
	 *
	 * [--retry-failed]
	 * : Retenter aussi les fiches précédemment en échec.
	 */
	public function geocode( array $args, array $assoc_args ): void {
		$limit        = max( 1, (int) ( $assoc_args['limit'] ?? 50 ) );
		$retry_failed = isset( $assoc_args['retry-failed'] );

		$res = Geocoder::instance()->process_batch( $limit, $retry_failed );
		WP_CLI::success(
			sprintf(
				'Géocodage | traitées=%d | ok=%d | échecs=%d | verrouillées=%d | restantes=%d',
				$res['processed'],
				$res['ok'],
				$res['failed'],
				$res['skipped_locked'],
				$res['remaining']
			)
		);
	}

	/**
	 * Synchronise les redirections 301 des 34 pages V1 dont la cible V2 est active.
	 *
	 * @subcommand sync-v1-redirects
	 */
	public function sync_v1_redirects(): void {
		$res = V1_Redirects_Data::sync_active_redirects();
		WP_CLI::success(
			sprintf(
				'Redirections V1 | activées=%d | ignorées (cible inactive)=%d',
				$res['activated'],
				$res['skipped_inactive']
			)
		);
	}

	/**
	 * Réenregistre et vide les règles de réécriture WordPress.
	 */
	public function flush(): void {
		Router::register_rewrite_rules();
		Sitemap_Generator::register_rewrite_rules();
		flush_rewrite_rules();
		WP_CLI::success( 'Rewrite rules flushed.' );
	}
}
