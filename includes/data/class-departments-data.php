<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Référentiel officiel des 101 départements INSEE et des arrondissements PLM (Paris, Lyon, Marseille).
 */
final class Departments_Data {

	/**
	 * @var array<string, array{code: string, nom: string, slug: string}>
	 */
	private const DEPARTMENTS = array(
		'01'  => array( 'code' => '01', 'nom' => 'Ain', 'slug' => 'ain' ),
		'02'  => array( 'code' => '02', 'nom' => 'Aisne', 'slug' => 'aisne' ),
		'03'  => array( 'code' => '03', 'nom' => 'Allier', 'slug' => 'allier' ),
		'04'  => array( 'code' => '04', 'nom' => 'Alpes-de-Haute-Provence', 'slug' => 'alpes-de-haute-provence' ),
		'05'  => array( 'code' => '05', 'nom' => 'Hautes-Alpes', 'slug' => 'hautes-alpes' ),
		'06'  => array( 'code' => '06', 'nom' => 'Alpes-Maritimes', 'slug' => 'alpes-maritimes' ),
		'07'  => array( 'code' => '07', 'nom' => 'Ardèche', 'slug' => 'ardeche' ),
		'08'  => array( 'code' => '08', 'nom' => 'Ardennes', 'slug' => 'ardennes' ),
		'09'  => array( 'code' => '09', 'nom' => 'Ariège', 'slug' => 'ariege' ),
		'10'  => array( 'code' => '10', 'nom' => 'Aube', 'slug' => 'aube' ),
		'11'  => array( 'code' => '11', 'nom' => 'Aude', 'slug' => 'aude' ),
		'12'  => array( 'code' => '12', 'nom' => 'Aveyron', 'slug' => 'aveyron' ),
		'13'  => array( 'code' => '13', 'nom' => 'Bouches-du-Rhône', 'slug' => 'bouches-du-rhone' ),
		'14'  => array( 'code' => '14', 'nom' => 'Calvados', 'slug' => 'calvados' ),
		'15'  => array( 'code' => '15', 'nom' => 'Cantal', 'slug' => 'cantal' ),
		'16'  => array( 'code' => '16', 'nom' => 'Charente', 'slug' => 'charente' ),
		'17'  => array( 'code' => '17', 'nom' => 'Charente-Maritime', 'slug' => 'charente-maritime' ),
		'18'  => array( 'code' => '18', 'nom' => 'Cher', 'slug' => 'cher' ),
		'19'  => array( 'code' => '19', 'nom' => 'Corrèze', 'slug' => 'correze' ),
		'2A'  => array( 'code' => '2A', 'nom' => 'Corse-du-Sud', 'slug' => 'corse-du-sud' ),
		'2B'  => array( 'code' => '2B', 'nom' => 'Haute-Corse', 'slug' => 'haute-corse' ),
		'21'  => array( 'code' => '21', 'nom' => 'Côte-d\'Or', 'slug' => 'cote-d-or' ),
		'22'  => array( 'code' => '22', 'nom' => 'Côtes-d\'Armor', 'slug' => 'cotes-d-armor' ),
		'23'  => array( 'code' => '23', 'nom' => 'Creuse', 'slug' => 'creuse' ),
		'24'  => array( 'code' => '24', 'nom' => 'Dordogne', 'slug' => 'dordogne' ),
		'25'  => array( 'code' => '25', 'nom' => 'Doubs', 'slug' => 'doubs' ),
		'26'  => array( 'code' => '26', 'nom' => 'Drôme', 'slug' => 'drome' ),
		'27'  => array( 'code' => '27', 'nom' => 'Eure', 'slug' => 'eure' ),
		'28'  => array( 'code' => '28', 'nom' => 'Eure-et-Loir', 'slug' => 'eure-et-loir' ),
		'29'  => array( 'code' => '29', 'nom' => 'Finistère', 'slug' => 'finistere' ),
		'30'  => array( 'code' => '30', 'nom' => 'Gard', 'slug' => 'gard' ),
		'31'  => array( 'code' => '31', 'nom' => 'Haute-Garonne', 'slug' => 'haute-garonne' ),
		'32'  => array( 'code' => '32', 'nom' => 'Gers', 'slug' => 'gers' ),
		'33'  => array( 'code' => '33', 'nom' => 'Gironde', 'slug' => 'gironde' ),
		'34'  => array( 'code' => '34', 'nom' => 'Hérault', 'slug' => 'herault' ),
		'35'  => array( 'code' => '35', 'nom' => 'Ille-et-Vilaine', 'slug' => 'ille-et-vilaine' ),
		'36'  => array( 'code' => '36', 'nom' => 'Indre', 'slug' => 'indre' ),
		'37'  => array( 'code' => '37', 'nom' => 'Indre-et-Loire', 'slug' => 'indre-et-loire' ),
		'38'  => array( 'code' => '38', 'nom' => 'Isère', 'slug' => 'isere' ),
		'39'  => array( 'code' => '39', 'nom' => 'Jura', 'slug' => 'jura' ),
		'40'  => array( 'code' => '40', 'nom' => 'Landes', 'slug' => 'landes' ),
		'41'  => array( 'code' => '41', 'nom' => 'Loir-et-Cher', 'slug' => 'loir-et-cher' ),
		'42'  => array( 'code' => '42', 'nom' => 'Loire', 'slug' => 'loire' ),
		'43'  => array( 'code' => '43', 'nom' => 'Haute-Loire', 'slug' => 'haute-loire' ),
		'44'  => array( 'code' => '44', 'nom' => 'Loire-Atlantique', 'slug' => 'loire-atlantique' ),
		'45'  => array( 'code' => '45', 'nom' => 'Loiret', 'slug' => 'loiret' ),
		'46'  => array( 'code' => '46', 'nom' => 'Lot', 'slug' => 'lot' ),
		'47'  => array( 'code' => '47', 'nom' => 'Lot-et-Garonne', 'slug' => 'lot-et-garonne' ),
		'48'  => array( 'code' => '48', 'nom' => 'Lozère', 'slug' => 'lozere' ),
		'49'  => array( 'code' => '49', 'nom' => 'Maine-et-Loire', 'slug' => 'maine-et-loire' ),
		'50'  => array( 'code' => '50', 'nom' => 'Manche', 'slug' => 'manche' ),
		'51'  => array( 'code' => '51', 'nom' => 'Marne', 'slug' => 'marne' ),
		'52'  => array( 'code' => '52', 'nom' => 'Haute-Marne', 'slug' => 'haute-marne' ),
		'53'  => array( 'code' => '53', 'nom' => 'Mayenne', 'slug' => 'mayenne' ),
		'54'  => array( 'code' => '54', 'nom' => 'Meurthe-et-Moselle', 'slug' => 'meurthe-et-moselle' ),
		'55'  => array( 'code' => '55', 'nom' => 'Meuse', 'slug' => 'meuse' ),
		'56'  => array( 'code' => '56', 'nom' => 'Morbihan', 'slug' => 'morbihan' ),
		'57'  => array( 'code' => '57', 'nom' => 'Moselle', 'slug' => 'moselle' ),
		'58'  => array( 'code' => '58', 'nom' => 'Nièvre', 'slug' => 'nievre' ),
		'59'  => array( 'code' => '59', 'nom' => 'Nord', 'slug' => 'nord' ),
		'60'  => array( 'code' => '60', 'nom' => 'Oise', 'slug' => 'oise' ),
		'61'  => array( 'code' => '61', 'nom' => 'Orne', 'slug' => 'orne' ),
		'62'  => array( 'code' => '62', 'nom' => 'Pas-de-Calais', 'slug' => 'pas-de-calais' ),
		'63'  => array( 'code' => '63', 'nom' => 'Puy-de-Dôme', 'slug' => 'puy-de-dome' ),
		'64'  => array( 'code' => '64', 'nom' => 'Pyrénées-Atlantiques', 'slug' => 'pyrenees-atlantiques' ),
		'65'  => array( 'code' => '65', 'nom' => 'Hautes-Pyrénées', 'slug' => 'hautes-pyrenees' ),
		'66'  => array( 'code' => '66', 'nom' => 'Pyrénées-Orientales', 'slug' => 'pyrenees-orientales' ),
		'67'  => array( 'code' => '67', 'nom' => 'Bas-Rhin', 'slug' => 'bas-rhin' ),
		'68'  => array( 'code' => '68', 'nom' => 'Haut-Rhin', 'slug' => 'haut-rhin' ),
		'69'  => array( 'code' => '69', 'nom' => 'Rhône', 'slug' => 'rhone' ),
		'70'  => array( 'code' => '70', 'nom' => 'Haute-Saône', 'slug' => 'haute-saone' ),
		'71'  => array( 'code' => '71', 'nom' => 'Saône-et-Loire', 'slug' => 'saone-et-loire' ),
		'72'  => array( 'code' => '72', 'nom' => 'Sarthe', 'slug' => 'sarthe' ),
		'73'  => array( 'code' => '73', 'nom' => 'Savoie', 'slug' => 'savoie' ),
		'74'  => array( 'code' => '74', 'nom' => 'Haute-Savoie', 'slug' => 'haute-savoie' ),
		'75'  => array( 'code' => '75', 'nom' => 'Paris', 'slug' => 'paris' ),
		'76'  => array( 'code' => '76', 'nom' => 'Seine-Maritime', 'slug' => 'seine-maritime' ),
		'77'  => array( 'code' => '77', 'nom' => 'Seine-et-Marne', 'slug' => 'seine-et-marne' ),
		'78'  => array( 'code' => '78', 'nom' => 'Yvelines', 'slug' => 'yvelines' ),
		'79'  => array( 'code' => '79', 'nom' => 'Deux-Sèvres', 'slug' => 'deux-sevres' ),
		'80'  => array( 'code' => '80', 'nom' => 'Somme', 'slug' => 'somme' ),
		'81'  => array( 'code' => '81', 'nom' => 'Tarn', 'slug' => 'tarn' ),
		'82'  => array( 'code' => '82', 'nom' => 'Tarn-et-Garonne', 'slug' => 'tarn-et-garonne' ),
		'83'  => array( 'code' => '83', 'nom' => 'Var', 'slug' => 'var' ),
		'84'  => array( 'code' => '84', 'nom' => 'Vaucluse', 'slug' => 'vaucluse' ),
		'85'  => array( 'code' => '85', 'nom' => 'Vendée', 'slug' => 'vendee' ),
		'86'  => array( 'code' => '86', 'nom' => 'Vienne', 'slug' => 'vienne' ),
		'87'  => array( 'code' => '87', 'nom' => 'Haute-Vienne', 'slug' => 'haute-vienne' ),
		'88'  => array( 'code' => '88', 'nom' => 'Vosges', 'slug' => 'vosges' ),
		'89'  => array( 'code' => '89', 'nom' => 'Yonne', 'slug' => 'yonne' ),
		'90'  => array( 'code' => '90', 'nom' => 'Territoire de Belfort', 'slug' => 'territoire-de-belfort' ),
		'91'  => array( 'code' => '91', 'nom' => 'Essonne', 'slug' => 'essonne' ),
		'92'  => array( 'code' => '92', 'nom' => 'Hauts-de-Seine', 'slug' => 'hauts-de-seine' ),
		'93'  => array( 'code' => '93', 'nom' => 'Seine-Saint-Denis', 'slug' => 'seine-saint-denis' ),
		'94'  => array( 'code' => '94', 'nom' => 'Val-de-Marne', 'slug' => 'val-de-marne' ),
		'95'  => array( 'code' => '95', 'nom' => 'Val-d\'Oise', 'slug' => 'val-d-oise' ),
		'971' => array( 'code' => '971', 'nom' => 'Guadeloupe', 'slug' => 'guadeloupe' ),
		'972' => array( 'code' => '972', 'nom' => 'Martinique', 'slug' => 'martinique' ),
		'973' => array( 'code' => '973', 'nom' => 'Guyane', 'slug' => 'guyane' ),
		'974' => array( 'code' => '974', 'nom' => 'La Réunion', 'slug' => 'la-reunion' ),
		'976' => array( 'code' => '976', 'nom' => 'Mayotte', 'slug' => 'mayotte' ),
	);

