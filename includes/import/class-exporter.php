<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Import;

use CrecheAdoree\Directory\Db\Schema;
use CrecheAdoree\Directory\Db\Ville_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Export complet CSV UTF-8 BOM (réimportable tel quel dans le Mode Modification).
 */
final class Exporter {

	public function stream_creches_csv(): void {
		global $wpdb;
		$table = Schema::creches_table();

		$filename = sprintf( 'etablissements_%s.csv', gmdate( 'Y-m-d_H\hi' ) );
		$this->send_csv_headers( $filename );

		$out = fopen( 'php://output', 'wb' );
		if ( ! $out ) {
			exit;
		}

		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv(
			$out,
			array(
				'Etat',
				'Statut de publication',
				'Code C',
				'Nom crèche',
				'Gestionnaire',
				'Nom Franchise / Groupement',
				'Adresse',
				'CP',
				'Ville',
				'Longitude',
				'Latitude',
				'Type',
				'Privée / Asso / Public',
				'Capacité',
				'Horaires',
				'Date ouverture',
				'Surface crèche',
				'Description de l\'EAJE',
				'Les plus de la crèche',
				'Meta description',
			),
			';',
			'"',
			'\\'
		);

		// Lecture par tranches de 500 (colonnes LONGTEXT) : mémoire constante même à 15 000+ fiches.
		$last_id = 0;
		do {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 500", $last_id )
			);
			foreach ( $rows as $r ) {
				$last_id = (int) $r->id;
				$statut_label = $r->statut === 'en_ligne' ? 'en ligne' : 'hors ligne';
				$type_label   = $r->type_libelle !== '' ? $r->type_libelle : ( $r->type_etablissement === 'micro_creche' ? 'Micro-crèche' : 'Crèche Collective' );
				fputcsv(
					$out,
					array(
						(string) $r->etat_contractuel,
						$statut_label,
						(string) $r->code_c,
						(string) $r->nom,
						(string) $r->gestionnaire,
						(string) $r->franchise,
						(string) $r->adresse,
						(string) $r->code_postal,
						(string) $r->ville_nom,
						$r->longitude !== null ? (string) $r->longitude : '',
						$r->latitude !== null ? (string) $r->latitude : '',
						(string) $type_label,
						(string) $r->statut_juridique,
						$r->capacite !== null ? (string) $r->capacite : '',
						(string) $r->horaires,
						(string) $r->date_ouverture,
						(string) $r->surface,
						(string) ( $r->description ?? '' ),
						(string) ( $r->avantages ?? '' ),
						(string) ( $r->meta_description ?? '' ),
					),
					';',
					'"',
					'\\'
				);
			}
			fflush( $out );
		} while ( count( $rows ) === 500 );

		fclose( $out );
		exit;
	}

	public function stream_villes_csv(): void {
		$repo = new Ville_Repository();
		$rows = $repo->get_all_with_counts();

		$filename = sprintf( 'villes_%s.csv', gmdate( 'Y-m-d_H\hi' ) );
		$this->send_csv_headers( $filename );

		$out = fopen( 'php://output', 'wb' );
		if ( ! $out ) {
			exit;
		}

		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv(
			$out,
			array(
				'slug_ville',
				'departement_code',
				'CP',
				'Ville',
				'nb_creches_en_ligne',
				'nb_creches_total',
				'a_texte_seo',
				'Description',
			),
			';',
			'"',
			'\\'
		);

		foreach ( $rows as $v ) {
			$has_seo = ! empty( $v->texte_seo ) ? 'Oui' : 'Non';
			fputcsv(
				$out,
				array(
					(string) $v->slug,
					(string) $v->departement_code,
					(string) $v->code_postal_principal,
					(string) $v->nom,
					(string) (int) $v->nb_en_ligne,
					(string) (int) $v->nb_total,
					$has_seo,
					(string) ( $v->texte_seo ?? '' ),
				),
				';',
				'"',
				'\\'
			);
		}

		fclose( $out );
		exit;
	}

	private function send_csv_headers( string $filename ): void {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
	}
}
