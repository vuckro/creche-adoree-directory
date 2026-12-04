<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Import;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Directory_Cache;
use CrecheAdoree\Directory\Geo\Geocoder;

defined( 'ABSPATH' ) || exit;

/**
 * Importeur Création et Modification (prévisualisation + règle anti-effacement + 301).
 */
final class Creche_Importer {

	private Creche_Repository $creches;
	private Ville_Repository $villes;
	private Redirect_Repository $redirects;

	public function __construct() {
		$this->creches   = new Creche_Repository();
		$this->villes    = new Ville_Repository();
		$this->redirects = new Redirect_Repository();
	}

	/**
	 * Import Mode Création (CDC v2 §9.1) : rejette les Code C existants et les lignes invalides.
	 *
	 * @return array{
	 *     total_rows: int,
	 *     created: int,
	 *     rejected: int,
	 *     incomplete: int,
	 *     geocode_pending: int,
	 *     errors: array<int, array{row_num: int, code_c: string, column: string, reason: string}>,
	 *     report_filename: string
	 * }
	 */
	public function import_create( string $file_path, array $options = array() ): array {
		$this->prepare_long_run();
		$published_ids = array();
		$has_writes    = false;

		$orig_name      = (string) ( $options['original_filename'] ?? '' );
		$default_status = (string) ( $options['default_status'] ?? 'hors_ligne' );
		$dry_run        = ! empty( $options['dry_run'] );

		$parsed = Spreadsheet_Reader::read( $file_path, $orig_name );

		$created         = 0;
		$rejected        = 0;
		$incomplete      = 0;
		$geocode_pending = 0;
		$errors          = array();
		$seen_codes      = array();

		foreach ( $parsed['rows'] as $row ) {
			$row_num = $row['row_num'];
			$mapped  = Validator::map_creche_row( $row['data'] );

			// Ignore une ligne entièrement vide.
			if ( implode( '', $mapped ) === '' ) {
				continue;
			}

			$check = Validator::validate_for_create( $mapped, $default_status );
			$code  = (string) ( $check['data']['code_c'] ?? '' );

			if ( ! $check['valid'] ) {
				++$rejected;
				foreach ( $check['errors'] as $err ) {
					$errors[] = array(
						'row_num' => $row_num,
						'code_c'  => $code,
						'column'  => $err['column'],
						'reason'  => $err['reason'],
					);
				}
				continue;
			}

			// Doublon dans le fichier même.
			if ( isset( $seen_codes[ $code ] ) ) {
				++$rejected;
				$errors[] = array(
					'row_num' => $row_num,
					'code_c'  => $code,
					'column'  => 'Code C',
					'reason'  => sprintf( 'Code C %s en doublon dans le fichier (déjà vu ligne %d).', $code, $seen_codes[ $code ] ),
				);
				continue;
			}
			$seen_codes[ $code ] = $row_num;

			// En mode Création, un Code C déjà présent en base est strictement rejeté (jamais écrasé).
			if ( $this->creches->find_by_code_c( $code ) !== null ) {
				++$rejected;
				$errors[] = array(
					'row_num' => $row_num,
					'code_c'  => $code,
					'column'  => 'Code C',
					'reason'  => sprintf( 'Code C %s déjà existant en base (utilisez le mode Modification).', $code ),
				);
				continue;
			}

			if ( ! $dry_run ) {
				$ville = $this->villes->find_or_create_from_cp_and_name(
					(string) $check['data']['code_postal'],
					(string) $check['data']['ville_nom']
				);
				if ( ! $ville ) {
					++$rejected;
					$errors[] = array(
						'row_num' => $row_num,
						'code_c'  => $code,
						'column'  => 'Ville/CP',
						'reason'  => 'Impossible de résoudre ou créer la ville associée.',
					);
					continue;
				}

				$insert_data             = $check['data'];
				$insert_data['ville_id'] = (int) $ville->id;
				$new_id                  = $this->creches->insert( $insert_data );
				if ( ( $insert_data['statut'] ?? '' ) === 'en_ligne' ) {
					$published_ids[] = $new_id;
				}
			}

			++$created;
			if ( ! empty( $check['data']['is_incomplete'] ) ) {
				++$incomplete;
			}
			if ( ( $check['data']['geocode_status'] ?? '' ) === 'pending' ) {
				++$geocode_pending;
			}
		}

		if ( ! $dry_run && $created > 0 ) {
			$this->after_write( $published_ids );
		}

		$report_filename = $errors && ! $dry_run ? $this->write_error_report( $errors, 'create' ) : '';
		if ( ! $dry_run && $geocode_pending > 0 ) {
			Geocoder::instance()->enqueue_pending();
		}

		return array(
			'total_rows'      => count( $parsed['rows'] ),
			'created'         => $created,
			'rejected'        => $rejected,
			'incomplete'      => $incomplete,
			'geocode_pending' => $geocode_pending,
			'errors'          => $errors,
			'report_filename' => $report_filename,
		);
	}