	/**
	 * @return array<string, array{code: string, nom: string, slug: string}>
	 */
	public static function get_all(): array {
		return self::DEPARTMENTS;
	}

	/**
	 * @return array{code: string, nom: string, slug: string}|null
	 */
	public static function get_by_code( string $code ): ?array {
		$code = strtoupper( trim( $code ) );
		return self::DEPARTMENTS[ $code ] ?? null;
	}

	/**
	 * @return array{code: string, nom: string, slug: string}|null
	 */
	public static function get_by_slug( string $slug ): ?array {
		$slug = Slugger::slugify( $slug );
		foreach ( self::DEPARTMENTS as $dept ) {
			if ( $dept['slug'] === $slug ) {
				return $dept;
			}
		}
		return null;
	}

	/**
	 * Retourne la forme française avec préposition adaptée au département (ex. « à Paris », « en Isère », « dans les Hauts-de-Seine »).
	 */
	public static function in_label( string $code ): string {
		$dept = self::get_by_code( $code );
		if ( ! $dept ) {
			return '';
		}

		$code = $dept['code'];
		$nom  = $dept['nom'];

		if ( in_array( $code, array( '75', '974', '976' ), true ) ) {
			return 'à ' . $nom;
		}

		if ( in_array( $code, array( '04', '05', '06', '08', '13', '22', '40', '64', '65', '66', '78', '79', '88', '92' ), true ) ) {
			return 'dans les ' . $nom;
		}

		if ( in_array( $code, array( '01', '02', '03', '10', '11', '12', '27', '34', '36', '60', '61', '89' ), true ) ) {
			return 'dans l\'' . $nom;
		}

		if ( in_array( $code, array( '23', '26', '42', '50', '51', '55', '58', '72', '80', '86' ), true ) ) {
			return 'dans la ' . $nom;
		}

		if ( in_array( $code, array( '14', '15', '18', '25', '29', '30', '32', '39', '45', '46', '56', '59', '62', '63', '67', '68', '69', '81', '83', '84', '90', '94', '95' ), true ) ) {
			return 'dans le ' . $nom;
		}

		return 'en ' . $nom;
	}

