<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Data;

use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Ville_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Correspondance 301 directe des 34 pages locales statiques V1 (/creche-{ville}/) vers l'annuaire V2.
 */
final class V1_Redirects_Data {

	/**
	 * @var array<string, array{target: string, type: string, key: string}>
	 */
	private const MAP = array(
		'/creche-paris/'                 => array( 'target' => '/creche/paris/', 'type' => 'dept', 'key' => '75' ),
		'/creche-paris-75010/'           => array( 'target' => '/creche/paris/75010-paris-10e/', 'type' => 'ville', 'key' => '75010-paris-10e' ),
		'/creche-paris-75011/'           => array( 'target' => '/creche/paris/75011-paris-11e/', 'type' => 'ville', 'key' => '75011-paris-11e' ),
		'/creche-paris-75012/'           => array( 'target' => '/creche/paris/75012-paris-12e/', 'type' => 'ville', 'key' => '75012-paris-12e' ),
		'/creche-paris-75013/'           => array( 'target' => '/creche/paris/75013-paris-13e/', 'type' => 'ville', 'key' => '75013-paris-13e' ),
		'/creche-paris-75014/'           => array( 'target' => '/creche/paris/75014-paris-14e/', 'type' => 'ville', 'key' => '75014-paris-14e' ),
		'/creche-paris-75015/'           => array( 'target' => '/creche/paris/75015-paris-15e/', 'type' => 'ville', 'key' => '75015-paris-15e' ),
		'/creche-paris-75016/'           => array( 'target' => '/creche/paris/75016-paris-16e/', 'type' => 'ville', 'key' => '75016-paris-16e' ),
		'/creche-paris-75017/'           => array( 'target' => '/creche/paris/75017-paris-17e/', 'type' => 'ville', 'key' => '75017-paris-17e' ),
		'/creche-paris-75018/'           => array( 'target' => '/creche/paris/75018-paris-18e/', 'type' => 'ville', 'key' => '75018-paris-18e' ),
		'/creche-lyon/'                  => array( 'target' => '/creche/rhone/69000-lyon/', 'type' => 'plm_parent', 'key' => '69000-lyon' ),
		'/creche-lyon-69002/'            => array( 'target' => '/creche/rhone/69002-lyon-2e/', 'type' => 'ville', 'key' => '69002-lyon-2e' ),
		'/creche-lyon-69003/'            => array( 'target' => '/creche/rhone/69003-lyon-3e/', 'type' => 'ville', 'key' => '69003-lyon-3e' ),
		'/creche-lyon-69004/'            => array( 'target' => '/creche/rhone/69004-lyon-4e/', 'type' => 'ville', 'key' => '69004-lyon-4e' ),
		'/creche-lyon-69008/'            => array( 'target' => '/creche/rhone/69008-lyon-8e/', 'type' => 'ville', 'key' => '69008-lyon-8e' ),
		'/creche-marseille/'             => array( 'target' => '/creche/bouches-du-rhone/13000-marseille/', 'type' => 'plm_parent', 'key' => '13000-marseille' ),
		'/creche-annecy/'                => array( 'target' => '/creche/haute-savoie/74000-annecy/', 'type' => 'ville', 'key' => '74000-annecy' ),
		'/creche-asnieres-sur-seine/'    => array( 'target' => '/creche/hauts-de-seine/92600-asnieres-sur-seine/', 'type' => 'ville', 'key' => '92600-asnieres-sur-seine' ),
		'/creche-bordeaux/'              => array( 'target' => '/creche/gironde/33000-bordeaux/', 'type' => 'ville', 'key' => '33000-bordeaux' ),
		'/creche-boulogne-billancourt/'  => array( 'target' => '/creche/hauts-de-seine/92100-boulogne-billancourt/', 'type' => 'ville', 'key' => '92100-boulogne-billancourt' ),
		'/creche-lille/'                 => array( 'target' => '/creche/nord/59000-lille/', 'type' => 'ville', 'key' => '59000-lille' ),
		'/creche-metz/'                  => array( 'target' => '/creche/moselle/57000-metz/', 'type' => 'ville', 'key' => '57000-metz' ),
		'/creche-montpellier/'           => array( 'target' => '/creche/herault/34000-montpellier/', 'type' => 'ville', 'key' => '34000-montpellier' ),
		'/creche-nantes/'                => array( 'target' => '/creche/loire-atlantique/44000-nantes/', 'type' => 'ville', 'key' => '44000-nantes' ),
		'/creche-nice/'                  => array( 'target' => '/creche/alpes-maritimes/06000-nice/', 'type' => 'ville', 'key' => '06000-nice' ),
		'/creche-rennes/'                => array( 'target' => '/creche/ille-et-vilaine/35000-rennes/', 'type' => 'ville', 'key' => '35000-rennes' ),
		'/creche-rueil-malmaison/'       => array( 'target' => '/creche/hauts-de-seine/92500-rueil-malmaison/', 'type' => 'ville', 'key' => '92500-rueil-malmaison' ),
		'/creche-saint-germain-en-laye/' => array( 'target' => '/creche/yvelines/78100-saint-germain-en-laye/', 'type' => 'ville', 'key' => '78100-saint-germain-en-laye' ),
		'/creche-sartrouville/'          => array( 'target' => '/creche/yvelines/78500-sartrouville/', 'type' => 'ville', 'key' => '78500-sartrouville' ),
		'/creche-strasbourg/'            => array( 'target' => '/creche/bas-rhin/67000-strasbourg/', 'type' => 'ville', 'key' => '67000-strasbourg' ),
		'/creche-toulouse/'              => array( 'target' => '/creche/haute-garonne/31000-toulouse/', 'type' => 'ville', 'key' => '31000-toulouse' ),
		'/creche-versailles/'            => array( 'target' => '/creche/yvelines/78000-versailles/', 'type' => 'ville', 'key' => '78000-versailles' ),
		'/creche-villeurbanne/'          => array( 'target' => '/creche/rhone/69100-villeurbanne/', 'type' => 'ville', 'key' => '69100-villeurbanne' ),
		'/creche-vincennes/'             => array( 'target' => '/creche/val-de-marne/94300-vincennes/', 'type' => 'ville', 'key' => '94300-vincennes' ),
	);

	/**
	 * Active les redirections 301 V1 -> V2 uniquement pour les cibles V2 déjà actives (≥ 1 crèche en ligne).
	 *
	 * @return array{activated: int, skipped_inactive: int}
	 */
	public static function sync_active_redirects(): array {
		$villes    = new Ville_Repository();
		$creches   = new Creche_Repository();
		$redirects = new Redirect_Repository();

		$activated        = 0;
		$skipped_inactive = 0;

		foreach ( self::MAP as $source => $meta ) {
			$is_active = false;

			if ( $meta['type'] === 'dept' ) {
				$is_active = count( $villes->get_active_villes_by_dept( $meta['key'] ) ) > 0;
			} elseif ( $meta['type'] === 'plm_parent' ) {
				$parent    = $villes->find_by_slug( $meta['key'] );
				$is_active = $parent && count( $villes->get_active_arrondissements( (int) $parent->id ) ) > 0;
			} else {
				$ville     = $villes->find_by_slug( $meta['key'] );
				$is_active = $ville && count( $creches->get_by_ville( (int) $ville->id, true ) ) > 0;
			}

			if ( $is_active ) {
				$redirects->upsert_redirect( $source, $meta['target'], 301, 'v1_migration', null );
				++$activated;
			} else {
				++$skipped_inactive;
			}
		}

		return array(
			'activated'        => $activated,
			'skipped_inactive' => $skipped_inactive,
		);
	}
}
