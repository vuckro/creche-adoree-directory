<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Import;

use CrecheAdoree\Directory\Data\Slugger;
use CrecheAdoree\Directory\Db\Ville_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Importeur dédié des textes SEO « Pages Villes ».
 */
final class Ville_Importer {

	private Ville_Repository $villes;

	public function __construct() {
		$this->villes = new Ville_Repository();
	}

	/**
	 * @return array{
	 *     total_rows: int,
	 *     updated: int,
	 *     skipped_empty: int,
	 *     errors: array<int, array{row_num: int, label: string, reason: string}>
	 * }
	 */
	public function import_villes( string $file_path, string $orig_name = '' ): array {
		$parsed = Spreadsheet_Reader::read( $file_path, $orig_name );

		$updated       = 0;
		$skipped_empty = 0;
		$errors        = array();

		foreach ( $parsed['rows'] as $row ) {
			$row_num = $row['row_num'];
			$mapped  = Validator::map_ville_row( $row['data'] );

			if ( $mapped['cp'] === '' && $mapped['ville'] === '' && $mapped['slug'] === '' && $mapped['description'] === '' ) {
				++$skipped_empty;
				continue;
			}

			$ville = null;
			if ( $mapped['slug'] !== '' ) {
				$ville = $this->villes->find_by_slug( $mapped['slug'] );
			}

			if ( ! $ville && $mapped['cp'] !== '' ) {
				$cp = Slugger::normalize_cp( $mapped['cp'] );
				if ( ! Slugger::is_valid_cp( $cp ) ) {
					$errors[] = array(
						'row_num' => $row_num,
						'label'   => $mapped['cp'] . ' ' . $mapped['ville'],
						'reason'  => sprintf( 'Code postal invalide (%s).', $mapped['cp'] ),
					);
					continue;
				}
				if ( $mapped['ville'] === '' ) {
					$errors[] = array(
						'row_num' => $row_num,
						'label'   => $cp,
						'reason'  => 'Nom de ville manquant.',
					);
					continue;
				}
				$ville = $this->villes->find_or_create_from_cp_and_name( $cp, $mapped['ville'] );
			}

			if ( ! $ville ) {
				$errors[] = array(
					'row_num' => $row_num,
					'label'   => $mapped['slug'] !== '' ? $mapped['slug'] : ( $mapped['cp'] . ' ' . $mapped['ville'] ),
					'reason'  => 'Ville introuvable ou impossible à résoudre.',
				);
				continue;
			}

			// N'écrase jamais un texte existant par une cellule vide.
			if ( $mapped['description'] === '' && $mapped['meta_description'] === '' ) {
				++$skipped_empty;
				continue;
			}

			$clean_html = $mapped['description'] !== '' ? wp_kses_post( $mapped['description'] ) : (string) ( $ville->texte_seo ?? '' );
			$meta       = $mapped['meta_description'] !== '' ? sanitize_text_field( $mapped['meta_description'] ) : null;

			$this->villes->update_seo_text( (int) $ville->id, $clean_html, $meta );
			++$updated;
		}

		return array(
			'total_rows'    => count( $parsed['rows'] ),
			'updated'       => $updated,
			'skipped_empty' => $skipped_empty,
			'errors'        => $errors,
		);
	}
}