	/**
	 * Prévisualise les changements d'un fichier avant d'exécuter le Mode Modification (CDC v2 §9.2).
	 *
	 * @return array{
	 *     total_rows: int,
	 *     will_update: int,
	 *     unchanged: int,
	 *     rejected: int,
	 *     address_changes: int,
	 *     locked_gps_skipped: int,
	 *     field_counts: array<string, int>,
	 *     samples: array<int, array{code_c: string, nom: string, fields: array<int, string>}>,
	 *     errors: array<int, array{row_num: int, code_c: string, column: string, reason: string}>
	 * }
	 */
	public function preview_update( string $file_path, string $orig_name = '' ): array {
		return $this->run_update_pipeline( $file_path, $orig_name, true );
	}

	/**
	 * Exécute la mise à jour en Mode Modification (règle anti-effacement + 301 si changement ville/CP).
	 */
	public function import_update( string $file_path, string $orig_name = '' ): array {
		return $this->run_update_pipeline( $file_path, $orig_name, false );
	}

	private function run_update_pipeline( string $file_path, string $orig_name, bool $dry_run ): array {
		$this->prepare_long_run();
		$published_ids = array();
		$has_writes    = false;

		$parsed = Spreadsheet_Reader::read( $file_path, $orig_name );

		$will_update        = 0;
		$unchanged          = 0;
		$rejected           = 0;
		$address_changes    = 0;
		$locked_gps_skipped = 0;
		$field_counts       = array();
		$samples            = array();
		$errors             = array();

		foreach ( $parsed['rows'] as $row ) {
			$row_num = $row['row_num'];
			$mapped  = Validator::map_creche_row( $row['data'] );
			if ( implode( '', $mapped ) === '' ) {
				continue;
			}

			$code = Slugger::normalize_code_c( $mapped['code_c'] ?? '' );
			if ( $code === '' ) {
				++$rejected;
				$errors[] = array(
					'row_num' => $row_num,
					'code_c'  => '',
					'column'  => 'Code C',
					'reason'  => 'Code C obligatoire pour la modification.',
				);
				continue;
			}

			$existing = $this->creches->find_by_code_c( $code );
			if ( ! $existing ) {
				++$rejected;
				$errors[] = array(
					'row_num' => $row_num,
					'code_c'  => $code,
					'column'  => 'Code C',
					'reason'  => sprintf( 'Code C %s inconnu en base.', $code ),
				);
				continue;
			}

			[ $diff, $row_errors, $addr_changed, $locked_skip ] = $this->compute_update_diff( $existing, $mapped );
			if ( $row_errors ) {
				++$rejected;
				foreach ( $row_errors as $err ) {
					$errors[] = array(
						'row_num' => $row_num,
						'code_c'  => $code,
						'column'  => $err['column'],
						'reason'  => $err['reason'],
					);
				}
				continue;
			}

			if ( empty( $diff ) ) {
				++$unchanged;
				continue;
			}

			++$will_update;
			if ( $addr_changed ) {
				++$address_changes;
			}
			if ( $locked_skip ) {
				++$locked_gps_skipped;
			}

			foreach ( array_keys( $diff ) as $col ) {
				if ( in_array( $col, array( 'is_incomplete', 'geocode_status', 'ville_id', 'departement_code', 'is_partenaire', 'type_etablissement' ), true ) ) {
					continue;
				}
				$field_counts[ $col ] = ( $field_counts[ $col ] ?? 0 ) + 1;
			}

			if ( count( $samples ) < 25 ) {
				$samples[] = array(
					'code_c' => $code,
					'nom'    => (string) ( $diff['nom'] ?? $existing->nom ),
					'fields' => array_keys( $diff ),
				);
			}

			if ( ! $dry_run ) {
				$old_ville = $this->villes->find_by_id( (int) $existing->ville_id );
				$old_path  = $old_ville ? $this->creches->build_public_path( $existing, $old_ville ) : '';

				// Résolution éventuelle de la nouvelle ville si CP ou Ville modifié.
				if ( isset( $diff['code_postal'] ) || isset( $diff['ville_nom'] ) ) {
					$new_cp    = (string) ( $diff['code_postal'] ?? $existing->code_postal );
					$new_vnom  = (string) ( $diff['ville_nom'] ?? $existing->ville_nom );
					$new_ville = $this->villes->find_or_create_from_cp_and_name( $new_cp, $new_vnom );
					if ( $new_ville ) {
						$diff['ville_id']         = (int) $new_ville->id;
						$diff['departement_code'] = (string) $new_ville->departement_code;
					}
				}

				$this->creches->update( (int) $existing->id, $diff );
				$has_writes = true;
				if ( ( $diff['statut'] ?? '' ) === 'en_ligne' ) {
					$published_ids[] = (int) $existing->id;
				}

				// Si la fiche est en ligne et que l'URL change, enregistrer une 301 directe.
				$updated = $this->creches->find_by_id( (int) $existing->id );
				if ( $updated && $updated->statut === 'en_ligne' && $old_path !== '' ) {
					$new_ville = $this->villes->find_by_id( (int) $updated->ville_id );
					$new_path  = $new_ville ? $this->creches->build_public_path( $updated, $new_ville ) : '';
					if ( $new_path !== '' && $new_path !== $old_path ) {
						$this->redirects->upsert_redirect( $old_path, $new_path, 301, 'creche', (int) $updated->id );
					}
				}
			}
		}

		if ( ! $dry_run && $has_writes ) {
			$this->after_write( $published_ids );
		}

		$report_filename = $errors && ! $dry_run ? $this->write_error_report( $errors, 'update' ) : '';
		if ( ! $dry_run && $address_changes > 0 ) {
			Geocoder::instance()->enqueue_pending();
		}

		return array(
			'total_rows'         => count( $parsed['rows'] ),
			'will_update'        => $will_update,
			'updated'            => $dry_run ? 0 : $will_update,
			'unchanged'          => $unchanged,
			'rejected'           => $rejected,
			'address_changes'    => $address_changes,
			'locked_gps_skipped' => $locked_gps_skipped,
			'field_counts'       => $field_counts,
			'samples'            => $samples,
			'errors'             => $errors,
			'report_filename'    => $report_filename,
		);
	}