	/**
	 * Accorde un libellé singulier/pluriel sans « (s) ».
	 */
	public static function pluralize( int $count, string $singular, string $plural ): string {
		return sprintf( '%d %s', $count, $count > 1 ? $plural : $singular );
	}

	/**
	 * Déduit le code département INSEE à partir d'un code postal à 5 chiffres.
	 */
	public static function departement_code_from_cp( string $cp ): ?string {
		$cp = Slugger::normalize_cp( $cp );
		if ( ! Slugger::is_valid_cp( $cp ) ) {
			return null;
		}

		// DROM : codes à 3 chiffres.
		$prefix3 = substr( $cp, 0, 3 );
		if ( isset( self::DEPARTMENTS[ $prefix3 ] ) ) {
			return $prefix3;
		}

		// Corse (codes 20000 à 20999).
		$prefix2 = substr( $cp, 0, 2 );
		if ( $prefix2 === '20' ) {
			$num = (int) $cp;
			if ( $num >= 20000 && $num <= 20199 ) {
				return '2A';
			}
			return '2B';
		}

		if ( isset( self::DEPARTMENTS[ $prefix2 ] ) ) {
			return $prefix2;
		}

		return null;
	}

	/**
	 * Résout les arrondissements Paris, Lyon et Marseille (PLM), y compris 75116 -> 75016-paris-16e.
	 *
	 * @return array{
	 *     cp_principal: string,
	 *     nom: string,
	 *     slug: string,
	 *     parent_cp: string,
	 *     parent_nom: string,
	 *     parent_slug: string,
	 *     dept_code: string,
	 *     arrond_num: int
	 * }|null
	 */
	public static function resolve_plm( string $cp ): ?array {
		$cp = Slugger::normalize_cp( $cp );
		if ( ! Slugger::is_valid_cp( $cp ) ) {
			return null;
		}

		// Cas spécial Paris 16e Nord : 75116 -> 75016.
		if ( $cp === '75116' ) {
			$cp = '75016';
		}

		$num = (int) $cp;

		if ( $num >= 75001 && $num <= 75020 ) {
			$arr = $num - 75000;
			$ord = $arr === 1 ? '1er' : $arr . 'e';
			return array(
				'cp_principal' => $cp,
				'nom'          => 'Paris ' . $ord,
				'slug'         => $cp . '-paris-' . $ord,
				'parent_cp'    => '75000',
				'parent_nom'   => 'Paris',
				'parent_slug'  => '75000-paris',
				'dept_code'    => '75',
				'arrond_num'   => $arr,
			);
		}

		if ( $num >= 69001 && $num <= 69009 ) {
			$arr = $num - 69000;
			$ord = $arr === 1 ? '1er' : $arr . 'e';
			return array(
				'cp_principal' => $cp,
				'nom'          => 'Lyon ' . $ord,
				'slug'         => $cp . '-lyon-' . $ord,
				'parent_cp'    => '69000',
				'parent_nom'   => 'Lyon',
				'parent_slug'  => '69000-lyon',
				'dept_code'    => '69',
				'arrond_num'   => $arr,
			);
		}

		if ( $num >= 13001 && $num <= 13016 ) {
			$arr = $num - 13000;
			$ord = $arr === 1 ? '1er' : $arr . 'e';
			return array(
				'cp_principal' => $cp,
				'nom'          => 'Marseille ' . $ord,
				'slug'         => $cp . '-marseille-' . $ord,
				'parent_cp'    => '13000',
				'parent_nom'   => 'Marseille',
				'parent_slug'  => '13000-marseille',
				'dept_code'    => '13',
				'arrond_num'   => $arr,
			);
		}

		return null;
	}
}
