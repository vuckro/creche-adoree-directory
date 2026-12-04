<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory;

use CrecheAdoree\Directory\Data\V1_Redirects_Data;
use CrecheAdoree\Directory\Db\Ville_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Invalidation centralisée après toute modification visible de l'annuaire
 * (publication, dépublication, édition, suppression, import, modération).
 *
 * Les sitemaps et pages sont calculés à la volée : seuls les centroïdes des villes,
 * le cache objet et un éventuel cache de pages (LiteSpeed sur o2switch) doivent être rafraîchis.
 */
final class Directory_Cache {

	public static function invalidate(): void {
		( new Ville_Repository() )->refresh_centroids();

		// Active les 301 historiques /creche-{ville}/ (V1) dès que leur ville cible possède une crèche en ligne.
		V1_Redirects_Data::sync_active_redirects();

		wp_cache_flush();

		// Purge LiteSpeed Cache si l'extension est active en production (sans effet sinon).
		do_action( 'litespeed_purge_all' );

		/**
		 * Permet à un autre cache (CDN, extension) de se brancher sur les changements de l'annuaire.
		 */
		do_action( 'cad_directory_changed' );
	}
}
