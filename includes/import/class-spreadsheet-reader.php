<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Import;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

/**
 * Lecteur natif CSV (UTF-8 BOM / ISO-8859-1, ; ou ,) et XLSX (ZipArchive + SimpleXML).
 */
final class Spreadsheet_Reader {

	/**
	 * Lit un fichier CSV ou XLSX et retourne les en-têtes et les lignes indexées par nom d'en-tête.
	 *
	 * @return array{headers: array<int, string>, rows: array<int, array{row_num: int, data: array<string, string>}>}
	 */
	public static function read( string $file_path, string $original_filename = '' ): array {
		if ( ! is_readable( $file_path ) ) {
			throw new RuntimeException( __( 'Fichier introuvable ou illisible.', 'creche-adoree-directory' ) );
		}

		$ext = strtolower( pathinfo( $original_filename !== '' ? $original_filename : $file_path, PATHINFO_EXTENSION ) );
		if ( $ext === 'xlsx' || self::is_zip_file( $file_path ) ) {
			return self::read_xlsx( $file_path );
		}

		return self::read_csv( $file_path );
	}

	private static function is_zip_file( string $file_path ): bool {
		$fh = fopen( $file_path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$magic = fread( $fh, 4 );
		fclose( $fh );
		return $magic === "PK\x03\x04";
	}

	/**
	 * @return array{headers: array<int, string>, rows: array<int, array{row_num: int, data: array<string, string>}>}
	 */
	private static function read_csv( string $file_path ): array {
		$raw = file_get_contents( $file_path );
		if ( $raw === false ) {
			throw new RuntimeException( __( 'Impossible de lire le fichier CSV.', 'creche-adoree-directory' ) );
		}

		// Supprime le BOM UTF-8 éventuel.
		if ( str_starts_with( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 );
		} elseif ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$converted = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252,ISO-8859-1' );
			if ( is_string( $converted ) ) {
				$raw = $converted;
			}
		}

		// Détecte le séparateur sur la première ligne non vide.
		$first_line = strtok( $raw, "\r\n" ) ?: '';
		$semicolons = substr_count( $first_line, ';' );
		$commas     = substr_count( $first_line, ',' );
		$delimiter  = $semicolons >= $commas ? ';' : ',';

		$stream = fopen( 'php://temp', 'r+' );
		if ( ! $stream ) {
			throw new RuntimeException( __( 'Erreur ouverture flux temporaire CSV.', 'creche-adoree-directory' ) );
		}
		fwrite( $stream, $raw );
		rewind( $stream );

		$headers  = array();
		$rows     = array();
		$row_num  = 0;

		while ( ( $fields = fgetcsv( $stream, 0, $delimiter, '"', '\\' ) ) !== false ) {
			++$row_num;
			if ( $row_num === 1 ) {
				$headers = array_map( static fn( $h ): string => trim( (string) $h ), $fields );
				continue;
			}

			$assoc = array();
			foreach ( $headers as $idx => $col_name ) {
				if ( $col_name === '' ) {
					continue;
				}
				$assoc[ $col_name ] = isset( $fields[ $idx ] ) ? trim( (string) $fields[ $idx ] ) : '';
			}
			$rows[] = array(
				'row_num' => $row_num,
				'data'    => $assoc,
			);
		}

		fclose( $stream );

		return array(
			'headers' => $headers,
			'rows'    => $rows,
		);
	}

