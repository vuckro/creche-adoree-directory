<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Normalisation stricte des slugs, codes postaux, Code C et chemins d'URLs.
 */
final class Slugger {

	/**
	 * Normalise une chaîne en slug URL ASCII minuscules séparé par des tirets.
	 */
	public static function slugify( string $text ): string {
		$text = trim( $text );
		if ( $text === '' ) {
			return '';
		}

		$text = remove_accents( $text );
		$text = strtolower( $text );
		// Remplace apostrophes et caractères non alphanumériques par des tirets.
		$text = str_replace( array( "'", "\u{2019}", "\u{2018}", '`' ), '-', $text );
		$text = (string) preg_replace( '/[^a-z0-9]+/', '-', $text );
		$text = (string) preg_replace( '/-+/', '-', $text );

		return trim( $text, '-' );
	}

	/**
	 * Normalise un identifiant métier Code C (stockage canonique en majuscules).
	 */
	public static function normalize_code_c( string $code ): string {
		$code = trim( $code );
		return strtoupper( $code );
	}

	/**
	 * Retourne le slug URL du Code C (toujours minuscules).
	 */
	public static function code_c_slug( string $code ): string {
		return self::slugify( $code );
	}

	/**
	 * Normalise un code postal (gère le cas Excel supprimant le 0 initial : "1100" -> "01100").
	 */
	public static function normalize_cp( string $cp ): string {
		$cp = preg_replace( '/\s+/', '', trim( $cp ) ) ?? '';
		if ( $cp === '' ) {
			return '';
		}
		if ( ctype_digit( $cp ) && strlen( $cp ) === 4 ) {
			return '0' . $cp;
		}
		return $cp;
	}

	/**
	 * Vérifie qu'un code postal fait exactement 5 chiffres.
	 */
	public static function is_valid_cp( string $cp ): bool {
		return preg_match( '/^[0-9]{5}$/', $cp ) === 1;
	}

	/**
	 * Génère le slug de ville {cp}-{nom-normalise}.
	 */
	public static function ville_slug( string $cp, string $ville_nom ): string {
		$cp_clean   = self::normalize_cp( $cp );
		$name_clean = self::slugify( $ville_nom );
		if ( $cp_clean === '' || $name_clean === '' ) {
			return '';
		}
		return $cp_clean . '-' . $name_clean;
	}

	/**
	 * Normalise un chemin d'URL : toujours minuscules avec slash au début et à la fin.
	 */
	public static function normalize_path( string $path ): string {
		$path = trim( $path );
		$path = strtolower( $path );
		$path = '/' . trim( $path, '/' ) . '/';
		return $path === '//' ? '/' : $path;
	}
}
