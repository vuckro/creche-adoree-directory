<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Geo;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Schema;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Directory_Cache;
use CrecheAdoree\Directory\Import\Validator;
use CrecheAdoree\Directory\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Géocodage automatique à l'écriture / en tâche de fond via API Adresse Géoplateforme IGN.
 */
final class Geocoder {

	public const HOOK_GEOCODE_BATCH = 'cad_geocode_batch';
	private const AS_GROUP        = 'cad-geocode';

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( self::HOOK_GEOCODE_BATCH, array( $this, 'handle_scheduled_batch' ), 10, 1 );
	}

	public function handle_scheduled_batch( int $limit = 20 ): void {
		$limit  = max( 1, $limit );
		$result = $this->process_batch( $limit );

		// Re-planifie explicitement le lot suivant : en contexte cron / Action Scheduler,
		// l'action en cours compte encore comme « planifiée » et bloquerait enqueue_pending().
		if ( $result['remaining'] > 0 && $result['processed'] > 0 ) {
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( time() + 5, self::HOOK_GEOCODE_BATCH, array( $limit ), self::AS_GROUP );
			} else {
				wp_schedule_single_event( time() + 5, self::HOOK_GEOCODE_BATCH, array( $limit ) );
			}
		}
	}

	/**
	 * Planifie un passage asynchrone en arrière-plan s'il n'est pas déjà en attente.
	 */
	public function enqueue_pending( int $batch_size = 20 ): void {
		if ( function_exists( 'as_next_scheduled_action' ) && function_exists( 'as_enqueue_async_action' ) ) {
			if ( as_next_scheduled_action( self::HOOK_GEOCODE_BATCH, array( $batch_size ), self::AS_GROUP ) === false ) {
				as_enqueue_async_action( self::HOOK_GEOCODE_BATCH, array( $batch_size ), self::AS_GROUP );
			}
			return;
		}

		if ( ! wp_next_scheduled( self::HOOK_GEOCODE_BATCH, array( $batch_size ) ) ) {
			wp_schedule_single_event( time() + 2, self::HOOK_GEOCODE_BATCH, array( $batch_size ) );
		}
	}

	/**
	 * Géocode une adresse via l'API Adresse / Géoplateforme IGN.
	 *
	 * @return array{ok: bool, lat: ?float, lng: ?float, score: float, reason: string}
	 */
	public function geocode_address( string $adresse, string $cp, string $ville, string $dept_code = '' ): array {
		$adresse = trim( $adresse );
		$cp      = trim( $cp );
		$ville   = trim( $ville );

		if ( $adresse === '' || $cp === '' || $ville === '' ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => 0.0,
				'reason' => 'Adresse, CP ou ville manquant.',
			);
		}

		$candidates = array( $adresse );
		if ( str_contains( $adresse, '/' ) ) {
			$parts = explode( '/', $adresse );
			$first = trim( $parts[0] );
			if ( $first !== '' ) {
				$candidates[] = $first;
			}
		}
		$cleaned = trim( (string) preg_replace( '/\b(hall|bat|batiment|bât|bâtiment|esc|escalier|porte|appt|étage|etage)\s*[a-z0-9-]*/iu', '', $candidates[ count( $candidates ) - 1 ] ) );
		if ( $cleaned !== '' && ! in_array( $cleaned, $candidates, true ) ) {
			$candidates[] = $cleaned;
		}

		if ( $dept_code === '' ) {
			$dept_code = (string) ( Departments_Data::departement_code_from_cp( $cp ) ?? '' );
		}

		$last_reason = 'Aucun résultat retourné par l\'API BAN.';
		foreach ( $candidates as $cand ) {
			$res = $this->query_ban( $cand, $cp, $ville, $dept_code );
			if ( $res['ok'] ) {
				return $res;
			}
			$last_reason = $res['reason'];
		}

		return array(
			'ok'     => false,
			'lat'    => null,
			'lng'    => null,
			'score'  => 0.0,
			'reason' => $last_reason,
		);
	}

	private function query_ban( string $adresse, string $cp, string $ville, string $dept_code ): array {
		$base = (string) Settings::get( 'ban_geocode_url', 'https://data.geopf.fr/geocodage/search' );
		$url  = add_query_arg(
			array(
				'q'        => trim( $adresse . ' ' . $cp . ' ' . $ville ),
				'postcode' => $cp,
				'limit'    => 1,
			),
			$base
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 8,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => 0.0,
				'reason' => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => 0.0,
				'reason' => sprintf( 'Erreur HTTP %d de l\'API BAN.', $code ),
			);
		}

		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $json ) || empty( $json['features'][0] ) ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => 0.0,
				'reason' => 'Aucun résultat géocodage.',
			);
		}

		$feat   = $json['features'][0];
		$coords = $feat['geometry']['coordinates'] ?? array();
		$score  = (float) ( $feat['properties']['score'] ?? 0.0 );

		if ( ! isset( $coords[0], $coords[1] ) ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => $score,
				'reason' => 'Coordonnées absentes de la réponse BAN.',
			);
		}

		$lng = round( (float) $coords[0], 7 );
		$lat = round( (float) $coords[1], 7 );

		if ( $score < 0.45 ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => $score,
				'reason' => sprintf( 'Score de confiance insuffisant (%.2f).', $score ),
			);
		}

		if ( ! Validator::is_plausible_france_coords( $lat, $lng, $dept_code ) ) {
			return array(
				'ok'     => false,
				'lat'    => null,
				'lng'    => null,
				'score'  => $score,
				'reason' => 'Coordonnées retournées hors zone France.',
			);
		}

		return array(
			'ok'     => true,
			'lat'    => $lat,
			'lng'    => $lng,
			'score'  => $score,
			'reason' => '',
		);
	}

	/**
	 * Géocode et met à jour une fiche crèche donnée.
	 *
	 * @return array{status: string, lat: ?float, lng: ?float, reason: string}
	 */
	public function geocode_creche( int $creche_id, bool $force = false ): array {
		$repo   = new Creche_Repository();
		$creche = $repo->find_by_id( $creche_id );
		if ( ! $creche ) {
			return array( 'status' => 'not_found', 'lat' => null, 'lng' => null, 'reason' => 'Fiche introuvable.' );
		}

		if ( ! $force && ! empty( $creche->coordonnees_verrouillees ) ) {
			return array( 'status' => 'skipped_locked', 'lat' => null, 'lng' => null, 'reason' => 'Coordonnées verrouillées.' );
		}

		$res = $this->geocode_address(
			(string) $creche->adresse,
			(string) $creche->code_postal,
			(string) $creche->ville_nom,
			(string) $creche->departement_code
		);

		if ( $res['ok'] ) {
			$has_desc = trim( wp_strip_all_tags( (string) ( $creche->description ?? '' ) ) ) !== '';
			$repo->update(
				$creche_id,
				array(
					'latitude'       => $res['lat'],
					'longitude'      => $res['lng'],
					'geocode_status' => 'ok',
					'is_incomplete'  => $has_desc ? 0 : 1,
				)
			);
			return array( 'status' => 'ok', 'lat' => $res['lat'], 'lng' => $res['lng'], 'reason' => '' );
		}

		$repo->update(
			$creche_id,
			array(
				'geocode_status' => 'failed',
				'is_incomplete'  => 1,
			)
		);
		return array( 'status' => 'failed', 'lat' => null, 'lng' => null, 'reason' => $res['reason'] );
	}

	/**
	 * Traite un lot de fiches en attente (ou en échec si $retry_failed = true).
	 *
	 * @return array{processed: int, ok: int, failed: int, skipped_locked: int, remaining: int}
	 */
	public function process_batch( int $limit = 20, bool $retry_failed = false ): array {
		global $wpdb;
		$table   = Schema::creches_table();
		$status  = $retry_failed ? array( 'pending', 'failed' ) : array( 'pending' );
		$in_sql  = implode( ',', array_fill( 0, count( $status ), '%s' ) );
		$params  = array_merge( $status, array( max( 1, $limit ) ) );

		$ids = array_map(
			'intval',
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE coordonnees_verrouillees = 0 AND geocode_status IN ({$in_sql}) ORDER BY id ASC LIMIT %d",
					...$params
				)
			)
		);

		$ok             = 0;
		$failed         = 0;
		$skipped_locked = 0;

		foreach ( $ids as $idx => $id ) {
			if ( $idx > 0 ) {
				usleep( 80000 );
			}
			$res = $this->geocode_creche( $id );
			if ( $res['status'] === 'ok' ) {
				++$ok;
			} elseif ( $res['status'] === 'skipped_locked' ) {
				++$skipped_locked;
			} else {
				++$failed;
			}
		}

		if ( $ok > 0 ) {
			( new Ville_Repository() )->refresh_centroids();
		}

		$remaining = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table} WHERE coordonnees_verrouillees = 0 AND geocode_status = 'pending'"
		);

		// Purge unique des caches quand la file est vidée (et non à chaque lot de 20).
		if ( $remaining === 0 && $ok > 0 ) {
			Directory_Cache::invalidate();
		}

		if ( $remaining > 0 && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$this->enqueue_pending( $limit );
		}

		return array(
			'processed'      => count( $ids ),
			'ok'             => $ok,
			'failed'         => $failed,
			'skipped_locked' => $skipped_locked,
			'remaining'      => $remaining,
		);
	}

	/**
	 * Exporte le rapport CSV des adresses en échec ou en attente de géocodage.
	 */
	public function stream_failed_csv(): void {
		global $wpdb;
		$table = Schema::creches_table();
		$rows  = $wpdb->get_results(
			"SELECT id, code_c, nom, adresse, code_postal, ville_nom, geocode_status
			 FROM {$table}
			 WHERE geocode_status IN ('failed', 'pending')
			 ORDER BY code_c ASC"
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="rapport-geocodage-' . gmdate( 'Y-m-d_H\hi' ) . '.csv"' );

		$out = fopen( 'php://output', 'wb' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'Code C', 'Nom crèche', 'Adresse', 'CP', 'Ville', 'Statut géocodage', 'Lien édition WordPress' ), ';', '"', '\\' );

		foreach ( $rows as $r ) {
			fputcsv(
				$out,
				array(
					(string) $r->code_c,
					(string) $r->nom,
					(string) $r->adresse,
					(string) $r->code_postal,
					(string) $r->ville_nom,
					(string) $r->geocode_status,
					admin_url( 'admin.php?page=cad-creches&action=edit&id=' . (int) $r->id ),
				),
				';',
				'"',
				'\\'
			);
		}
		fclose( $out );
		exit;
	}
}