	/**
	 * Calcule le diff champ par champ en ignorant toute cellule vide (règle anti-effacement).
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, array{column: string, reason: string}>, 2: bool, 3: bool}
	 */
	private function compute_update_diff( object $existing, array $mapped ): array {
		$diff       = array();
		$errors     = array();
		$clear_token = '[VIDER]';

		$text_fields = array(
			'nom',
			'gestionnaire',
			'franchise',
			'adresse',
			'ville_nom',
			'horaires',
			'surface',
			'description',
			'avantages',
			'meta_description',
		);

		foreach ( $text_fields as $field ) {
			if ( ! array_key_exists( $field, $mapped ) ) {
				continue;
			}
			$val = trim( (string) $mapped[ $field ] );
			if ( $val === '' ) {
				continue; // Règle d'or anti-effacement : une cellule vide n'efface jamais.
			}
			$target = $val === $clear_token ? '' : $val;
			if ( (string) ( $existing->{$field} ?? '' ) !== $target ) {
				$diff[ $field ] = $target;
			}
		}

		if ( ! empty( $mapped['date_ouverture'] ) ) {
			$val = $mapped['date_ouverture'] === $clear_token ? '' : Spreadsheet_Reader::format_excel_date( $mapped['date_ouverture'] );
			if ( (string) $existing->date_ouverture !== $val ) {
				$diff['date_ouverture'] = $val;
			}
		}

		if ( ! empty( $mapped['etat_contractuel'] ) ) {
			$etat = trim( $mapped['etat_contractuel'] );
			if ( (string) $existing->etat_contractuel !== $etat ) {
				$diff['etat_contractuel'] = $etat;
				$diff['is_partenaire']    = Validator::infer_partenaire( $etat );
			}
		}

		if ( ! empty( $mapped['statut'] ) ) {
			$st = Validator::normalize_status( $mapped['statut'], (string) $existing->statut );
			if ( (string) $existing->statut !== $st ) {
				$diff['statut'] = $st;
			}
		}

		if ( ! empty( $mapped['statut_juridique'] ) ) {
			$jur = Validator::normalize_legal_status( $mapped['statut_juridique'] );
			if ( (string) $existing->statut_juridique !== $jur ) {
				$diff['statut_juridique'] = $jur;
			}
		}

		if ( ! empty( $mapped['type'] ) ) {
			$type_raw = trim( $mapped['type'] );
			$type     = Validator::normalize_type( $type_raw );
			if ( $type === null ) {
				$errors[] = array( 'column' => 'Type', 'reason' => sprintf( 'Type inconnu (%s).', $type_raw ) );
			} elseif ( (string) $existing->type_etablissement !== $type || (string) $existing->type_libelle !== $type_raw ) {
				$diff['type_etablissement'] = $type;
				$diff['type_libelle']       = $type_raw;
			}
		}

		if ( ! empty( $mapped['code_postal'] ) ) {
			$cp = Slugger::normalize_cp( $mapped['code_postal'] );
			if ( ! Slugger::is_valid_cp( $cp ) ) {
				$errors[] = array( 'column' => 'CP', 'reason' => sprintf( 'Code postal invalide (%s).', $mapped['code_postal'] ) );
			} elseif ( Departments_Data::departement_code_from_cp( $cp ) === null ) {
				$errors[] = array( 'column' => 'CP', 'reason' => sprintf( 'Département introuvable (%s).', $cp ) );
			} elseif ( (string) $existing->code_postal !== $cp ) {
				$diff['code_postal']      = $cp;
				$diff['departement_code'] = Departments_Data::departement_code_from_cp( $cp );
			}
		}

		if ( ! empty( $mapped['capacite'] ) ) {
			$cap_raw = preg_replace( '/\s+/', '', $mapped['capacite'] ) ?? '';
			if ( ! ctype_digit( $cap_raw ) ) {
				$errors[] = array( 'column' => 'Capacité', 'reason' => sprintf( 'Capacité invalide (%s).', $cap_raw ) );
			} else {
				$cap = (int) $cap_raw;
				if ( (int) $existing->capacite !== $cap ) {
					$diff['capacite'] = $cap;
				}
			}
		}

		$addr_changed = isset( $diff['adresse'] ) || isset( $diff['code_postal'] ) || isset( $diff['ville_nom'] );
		$locked_skip  = false;
		$dept_for_geo = (string) ( $diff['departement_code'] ?? $existing->departement_code );

		$lat_in = trim( $mapped['latitude'] ?? '' );
		$lng_in = trim( $mapped['longitude'] ?? '' );
		if ( $lat_in !== '' || $lng_in !== '' ) {
			[ $lat, $lng, $geo_status, $geo_error ] = Validator::parse_coordinates( $lat_in, $lng_in, $dept_for_geo );
			if ( $geo_error !== null ) {
				$errors[] = array( 'column' => 'Latitude/Longitude', 'reason' => $geo_error );
			} elseif ( $lat !== null && $lng !== null ) {
				$old_lat = $existing->latitude !== null ? round( (float) $existing->latitude, 7 ) : null;
				$old_lng = $existing->longitude !== null ? round( (float) $existing->longitude, 7 ) : null;
				if ( $old_lat !== $lat || $old_lng !== $lng ) {
					if ( ! empty( $existing->coordonnees_verrouillees ) ) {
						$locked_skip = true;
					} else {
						$diff['latitude']       = $lat;
						$diff['longitude']      = $lng;
						$diff['geocode_status'] = $geo_status;
					}
				}
			}
		} elseif ( $addr_changed ) {
			if ( ! empty( $existing->coordonnees_verrouillees ) ) {
				$locked_skip = true;
			} else {
				$diff['geocode_status'] = 'pending';
			}
		}

		if ( ! empty( $diff ) ) {
			$final_desc            = array_key_exists( 'description', $diff ) ? $diff['description'] : (string) $existing->description;
			$final_lat             = array_key_exists( 'latitude', $diff ) ? $diff['latitude'] : $existing->latitude;
			$final_lng             = array_key_exists( 'longitude', $diff ) ? $diff['longitude'] : $existing->longitude;
			$diff['is_incomplete'] = ( trim( (string) $final_desc ) === '' || $final_lat === null || $final_lng === null ) ? 1 : 0;
		}

		return array( $diff, $errors, $addr_changed, $locked_skip );
	}

