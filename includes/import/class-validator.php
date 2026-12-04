<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Import;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;

defined( 'ABSPATH' ) || exit;

/**
 * Normalisation et validation métier des lignes d'import Crèches et Villes.
 */
final class Validator {

	/**
	 * Alias d'en-têtes normalisés -> clé canonique interne.
	 *
	 * @var array<string, string>
	 */
	private const CRECHE_HEADER_MAP = array(
		'etat'                         => 'etat_contractuel',
		'statut_contractuel'           => 'etat_contractuel',
		'statut_de_publication'        => 'statut',
		'statut'                       => 'statut',
		'mise_en_ligne'                => 'statut',
		'code_c'                       => 'code_c',
		'nom_creche'                   => 'nom',
		'nom'                          => 'nom',
		'gestionnaire'                 => 'gestionnaire',
		'nom_franchise_groupement'     => 'franchise',
		'franchise'                    => 'franchise',
		'adresse'                      => 'adresse',
		'cp'                           => 'code_postal',
		'code_postal'                  => 'code_postal',
		'ville'                        => 'ville_nom',
		'longitude'                    => 'longitude',
		'lng'                          => 'longitude',
		'latitude'                     => 'latitude',
		'lat'                          => 'latitude',
		'type'                         => 'type',
		'privee_asso_public'           => 'statut_juridique',
		'statut_juridique'             => 'statut_juridique',
		'capacite'                     => 'capacite',
		'horaires'                     => 'horaires',
		'date_ouverture'               => 'date_ouverture',
		'surface_creche'               => 'surface',
		'surface'                      => 'surface',
		'description_de_l_eaje'        => 'description',
		'description'                  => 'description',
		'les_plus_de_la_creche'        => 'avantages',
		'avantages'                    => 'avantages',
		'meta_description'             => 'meta_description',
	);

	/**
	 * Transforme une ligne brute (en-têtes CSV/XLSX) en clés canoniques.
	 *
	 * @param array<string, string> $raw_row
	 * @return array<string, string>
	 */
	public static function map_creche_row( array $raw_row ): array {
		$mapped = array();
		foreach ( $raw_row as $header => $value ) {
			$norm_key = str_replace( '-', '_', Slugger::slugify( $header ) );
			if ( isset( self::CRECHE_HEADER_MAP[ $norm_key ] ) ) {
				$canonical = self::CRECHE_HEADER_MAP[ $norm_key ];
				// Si plusieurs colonnes mappent sur le même champ, garde la non vide.
				if ( ! isset( $mapped[ $canonical ] ) || ( $mapped[ $canonical ] === '' && $value !== '' ) ) {
					$mapped[ $canonical ] = trim( $value );
				}
			}
		}
		return $mapped;
	}

	/**
	 * Transforme une ligne brute ville en clés canoniques.
	 *
	 * @param array<string, string> $raw_row
	 * @return array{cp: string, ville: string, slug: string, description: string, meta_description: string}
	 */
	public static function map_ville_row( array $raw_row ): array {
		$out = array(
			'cp'               => '',
			'ville'            => '',
			'slug'             => '',
			'description'      => '',
			'meta_description' => '',
		);

		foreach ( $raw_row as $header => $value ) {
			$key   = str_replace( '-', '_', Slugger::slugify( $header ) );
			$value = trim( $value );
			if ( in_array( $key, array( 'cp', 'code_postal' ), true ) ) {
				$out['cp'] = $value;
			} elseif ( in_array( $key, array( 'ville', 'nom', 'nom_ville' ), true ) ) {
				$out['ville'] = $value;
			} elseif ( in_array( $key, array( 'slug', 'slug_ville' ), true ) ) {
				$out['slug'] = $value;
			} elseif ( in_array( $key, array( 'description', 'presentation_ville', 'texte', 'texte_seo' ), true ) ) {
				$out['description'] = $value;
			} elseif ( $key === 'meta_description' ) {
				$out['meta_description'] = $value;
			}
		}

		return $out;
	}