	/**
	 * @return array{headers: array<int, string>, rows: array<int, array{row_num: int, data: array<string, string>}>}
	 */
	private static function read_xlsx( string $file_path ): array {
		if ( ! class_exists( ZipArchive::class ) ) {
			throw new RuntimeException( __( 'Extension PHP ZipArchive requise pour lire les fichiers .xlsx.', 'creche-adoree-directory' ) );
		}

		$zip = new ZipArchive();
		if ( $zip->open( $file_path ) !== true ) {
			throw new RuntimeException( __( 'Impossible d\'ouvrir l\'archive .xlsx.', 'creche-adoree-directory' ) );
		}

		$shared_strings = array();
		$ss_xml         = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( is_string( $ss_xml ) ) {
			$ss_root = @simplexml_load_string( $ss_xml );
			if ( $ss_root instanceof SimpleXMLElement ) {
				foreach ( $ss_root->si as $si ) {
					if ( isset( $si->t ) ) {
						$shared_strings[] = (string) $si->t;
					} else {
						$text = '';
						foreach ( $si->r as $run ) {
							$text .= (string) ( $run->t ?? '' );
						}
						$shared_strings[] = $text;
					}
				}
			}
		}

		// Cherche le premier onglet (sheet1.xml ou premier xl/worksheets/sheet*.xml).
		$sheet_name = 'xl/worksheets/sheet1.xml';
		if ( $zip->locateName( $sheet_name ) === false ) {
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$name = $zip->getNameIndex( $i );
				if ( is_string( $name ) && str_starts_with( $name, 'xl/worksheets/sheet' ) && str_ends_with( $name, '.xml' ) ) {
					$sheet_name = $name;
					break;
				}
			}
		}

		$sheet_xml = $zip->getFromName( $sheet_name );
		$zip->close();

		if ( ! is_string( $sheet_xml ) ) {
			throw new RuntimeException( __( 'Feuille de calcul introuvable dans le fichier .xlsx.', 'creche-adoree-directory' ) );
		}

		$sheet_root = @simplexml_load_string( $sheet_xml );
		if ( ! ( $sheet_root instanceof SimpleXMLElement ) || ! isset( $sheet_root->sheetData->row ) ) {
			throw new RuntimeException( __( 'Contenu XML invalide dans le fichier .xlsx.', 'creche-adoree-directory' ) );
		}

		$col_headers = array(); // Lettre colonne => nom en-tête.
		$headers     = array();
		$rows        = array();
		$first_row   = true;

		foreach ( $sheet_root->sheetData->row as $row_el ) {
			$row_num = (int) ( $row_el['r'] ?? 0 );
			$cells   = array();

			foreach ( $row_el->c as $c ) {
				$ref        = (string) ( $c['r'] ?? '' );
				$col_letter = (string) preg_replace( '/[0-9]+/', '', $ref );
				if ( $col_letter === '' ) {
					continue;
				}

				$type = (string) ( $c['t'] ?? '' );
				$val  = '';

				if ( $type === 's' ) {
					$idx = (int) ( $c->v ?? -1 );
					$val = $shared_strings[ $idx ] ?? '';
				} elseif ( $type === 'inlineStr' ) {
					if ( isset( $c->is->t ) ) {
						$val = (string) $c->is->t;
					} elseif ( isset( $c->is->r ) ) {
						foreach ( $c->is->r as $run ) {
							$val .= (string) ( $run->t ?? '' );
						}
					}
				} elseif ( isset( $c->v ) ) {
					$val = (string) $c->v;
				}

				$cells[ $col_letter ] = trim( $val );
			}

			if ( $first_row ) {
				$first_row = false;
				foreach ( $cells as $col_letter => $header_name ) {
					if ( $header_name !== '' ) {
						$col_headers[ $col_letter ] = $header_name;
						$headers[]                  = $header_name;
					}
				}
				continue;
			}

			$assoc = array();
			foreach ( $col_headers as $col_letter => $header_name ) {
				$assoc[ $header_name ] = $cells[ $col_letter ] ?? '';
			}

			$rows[] = array(
				'row_num' => $row_num > 0 ? $row_num : ( count( $rows ) + 2 ),
				'data'    => $assoc,
			);
		}

		return array(
			'headers' => $headers,
			'rows'    => $rows,
		);
	}

	/**
	 * Convertit un numéro de série de date Excel (ex. 43313) en date lisible dd/mm/YYYY.
	 */
	public static function format_excel_date( string $value ): string {
		$value = trim( $value );
		if ( $value === '' ) {
			return '';
		}
		if ( ctype_digit( $value ) ) {
			$serial = (int) $value;
			if ( $serial >= 20000 && $serial <= 80000 ) {
				$timestamp = ( $serial - 25569 ) * 86400;
				return gmdate( 'd/m/Y', $timestamp );
			}
		}
		return $value;
	}
}