	/**
	 * Écrit un rapport d'erreurs CSV téléchargeable dans wp-content/uploads/cad-reports/.
	 *
	 * @param array<int, array{row_num: int, code_c: string, column: string, reason: string}> $errors
	 */
	/**
	 * Un import de plusieurs milliers de lignes dépasse les limites PHP par défaut d'o2switch.
	 */
	private function prepare_long_run(): void {
		wp_raise_memory_limit( 'admin' );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
	}

	/**
	 * Effets de bord communs après écriture : levée des anciennes 301/410 sur les fiches publiées,
	 * centroïdes, redirections V1 et purge des caches.
	 *
	 * @param array<int, int> $published_ids
	 */
	private function after_write( array $published_ids ): void {
		if ( $published_ids ) {
			$this->redirects->clear_for_creche_ids( $published_ids );
		}
		Directory_Cache::invalidate();
	}

	private function write_error_report( array $errors, string $mode ): string {
		$dir = self::reports_dir();
		if ( ! is_dir( $dir ) ) {
			return '';
		}

		$filename = sprintf( 'rapport-erreurs-%s-%s.csv', $mode, gmdate( 'Y-m-d_His' ) );
		$path     = $dir . '/' . $filename;
		$fh       = fopen( $path, 'wb' );
		if ( ! $fh ) {
			return '';
		}

		fwrite( $fh, "\xEF\xBB\xBF" );
		fputcsv( $fh, array( 'Ligne', 'Code C', 'Colonne', 'Motif' ), ';', '"', '\\' );
		foreach ( $errors as $err ) {
			fputcsv(
				$fh,
				array(
					(string) $err['row_num'],
					(string) $err['code_c'],
					(string) $err['column'],
					(string) $err['reason'],
				),
				';',
				'"',
				'\\'
			);
		}
		fclose( $fh );

		return $filename;
	}

	/**
	 * Dossier privé des fichiers d'import en attente et des rapports (jamais accessible publiquement)
	 * ; les fichiers de plus de 48 h sont purgés automatiquement.
	 */
	public static function reports_dir(): string {
		$upload = wp_upload_dir();
		$dir    = trailingslashit( $upload['basedir'] ) . 'cad-reports';

		if ( wp_mkdir_p( $dir ) ) {
			if ( ! file_exists( $dir . '/.htaccess' ) ) {
				file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			}
			if ( ! file_exists( $dir . '/index.php' ) ) {
				file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
			}
			foreach ( (array) glob( $dir . '/*.{csv,xlsx}', GLOB_BRACE ) as $file ) {
				if ( is_string( $file ) && filemtime( $file ) < time() - 2 * DAY_IN_SECONDS ) {
					wp_delete_file( $file );
				}
			}
		}

		return $dir;
	}
}