	/**
	 * Valide et normalise une ligne Crèche pour le mode Création.
	 *
	 * @param array<string, string> $mapped
	 * @return array{valid: bool, data: array<string, mixed>, errors: array<int, array{column: string, reason: string}>}
	 */
	public static function validate_for_create( array $mapped, string $default_status = 'hors_ligne' ): array {
		$errors = array();

		$code_c = Slugger::normalize_code_c( $mapped['code_c'] ?? '' );
		if ( $code_c === '' ) {
			$errors[] = array( 'column' => 'Code C', 'reason' => 'Code C obligatoire et manquant.' );
		}

		$nom = trim( $mapped['nom'] ?? '' );
		if ( $nom === '' ) {
			$errors[] = array( 'column' => 'Nom crèche', 'reason' => 'Nom de la crèche obligatoire.' );
		}

		$cp = Slugger::normalize_cp( $mapped['code_postal'] ?? '' );
		if ( ! Slugger::is_valid_cp( $cp ) ) {
			$errors[] = array( 'column' => 'CP', 'reason' => sprintf( 'Code postal invalide (%s) : 5 chiffres requis.', $mapped['code_postal'] ?? '' ) );
		}

		$dept_code = Slugger::is_valid_cp( $cp ) ? Departments_Data::departement_code_from_cp( $cp ) : null;
		if ( Slugger::is_valid_cp( $cp ) && $dept_code === null ) {
			$errors[] = array( 'column' => 'CP', 'reason' => sprintf( 'Département introuvable pour le code postal %s.', $cp ) );
		}

		$ville_nom = trim( $mapped['ville_nom'] ?? '' );
		if ( $ville_nom === '' ) {
			$errors[] = array( 'column' => 'Ville', 'reason' => 'Nom de ville obligatoire.' );
		}

		$adresse = trim( $mapped['adresse'] ?? '' );
		if ( $adresse === '' ) {
			$errors[] = array( 'column' => 'Adresse', 'reason' => 'Adresse obligatoire et manquante.' );
		}

		$type_raw = trim( $mapped['type'] ?? '' );
		$type     = self::normalize_type( $type_raw );
		if ( $type === null ) {
			$errors[] = array( 'column' => 'Type', 'reason' => sprintf( 'Type d\'établissement non reconnu (%s).', $type_raw ) );
		}

		$capacite = null;
		$cap_raw  = preg_replace( '/\s+/', '', $mapped['capacite'] ?? '' ) ?? '';
		if ( $cap_raw !== '' ) {
			if ( ! ctype_digit( $cap_raw ) ) {
				$errors[] = array( 'column' => 'Capacité', 'reason' => sprintf( 'Capacité numérique invalide (%s).', $cap_raw ) );
			} else {
				$capacite = (int) $cap_raw;
			}
		}

		[ $lat, $lng, $geo_status, $geo_error ] = self::parse_coordinates(
			$mapped['latitude'] ?? '',
			$mapped['longitude'] ?? '',
			$dept_code ?? ''
		);
		if ( $geo_error !== null ) {
			$errors[] = array( 'column' => 'Latitude/Longitude', 'reason' => $geo_error );
		}

		$etat          = trim( $mapped['etat_contractuel'] ?? '' );
		$is_partenaire = self::infer_partenaire( $etat );
		$statut        = self::normalize_status( $mapped['statut'] ?? '', $default_status );
		$description   = trim( $mapped['description'] ?? '' );
		$is_incomplete = ( $description === '' || $lat === null || $lng === null ) ? 1 : 0;

		$data = array(
			'code_c'             => $code_c,
			'slug'               => Slugger::code_c_slug( $code_c ),
			'statut'             => $statut,
			'etat_contractuel'   => $etat,
			'is_partenaire'      => $is_partenaire,
			'nom'                => $nom,
			'gestionnaire'       => trim( $mapped['gestionnaire'] ?? '' ),
			'franchise'          => trim( $mapped['franchise'] ?? '' ),
			'adresse'            => $adresse,
			'code_postal'        => $cp,
			'ville_nom'          => $ville_nom,
			'departement_code'   => $dept_code ?? '',
			'type_etablissement' => $type ?? 'creche_collective',
			'type_libelle'       => $type_raw !== '' ? $type_raw : 'Crèche collective',
			'statut_juridique'   => self::normalize_legal_status( $mapped['statut_juridique'] ?? '' ),
			'capacite'           => $capacite,
			'horaires'           => trim( $mapped['horaires'] ?? '' ),
			'date_ouverture'     => Spreadsheet_Reader::format_excel_date( $mapped['date_ouverture'] ?? '' ),
			'surface'            => trim( $mapped['surface'] ?? '' ),
			'description'        => $description,
			'avantages'          => trim( $mapped['avantages'] ?? '' ),
			'latitude'           => $lat,
			'longitude'          => $lng,
			'geocode_status'     => $geo_status,
			'is_incomplete'      => $is_incomplete,
			'meta_description'   => trim( $mapped['meta_description'] ?? '' ),
		);

		return array(
			'valid'  => count( $errors ) === 0,
			'data'   => $data,
			'errors' => $errors,
		);
	}

