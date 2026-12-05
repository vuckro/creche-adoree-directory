<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Directory_Cache;
use CrecheAdoree\Directory\Geo\Geocoder;
use CrecheAdoree\Directory\Import\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Liste filtrable, édition unitaire et suppression (301/410) des crèches en back-office.
 *
 * Les données vivent dans des tables SQL dédiées (performances à 15 000+ fiches, recherche Haversine,
 * imports massifs) : l'édition reprend donc les gabarits natifs de WordPress (#poststuff, metaboxes,
 * actions de ligne) plutôt que Gutenberg.
 */
final class Admin_Creches_Page {

	private const ETATS_SUGGERES = array( 'convention signée !', 'convention envoyée', 'en discussion', 'non partenaire' );
	private const TYPES_SUGGERES = array( 'Crèche collective', 'Micro-crèche', 'Micro-crèche Multi-accueil', 'Multi-accueil' );
	private const STATUTS_JURIDIQUES = array( 'Privée', 'Publique', 'Associative' );

	private Creche_Repository $creches;
	private Ville_Repository $villes;
	private Redirect_Repository $redirects;

	public function __construct() {
		$this->creches   = new Creche_Repository();
		$this->villes    = new Ville_Repository();
		$this->redirects = new Redirect_Repository();
	}

	public function init_actions(): void {
		add_action( 'admin_post_cad_save_creche', array( $this, 'handle_save' ) );
		add_action( 'admin_post_cad_delete_creche', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_cad_toggle_creche_status', array( $this, 'handle_toggle_status' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( (string) wp_unslash( $_GET['action'] ) ) : 'list';
		if ( $action === 'edit' && ! empty( $_GET['id'] ) ) {
			$this->render_edit( (int) $_GET['id'] );
			return;
		}

		$this->render_list();
	}

	/**
	 * URL publique d'une fiche en ligne (chaîne vide sinon).
	 */
	private function public_url( object $creche, ?object $ville = null ): string {
		if ( $creche->statut !== 'en_ligne' ) {
			return '';
		}
		if ( $ville ) {
			$path = $this->creches->build_public_path( $creche, $ville );
			return $path !== '' ? home_url( $path ) : '';
		}
		$dept = Departments_Data::get_by_code( (string) $creche->departement_code );
		if ( ! $dept || empty( $creche->ville_slug ) ) {
			return '';
		}
		return home_url( '/creche/' . $dept['slug'] . '/' . $creche->ville_slug . '/' . $creche->slug . '/' );
	}

	private function render_notice(): void {
		if ( empty( $_GET['msg'] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html( sanitize_text_field( (string) wp_unslash( $_GET['msg'] ) ) )
		);
	}

	private function render_list(): void {
		$stats  = $this->creches->get_stats();
		$paged  = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$limit  = 30;
		$offset = ( $paged - 1 ) * $limit;

		$filters = array(
			'statut'             => isset( $_GET['statut'] ) ? sanitize_key( (string) wp_unslash( $_GET['statut'] ) ) : '',
			'departement_code'   => isset( $_GET['dept'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['dept'] ) ) : '',
			'type_etablissement' => isset( $_GET['type'] ) ? sanitize_key( (string) wp_unslash( $_GET['type'] ) ) : '',
			'is_incomplete'      => isset( $_GET['incomplete'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['incomplete'] ) ) : '',
			'search'             => isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '',
			'limit'              => $limit,
			'offset'             => $offset,
		);
		if ( ! in_array( $filters['statut'], array( '', 'en_ligne', 'hors_ligne' ), true ) ) {
			$filters['statut'] = '';
		}

		$items       = $this->creches->list_admin( $filters );
		$total_items = $this->creches->count_admin( $filters );
		$total_pages = max( 1, (int) ceil( $total_items / $limit ) );
		$depts       = Departments_Data::get_all();

		// Les filtres rapides conservent la recherche, le département et le type en cours.
		$base_args = array_filter(
			array(
				'page' => 'cad-creches',
				's'    => $filters['search'],
				'dept' => $filters['departement_code'],
				'type' => $filters['type_etablissement'],
			)
		);
		$quick_url = static fn( array $extra ): string => add_query_arg( array_merge( $base_args, $extra ), admin_url( 'admin.php' ) );

		$is_all        = $filters['statut'] === '' && $filters['is_incomplete'] === '';
		$is_online     = $filters['statut'] === 'en_ligne';
		$is_offline    = $filters['statut'] === 'hors_ligne';
		$is_incomplete = $filters['is_incomplete'] === '1';
		$has_filters   = $filters['search'] !== '' || $filters['departement_code'] !== '' || $filters['type_etablissement'] !== '';
		?>
		<div class="wrap cad-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Crèches', 'creche-adoree-directory' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Importer / Exporter', 'creche-adoree-directory' ); ?></a>
			<a href="<?php echo esc_url( home_url( '/creche/' ) ); ?>" target="_blank" rel="noopener" class="page-title-action"><?php esc_html_e( 'Voir l\'annuaire public ↗', 'creche-adoree-directory' ); ?></a>
			<hr class="wp-header-end" />

			<?php $this->render_notice(); ?>

			<nav class="cad-admin-kpis" aria-label="<?php esc_attr_e( 'Filtres rapides', 'creche-adoree-directory' ); ?>">
				<a class="card<?php echo $is_all ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array() ) ); ?>"<?php echo $is_all ? ' aria-current="true"' : ''; ?>>
					<strong><?php echo esc_html( number_format_i18n( $stats['total'] ) ); ?></strong>
					<span class="description">Toutes les fiches</span>
				</a>
				<a class="card cad-kpi--online<?php echo $is_online ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array( 'statut' => 'en_ligne' ) ) ); ?>"<?php echo $is_online ? ' aria-current="true"' : ''; ?>>
					<strong><?php echo esc_html( number_format_i18n( $stats['en_ligne'] ) ); ?></strong>
					<span class="description">En ligne</span>
				</a>
				<a class="card cad-kpi--offline<?php echo $is_offline ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array( 'statut' => 'hors_ligne' ) ) ); ?>"<?php echo $is_offline ? ' aria-current="true"' : ''; ?>>
					<strong><?php echo esc_html( number_format_i18n( $stats['hors_ligne'] ) ); ?></strong>
					<span class="description">Hors ligne</span>
				</a>
				<a class="card cad-kpi--incomplete<?php echo $is_incomplete ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array( 'incomplete' => '1' ) ) ); ?>"<?php echo $is_incomplete ? ' aria-current="true"' : ''; ?>>
					<strong><?php echo esc_html( number_format_i18n( $stats['incomplete'] ) ); ?></strong>
					<span class="description">À compléter (description ou GPS)</span>
				</a>
				<a class="card" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-villes&active_only=1' ) ); ?>">
					<strong><?php echo esc_html( number_format_i18n( $stats['villes_actives'] ) ); ?></strong>
					<span class="description"><?php echo esc_html( sprintf( 'Villes actives sur %s', number_format_i18n( $stats['villes_total'] ) ) ); ?></span>
				</a>
				<div class="card">
					<strong><?php echo esc_html( number_format_i18n( $stats['redirects'] ) ); ?></strong>
					<span class="description">Redirections 301 / 410</span>
				</div>
			</nav>

			<form method="get" class="cad-admin-filters">
				<input type="hidden" name="page" value="cad-creches" />
				<?php if ( $filters['statut'] !== '' ) : ?>
					<input type="hidden" name="statut" value="<?php echo esc_attr( $filters['statut'] ); ?>" />
				<?php endif; ?>
				<?php if ( $filters['is_incomplete'] !== '' ) : ?>
					<input type="hidden" name="incomplete" value="<?php echo esc_attr( $filters['is_incomplete'] ); ?>" />
				<?php endif; ?>
				<label class="screen-reader-text" for="cad-search"><?php esc_html_e( 'Rechercher une crèche', 'creche-adoree-directory' ); ?></label>
				<input type="search" id="cad-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="Code C, nom, ville, CP, gestionnaire…" />
				<select name="dept" aria-label="Département">
					<option value="">Tous les départements</option>
					<?php foreach ( $depts as $d ) : ?>
						<option value="<?php echo esc_attr( $d['code'] ); ?>" <?php selected( $filters['departement_code'], $d['code'] ); ?>><?php echo esc_html( $d['code'] . ' — ' . $d['nom'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="type" aria-label="Type d'établissement">
					<option value="">Tous les types</option>
					<option value="creche_collective" <?php selected( $filters['type_etablissement'], 'creche_collective' ); ?>>Crèche collective</option>
					<option value="micro_creche" <?php selected( $filters['type_etablissement'], 'micro_creche' ); ?>>Micro-crèche</option>
				</select>
				<button type="submit" class="button">Filtrer</button>
				<?php if ( $has_filters ) : ?>
					<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches' ) ); ?>">Effacer les filtres</a>
				<?php endif; ?>
				<span class="cad-admin-count"><?php echo esc_html( sprintf( _n( '%s fiche', '%s fiches', $total_items, 'creche-adoree-directory' ), number_format_i18n( $total_items ) ) ); ?></span>
			</form>

			<table class="wp-list-table widefat fixed striped table-view-list">
				<thead>
					<tr>
						<th scope="col" class="manage-column column-primary">Établissement</th>
						<th scope="col" class="manage-column column-code">Code C</th>
						<th scope="col" class="manage-column">Ville / CP</th>
						<th scope="col" class="manage-column">Type</th>
						<th scope="col" class="manage-column">État contractuel</th>
						<th scope="col" class="manage-column column-statut">Statut</th>
						<th scope="col" class="manage-column column-gps">GPS</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr class="no-items"><td colspan="7"><?php esc_html_e( 'Aucune fiche ne correspond à ces filtres.', 'creche-adoree-directory' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $item ) : ?>
							<?php
							$edit_url   = admin_url( 'admin.php?page=cad-creches&action=edit&id=' . (int) $item->id );
							$toggle_url = wp_nonce_url(
								admin_url( 'admin-post.php?action=cad_toggle_creche_status&id=' . (int) $item->id ),
								'cad_toggle_creche_' . (int) $item->id
							);
							$public_url = $this->public_url( $item );
							$is_online  = $item->statut === 'en_ligne';
							$has_gps    = $item->latitude !== null && $item->longitude !== null;
							?>
							<tr>
								<td class="column-primary has-row-actions" data-colname="Établissement">
									<div class="cad-row-head">
										<div class="cad-row-title-line">
											<strong><a class="row-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) $item->nom ); ?></a></strong>
											<?php if ( ! empty( $item->is_incomplete ) ) : ?>
												<span class="cad-tag cad-tag--warning">À compléter</span>
											<?php endif; ?>
										</div>
										<?php if ( ! empty( $item->gestionnaire ) ) : ?>
											<span class="cad-row-sub"><?php echo esc_html( (string) $item->gestionnaire ); ?></span>
										<?php endif; ?>
									</div>
									<div class="row-actions">
										<span class="edit"><a href="<?php echo esc_url( $edit_url ); ?>">Modifier</a> | </span>
										<?php if ( $public_url !== '' ) : ?>
											<span class="view"><a href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener">Voir la fiche ↗</a> | </span>
										<?php endif; ?>
										<span class="<?php echo $is_online ? 'cad-action--unpublish' : 'cad-action--publish'; ?>">
											<a href="<?php echo esc_url( $toggle_url ); ?>"<?php echo $is_online ? ' data-cad-confirm="' . esc_attr__( 'Passer cette fiche hors ligne ? Son URL répondra en 404.', 'creche-adoree-directory' ) . '"' : ''; ?>>
												<?php echo $is_online ? esc_html__( 'Passer hors ligne', 'creche-adoree-directory' ) : esc_html__( 'Publier', 'creche-adoree-directory' ); ?>
											</a>
										</span>
									</div>
									<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Afficher plus de détails', 'creche-adoree-directory' ); ?></span></button>
								</td>
								<td class="column-code" data-colname="Code C"><code><?php echo esc_html( (string) $item->code_c ); ?></code></td>
								<td data-colname="Ville / CP"><?php echo esc_html( $item->code_postal . ' ' . $item->ville_nom . ' (' . $item->departement_code . ')' ); ?></td>
								<td data-colname="Type"><?php echo esc_html( $item->type_libelle !== '' ? (string) $item->type_libelle : ( $item->type_etablissement === 'micro_creche' ? 'Micro-crèche' : 'Crèche collective' ) ); ?></td>
								<td data-colname="État contractuel"><?php echo esc_html( (string) $item->etat_contractuel ); ?></td>
								<td class="column-statut" data-colname="Statut">
									<span class="cad-status <?php echo $is_online ? 'cad-status--online' : 'cad-status--offline'; ?>"><?php echo $is_online ? 'En ligne' : 'Hors ligne'; ?></span>
								</td>
								<td class="column-gps" data-colname="GPS">
									<?php if ( $has_gps ) : ?>
										<span title="<?php echo esc_attr( $item->latitude . ', ' . $item->longitude ); ?>">OK</span>
										<?php if ( ! empty( $item->coordonnees_verrouillees ) ) : ?>
											<span class="dashicons dashicons-lock" title="Coordonnées verrouillées"></span>
										<?php endif; ?>
									<?php else : ?>
										<span class="cad-tag cad-tag--warning">Manquant</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg( 'paged', '%#%' ),
									'format'    => '',
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
									'total'     => $total_pages,
									'current'   => $paged,
								)
							) ?? ''
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Champ texte avec libellé, aide optionnelle et suggestions (datalist).
	 *
	 * @param array<int, string> $suggestions
	 */
	private function text_field( string $name, string $label, string $value, array $args = array(), array $suggestions = array() ): void {
		$id    = 'cad-' . str_replace( '_', '-', $name );
		$class = ! empty( $args['full'] ) ? 'cad-admin-field cad-admin-field--full' : 'cad-admin-field';
		$type  = $args['type'] ?? 'text';
		?>
		<div class="<?php echo esc_attr( $class ); ?>">
			<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
			<input
				type="<?php echo esc_attr( $type ); ?>"
				id="<?php echo esc_attr( $id ); ?>"
				name="<?php echo esc_attr( $name ); ?>"
				value="<?php echo esc_attr( $value ); ?>"
				<?php echo ! empty( $args['required'] ) ? 'required' : ''; ?>
				<?php echo ! empty( $args['maxlength'] ) ? 'maxlength="' . (int) $args['maxlength'] . '"' : ''; ?>
				<?php echo ! empty( $args['inputmode'] ) ? 'inputmode="' . esc_attr( $args['inputmode'] ) . '"' : ''; ?>
				<?php echo $suggestions ? 'list="' . esc_attr( $id ) . '-list"' : ''; ?>
				<?php echo $type === 'number' ? 'min="0" step="1"' : ''; ?>
			/>
			<?php if ( $suggestions ) : ?>
				<datalist id="<?php echo esc_attr( $id ); ?>-list">
					<?php foreach ( $suggestions as $s ) : ?>
						<option value="<?php echo esc_attr( $s ); ?>"></option>
					<?php endforeach; ?>
				</datalist>
			<?php endif; ?>
			<?php if ( ! empty( $args['help'] ) ) : ?>
				<p class="description"><?php echo esc_html( $args['help'] ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_edit( int $id ): void {
		$creche = $this->creches->find_by_id( $id );
		if ( ! $creche ) {
			wp_die( esc_html__( 'Fiche introuvable.', 'creche-adoree-directory' ) );
		}
		$ville      = $this->villes->find_by_id( (int) $creche->ville_id );
		$public_url = $this->public_url( $creche, $ville );
		$is_online  = $creche->statut === 'en_ligne';
		$has_gps    = $creche->latitude !== null && $creche->longitude !== null;

		$checks = array(
			'Description de l\'établissement' => trim( wp_strip_all_tags( (string) ( $creche->description ?? '' ) ) ) !== '',
			'Coordonnées GPS'                => $has_gps,
			'Capacité d\'accueil'            => $creche->capacite !== null,
			'Horaires'                       => trim( (string) $creche->horaires ) !== '',
			'Les + de la crèche'             => trim( (string) ( $creche->avantages ?? '' ) ) !== '',
		);

		$auto_meta = sprintf(
			'%s %s à %s (%s)%s. Informations pratiques, horaires et inscription en ligne avec Crèche Adorée.',
			$creche->type_etablissement === 'micro_creche' ? 'Micro-crèche' : 'Crèche',
			$creche->nom,
			$creche->ville_nom,
			$creche->code_postal,
			$creche->capacite !== null ? sprintf( ', %d places', (int) $creche->capacite ) : ''
		);
		?>
		<div class="wrap cad-admin cad-edit">
			<div class="cad-edit-header">
				<div class="cad-edit-header__left">
					<h1><?php echo esc_html( (string) $creche->nom ); ?></h1>
					<span class="cad-status <?php echo $is_online ? 'cad-status--online' : 'cad-status--offline'; ?>"><?php echo $is_online ? 'En ligne' : 'Hors ligne'; ?></span>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches' ) ); ?>">&larr; Toutes les crèches</a>
			</div>
			<hr class="wp-header-end" />

			<?php $this->render_notice(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cad-creche-form">
				<input type="hidden" name="action" value="cad_save_creche" />
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $creche->id ); ?>" />
				<?php wp_nonce_field( 'cad_save_creche_' . $creche->id ); ?>

				<div id="poststuff">
					<div id="post-body" class="metabox-holder columns-2">
						<div id="post-body-content">

							<div class="postbox">
								<div class="postbox-header"><h2>Identité de l'établissement</h2></div>
								<div class="inside">
									<div class="cad-fields">
										<?php
										$this->text_field( 'nom', 'Nom de la crèche', (string) $creche->nom, array( 'full' => true, 'required' => true, 'help' => 'Affiché dans le H1, le title et le fil d\'Ariane. Modifier le nom ne change jamais l\'URL (basée sur le Code C).' ) );
										$this->text_field( 'type_libelle', 'Type', (string) $creche->type_libelle, array( 'help' => 'Contient « micro » → tarif sur devis ; sinon → simulateur CAF (PSU).' ), self::TYPES_SUGGERES );
										$this->text_field( 'statut_juridique', 'Statut juridique', (string) $creche->statut_juridique, array(), self::STATUTS_JURIDIQUES );
										$this->text_field( 'gestionnaire', 'Gestionnaire', (string) $creche->gestionnaire );
										$this->text_field( 'etat_contractuel', 'État contractuel', (string) $creche->etat_contractuel, array( 'help' => 'Détermine le badge « Partenaire » sur la fiche publique.' ), self::ETATS_SUGGERES );
										?>
									</div>
								</div>
							</div>

							<div class="postbox">
								<div class="postbox-header"><h2>Adresse &amp; géolocalisation</h2></div>
								<div class="inside">
									<div class="cad-fields cad-fields--3">
										<?php
										$this->text_field( 'adresse', 'Adresse', (string) $creche->adresse, array( 'full' => true ) );
										$this->text_field( 'code_postal', 'Code postal', (string) $creche->code_postal, array( 'required' => true, 'maxlength' => 5, 'inputmode' => 'numeric' ) );
										$this->text_field( 'ville_nom', 'Ville', (string) $creche->ville_nom, array( 'required' => true ) );
										?>
										<div class="cad-admin-field">
											<span class="cad-admin-field__label">Département</span>
											<span class="cad-readonly-value"><?php echo esc_html( (string) $creche->departement_code ); ?></span>
										</div>
										<?php
										$this->text_field( 'latitude', 'Latitude', $creche->latitude !== null ? (string) $creche->latitude : '', array( 'inputmode' => 'decimal' ) );
										$this->text_field( 'longitude', 'Longitude', $creche->longitude !== null ? (string) $creche->longitude : '', array( 'inputmode' => 'decimal' ) );
										?>
										<div class="cad-admin-field">
											<span class="cad-admin-field__label">Carte</span>
											<span class="cad-readonly-value">
												<?php if ( $has_gps ) : ?>
													<a href="<?php echo esc_url( sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=18/%1$s/%2$s', $creche->latitude, $creche->longitude ) ); ?>" target="_blank" rel="noopener">Vérifier la position ↗</a>
												<?php else : ?>
													<span class="description">Géocodage automatique à l'enregistrement.</span>
												<?php endif; ?>
											</span>
										</div>
										<div class="cad-admin-field cad-admin-field--full">
											<label class="cad-toggle-row">
												<input type="checkbox" name="coordonnees_verrouillees" value="1" <?php checked( ! empty( $creche->coordonnees_verrouillees ) ); ?> />
												Verrouiller les coordonnées (le géocodage automatique ne les écrasera plus)
											</label>
										</div>
									</div>
								</div>
							</div>

							<div class="postbox">
								<div class="postbox-header"><h2>Accueil</h2></div>
								<div class="inside">
									<div class="cad-fields">
										<?php
										$this->text_field( 'capacite', 'Capacité (berceaux)', $creche->capacite !== null ? (string) $creche->capacite : '', array( 'type' => 'number' ) );
										$this->text_field( 'horaires', 'Horaires', (string) $creche->horaires, array( 'help' => 'Ex. 8h00-19h00' ) );
										$this->text_field( 'surface', 'Surface (m²)', (string) $creche->surface );
										$this->text_field( 'date_ouverture', 'Date d\'ouverture', (string) $creche->date_ouverture, array( 'help' => 'Format JJ/MM/AAAA' ) );
										?>
									</div>
								</div>
							</div>

							<div class="postbox">
								<div class="postbox-header"><h2>Contenu de la fiche</h2></div>
								<div class="inside">
									<div class="cad-fields">
										<div class="cad-admin-field cad-admin-field--full">
											<label for="cad-avantages">Les + de la crèche</label>
											<textarea id="cad-avantages" name="avantages" rows="6"><?php echo esc_textarea( (string) ( $creche->avantages ?? '' ) ); ?></textarea>
											<p class="description">Un avantage par ligne (affichés en liste à puces).</p>
										</div>
										<div class="cad-admin-field cad-admin-field--full">
											<span class="cad-admin-field__label">Description de l'établissement</span>
											<?php
											wp_editor(
												(string) ( $creche->description ?? '' ),
												'cad_creche_description',
												array(
													'textarea_name' => 'description',
													'textarea_rows' => 12,
													'media_buttons' => false,
												)
											);
											?>
										</div>
									</div>
								</div>
							</div>

							<div class="postbox">
								<div class="postbox-header"><h2>Référencement (SEO)</h2></div>
								<div class="inside">
									<div class="cad-admin-field cad-admin-field--full">
										<label for="cad-meta-description">Meta description personnalisée</label>
										<textarea id="cad-meta-description" name="meta_description" rows="3" data-cad-counter="155" placeholder="<?php echo esc_attr( $auto_meta ); ?>"><?php echo esc_textarea( (string) ( $creche->meta_description ?? '' ) ); ?></textarea>
										<p class="description"><span id="cad-meta-description-count" class="cad-counter"></span> — Laisser vide pour utiliser le texte automatique affiché en gris.</p>
									</div>
								</div>
							</div>
						</div>

						<div id="postbox-container-1" class="postbox-container">
							<div class="postbox">
								<div class="postbox-header"><h2>Publication</h2></div>
								<div class="inside">
									<div class="cad-status-choice" role="radiogroup" aria-label="Statut de publication">
										<label class="cad-status-choice__online">
											<input type="radio" name="statut" value="en_ligne" <?php checked( $creche->statut, 'en_ligne' ); ?> />
											<span><strong>En ligne</strong><small>Page indexable (200), présente dans le sitemap.</small></span>
										</label>
										<label class="cad-status-choice__offline">
											<input type="radio" name="statut" value="hors_ligne" <?php checked( $creche->statut, 'hors_ligne' ); ?> />
											<span><strong>Hors ligne</strong><small>Aucune page publique (404), hors sitemap.</small></span>
										</label>
									</div>
									<dl class="cad-side-list">
										<div><dt>Code C</dt><dd><code><?php echo esc_html( (string) $creche->code_c ); ?></code></dd></div>
										<?php if ( ! empty( $creche->published_at ) ) : ?>
											<div><dt>Publiée le</dt><dd><?php echo esc_html( mysql2date( 'd/m/Y', (string) $creche->published_at ) ); ?></dd></div>
										<?php endif; ?>
										<div><dt>Modifiée le</dt><dd><?php echo esc_html( mysql2date( 'd/m/Y à H\hi', (string) $creche->updated_at ) ); ?></dd></div>
									</dl>
									<?php if ( $public_url !== '' ) : ?>
										<a class="cad-public-url" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( wp_parse_url( $public_url, PHP_URL_PATH ) ); ?></a>
									<?php endif; ?>
									<div class="cad-publish-actions">
										<button type="submit" class="button button-primary button-large">Enregistrer les modifications</button>
										<?php if ( $public_url !== '' ) : ?>
											<a class="button" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener">Voir la fiche publique ↗</a>
										<?php endif; ?>
									</div>
								</div>
							</div>

							<?php
							$ok_count     = count( array_filter( $checks ) );
							$total_checks = count( $checks );
							?>
							<div class="postbox cad-checklist-box">
								<div class="postbox-header">
									<h2>
										<span>État de la fiche</span>
										<span class="cad-checklist-score<?php echo $ok_count === $total_checks ? ' is-complete' : ''; ?>"><?php echo esc_html( $ok_count . ' / ' . $total_checks ); ?></span>
									</h2>
								</div>
								<div class="inside">
									<ul class="cad-checklist">
										<?php foreach ( $checks as $label => $ok ) : ?>
											<li class="<?php echo $ok ? 'is-ok' : 'is-missing'; ?>">
												<span class="dashicons <?php echo $ok ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
												<?php echo esc_html( $label ); ?>
												<span class="screen-reader-text"><?php echo $ok ? 'renseigné' : 'manquant'; ?></span>
											</li>
										<?php endforeach; ?>
									</ul>
								</div>
							</div>

							<div class="postbox cad-danger">
								<div class="postbox-header"><h2>Supprimer la fiche</h2></div>
								<div class="inside">
									<label for="cad-seo-action">Que doit devenir l'ancienne URL ?</label>
									<select id="cad-seo-action" name="seo_action" form="cad-delete-form">
										<option value="301_ville">Redirection 301 vers la page ville (ou département si la ville est vide)</option>
										<option value="410">Réponse 410 Gone</option>
									</select>
									<button type="submit" form="cad-delete-form" class="button button-link-delete" data-cad-confirm="<?php esc_attr_e( 'Supprimer définitivement cette fiche ? Cette action est irréversible.', 'creche-adoree-directory' ); ?>">Supprimer définitivement</button>
								</div>
							</div>
						</div>
					</div>
				</div>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="cad-delete-form">
				<input type="hidden" name="action" value="cad_delete_creche" />
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $creche->id ); ?>" />
				<?php wp_nonce_field( 'cad_delete_creche_' . $creche->id, '_wpnonce', false ); ?>
			</form>
		</div>
		<?php
	}

	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$id = (int) ( $_POST['id'] ?? 0 );
		check_admin_referer( 'cad_save_creche_' . $id );

		$existing = $this->creches->find_by_id( $id );
		if ( ! $existing ) {
			wp_die( esc_html__( 'Fiche introuvable.', 'creche-adoree-directory' ) );
		}

		$old_ville = $this->villes->find_by_id( (int) $existing->ville_id );
		$old_path  = $old_ville ? $this->creches->build_public_path( $existing, $old_ville ) : '';

		$cp        = Slugger::normalize_cp( sanitize_text_field( (string) wp_unslash( $_POST['code_postal'] ?? '' ) ) );
		$ville_nom = sanitize_text_field( (string) wp_unslash( $_POST['ville_nom'] ?? '' ) );
		$adresse   = sanitize_text_field( (string) wp_unslash( $_POST['adresse'] ?? '' ) );
		$etat      = sanitize_text_field( (string) wp_unslash( $_POST['etat_contractuel'] ?? '' ) );
		$type_lib  = sanitize_text_field( (string) wp_unslash( $_POST['type_libelle'] ?? '' ) );
		$type_norm = Validator::normalize_type( $type_lib ) ?? (string) $existing->type_etablissement;
		$desc      = wp_kses_post( (string) wp_unslash( $_POST['description'] ?? '' ) );
		$meta_desc = sanitize_textarea_field( (string) wp_unslash( $_POST['meta_description'] ?? '' ) );

		$new_ville = $this->villes->find_or_create_from_cp_and_name( $cp, $ville_nom );
		$ville_id  = $new_ville ? (int) $new_ville->id : (int) $existing->ville_id;
		$dept_code = $new_ville ? (string) $new_ville->departement_code : (string) $existing->departement_code;

		$locked = ! empty( $_POST['coordonnees_verrouillees'] ) ? 1 : 0;
		[ $lat, $lng, $geo_status ] = Validator::parse_coordinates(
			sanitize_text_field( (string) wp_unslash( $_POST['latitude'] ?? '' ) ),
			sanitize_text_field( (string) wp_unslash( $_POST['longitude'] ?? '' ) ),
			$dept_code
		);

		$addr_changed = ( $adresse !== (string) $existing->adresse || $cp !== (string) $existing->code_postal || $ville_nom !== (string) $existing->ville_nom );
		if ( $addr_changed && ! $locked && $lat === ( $existing->latitude !== null ? (float) $existing->latitude : null ) ) {
			$geo_status = 'pending';
		}

		$cap_raw = trim( sanitize_text_field( (string) wp_unslash( $_POST['capacite'] ?? '' ) ) );
		$cap     = ctype_digit( $cap_raw ) ? (int) $cap_raw : null;

		$statut = Validator::normalize_status( sanitize_key( (string) wp_unslash( $_POST['statut'] ?? 'hors_ligne' ) ) );

		$this->creches->update(
			$id,
			array(
				'statut'                   => $statut,
				'nom'                      => sanitize_text_field( (string) wp_unslash( $_POST['nom'] ?? '' ) ),
				'etat_contractuel'         => $etat,
				'is_partenaire'            => Validator::infer_partenaire( $etat ),
				'gestionnaire'             => sanitize_text_field( (string) wp_unslash( $_POST['gestionnaire'] ?? '' ) ),
				'adresse'                  => $adresse,
				'code_postal'              => $cp,
				'ville_nom'                => $ville_nom,
				'ville_id'                 => $ville_id,
				'departement_code'         => $dept_code,
				'type_etablissement'       => $type_norm,
				'type_libelle'             => $type_lib,
				'statut_juridique'         => Validator::normalize_legal_status( sanitize_text_field( (string) wp_unslash( $_POST['statut_juridique'] ?? '' ) ) ),
				'capacite'                 => $cap,
				'horaires'                 => sanitize_text_field( (string) wp_unslash( $_POST['horaires'] ?? '' ) ),
				'date_ouverture'           => sanitize_text_field( (string) wp_unslash( $_POST['date_ouverture'] ?? '' ) ),
				'surface'                  => sanitize_text_field( (string) wp_unslash( $_POST['surface'] ?? '' ) ),
				'avantages'                => sanitize_textarea_field( (string) wp_unslash( $_POST['avantages'] ?? '' ) ),
				'description'              => $desc,
				'meta_description'         => $meta_desc,
				'latitude'                 => $lat,
				'longitude'                => $lng,
				'coordonnees_verrouillees' => $locked,
				'geocode_status'           => $geo_status,
				'is_incomplete'            => ( trim( wp_strip_all_tags( $desc ) ) === '' || $lat === null || $lng === null ) ? 1 : 0,
			)
		);

		$updated = $this->creches->find_by_id( $id );
		if ( $geo_status === 'pending' && ! $locked ) {
			Geocoder::instance()->geocode_creche( $id );
			$updated = $this->creches->find_by_id( $id );
		}

		if ( $updated && $updated->statut === 'en_ligne' && $new_ville ) {
			$new_path = $this->creches->build_public_path( $updated, $new_ville );
			if ( $old_path !== '' && $new_path !== '' && $new_path !== $old_path ) {
				$this->redirects->upsert_redirect( $old_path, $new_path, 301, 'creche', $id );
			}
			$this->redirects->clear_for_live_path( $new_path );
		}

		Directory_Cache::invalidate();

		wp_safe_redirect( admin_url( 'admin.php?page=cad-creches&action=edit&id=' . $id . '&msg=' . rawurlencode( 'Fiche enregistrée.' ) ) );
		exit;
	}

	public function handle_delete(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$id = (int) ( $_POST['id'] ?? 0 );
		check_admin_referer( 'cad_delete_creche_' . $id );

		$existing = $this->creches->find_by_id( $id );
		if ( ! $existing ) {
			wp_safe_redirect( admin_url( 'admin.php?page=cad-creches' ) );
			exit;
		}

		$seo_action = sanitize_key( (string) wp_unslash( $_POST['seo_action'] ?? '301_ville' ) );
		$ville      = $this->villes->find_by_id( (int) $existing->ville_id );
		$dept       = $ville ? Departments_Data::get_by_code( (string) $ville->departement_code ) : null;
		$old_path   = $ville ? $this->creches->build_public_path( $existing, $ville ) : '';
		$was_online = $existing->statut === 'en_ligne';

		$this->creches->delete( $id );

		if ( $was_online && $old_path !== '' && $ville && $dept ) {
			if ( $seo_action === '410' ) {
				$this->redirects->upsert_redirect( $old_path, null, 410, 'creche', $id );
			} else {
				$remaining = count( $this->creches->get_by_ville( (int) $ville->id, true ) );
				$dept_path = '/creche/' . $dept['slug'] . '/';
				$ville_url = $dept_path . $ville->slug . '/';
				$this->redirects->upsert_redirect( $old_path, $remaining > 0 ? $ville_url : $dept_path, 301, 'creche', $id );

				// Si la ville tombe à 0 crèche en ligne, sa page redirige aussi vers le département.
				if ( $remaining === 0 ) {
					$this->redirects->upsert_redirect( $ville_url, $dept_path, 301, 'ville', (int) $ville->id );
				}
			}
		}

		Directory_Cache::invalidate();

		wp_safe_redirect( admin_url( 'admin.php?page=cad-creches&msg=' . rawurlencode( 'Fiche supprimée.' ) ) );
		exit;
	}

	public function handle_toggle_status(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$id = (int) ( $_GET['id'] ?? 0 );
		check_admin_referer( 'cad_toggle_creche_' . $id );

		$existing = $this->creches->find_by_id( $id );
		if ( $existing ) {
			$next = $existing->statut === 'en_ligne' ? 'hors_ligne' : 'en_ligne';
			$this->creches->update( $id, array( 'statut' => $next ) );

			if ( $next === 'en_ligne' ) {
				$ville = $this->villes->find_by_id( (int) $existing->ville_id );
				if ( $ville ) {
					$this->redirects->clear_for_live_path( $this->creches->build_public_path( $existing, $ville ) );
				}
			}

			Directory_Cache::invalidate();
			$msg = $next === 'en_ligne' ? 'Fiche publiée.' : 'Fiche passée hors ligne.';
		} else {
			$msg = 'Fiche introuvable.';
		}

		$referer  = wp_get_referer();
		$redirect = $referer
			? add_query_arg( 'msg', rawurlencode( $msg ), remove_query_arg( array( 'msg', '_wpnonce' ), $referer ) )
			: admin_url( 'admin.php?page=cad-creches&msg=' . rawurlencode( $msg ) );
		wp_safe_redirect( $redirect );
		exit;
	}
}