	/**
	 * Parse et valide une paire Latitude/Longitude si renseignée.
	 *
	 * @return array{0: ?float, 1: ?float, 2: string, 3: ?string}
	 */
	public static function parse_coordinates( string $lat_raw, string $lng_raw, string $dept_code = '' ): array {
		$lat_str = str_replace( ',', '.', trim( $lat_raw ) );
		$lng_str = str_replace( ',', '.', trim( $lng_raw ) );

		if ( $lat_str === '' && $lng_str === '' ) {
			return array( null, null, 'pending', null );
		}
		if ( $lat_str === '' || $lng_str === '' ) {
			return array( null, null, 'failed', 'Une seule des coordonnées Latitude/Longitude est renseignée.' );
		}
		if ( ! is_numeric( $lat_str ) || ! is_numeric( $lng_str ) ) {
			return array( null, null, 'failed', sprintf( 'Coordonnées non numériques (%s, %s).', $lat_str, $lng_str ) );
		}

		$lat = round( (float) $lat_str, 7 );
		$lng = round( (float) $lng_str, 7 );

		if ( ! self::is_plausible_france_coords( $lat, $lng, $dept_code ) ) {
			return array( null, null, 'failed', sprintf( 'Coordonnées hors zone France (%s, %s).', $lat_str, $lng_str ) );
		}

		return array( $lat, $lng, 'ok', null );
	}

	public static function is_plausible_france_coords( float $lat, float $lng, string $dept_code = '' ): bool {
		// DROM spécifiques.
		$drom_boxes = array(
			'971' => array( 15.8, 16.6, -61.9, -60.9 ),
			'972' => array( 14.3, 14.95, -61.3, -60.75 ),
			'973' => array( 2.0, 5.9, -54.7, -51.5 ),
			'974' => array( -21.45, -20.8, 55.15, 55.9 ),
			'976' => array( -13.05, -12.6, 44.95, 45.35 ),
		);
		if ( isset( $drom_boxes[ $dept_code ] ) ) {
			[ $min_lat, $max_lat, $min_lng, $max_lng ] = $drom_boxes[ $dept_code ];
			return $lat >= $min_lat && $lat <= $max_lat && $lng >= $min_lng && $lng <= $max_lng;
		}
		// France métropolitaine (+ marge).
		if ( $lat >= 41.0 && $lat <= 51.6 && $lng >= -5.5 && $lng <= 10.0 ) {
			return true;
		}
		// Si dept inconnu, autoriser aussi les DROM génériques.
		if ( $dept_code === '' ) {
			foreach ( $drom_boxes as [ $min_lat, $max_lat, $min_lng, $max_lng ] ) {
				if ( $lat >= $min_lat && $lat <= $max_lat && $lng >= $min_lng && $lng <= $max_lng ) {
					return true;
				}
			}
		}
		return false;
	}

	public static function normalize_type( string $raw ): ?string {
		$norm = Slugger::slugify( $raw );
		if ( $norm === '' ) {
			return 'creche_collective';
		}
		if ( str_contains( $norm, 'micro' ) ) {
			return 'micro_creche';
		}
		if ( str_contains( $norm, 'creche' ) || str_contains( $norm, 'multi-accueil' ) ) {
			return 'creche_collective';
		}
		return null;
	}

	public static function infer_partenaire( string $etat ): int {
		$norm = Slugger::slugify( $etat );
		if ( $norm === '' ) {
			return 0;
		}
		if ( str_contains( $norm, 'non-partenaire' ) ) {
			return 0;
		}
		return str_contains( $norm, 'convention-signee' ) ? 1 : 0;
	}

	public static function normalize_status( string $raw, string $default = 'hors_ligne' ): string {
		$norm = Slugger::slugify( $raw );
		if ( $norm === '' ) {
			return $default;
		}
		if ( in_array( $norm, array( 'en-ligne', 'oui', '1', 'true', 'publie', 'publiee' ), true ) ) {
			return 'en_ligne';
		}
		if ( in_array( $norm, array( 'hors-ligne', 'non', '0', 'false', 'brouillon' ), true ) ) {
			return 'hors_ligne';
		}
		return $default;
	}

	public static function normalize_legal_status( string $raw ): string {
		$norm = Slugger::slugify( $raw );
		if ( str_contains( $norm, 'prive' ) ) {
			return 'Privée';
		}
		if ( str_contains( $norm, 'asso' ) ) {
			return 'Associatif';
		}
		if ( str_contains( $norm, 'public' ) ) {
			return 'Public';
		}
		return trim( $raw );
	}
}
