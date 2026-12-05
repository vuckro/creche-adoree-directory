<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Directory_Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Administration des Villes & Arrondissements (compteurs, textes SEO et meta descriptions).
 */
final class Admin_Villes_Page {

	private Ville_Repository $villes;

	public function __construct() {
		$this->villes = new Ville_Repository();
	}

	public function init_actions(): void {
		add_action( 'admin_post_cad_save_ville', array( $this, 'handle_save' ) );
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
	 * URL publique d'une ville active (Paris mère = page département /creche/paris/).
	 */
	private function public_url( object $ville, int $nb_en_ligne ): string {
		$dept = Departments_Data::get_by_code( (string) $ville->departement_code );
		if ( $nb_en_ligne <= 0 || ! $dept ) {
			return '';
		}
		if ( (string) $ville->slug === '75000-paris' ) {
			return home_url( '/creche/paris/' );
		}
		return home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' );
	}

	/**
	 * Lien vers la liste des crèches de la ville (par département pour une ville mère PLM).
	 */
	private function creches_url( object $ville ): string {
		return ! empty( $ville->is_plm_parent )
			? admin_url( 'admin.php?page=cad-creches&dept=' . rawurlencode( (string) $ville->departement_code ) )
			: admin_url( 'admin.php?page=cad-creches&s=' . rawurlencode( (string) $ville->code_postal_principal ) );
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
		$paged  = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$limit  = 30;
		$offset = ( $paged - 1 ) * $limit;

		$filters = array(
			'departement_code' => isset( $_GET['dept'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['dept'] ) ) : '',
			'has_seo'          => isset( $_GET['has_seo'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['has_seo'] ) ) : '',
			'active_only'      => isset( $_GET['active_only'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['active_only'] ) ) : '',
			'search'           => isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '',
			'limit'            => $limit,
			'offset'           => $offset,
		);

		$items       = $this->villes->get_all_with_counts( $filters );
		$total_items = $this->villes->count_all( $filters );
		$total_pages = max( 1, (int) ceil( $total_items / $limit ) );
		$depts       = Departments_Data::get_all();

		$base_args = array_filter(
			array(
				'page' => 'cad-villes',
				's'    => $filters['search'],
				'dept' => $filters['departement_code'],
			)
		);
		$quick_url = static fn( array $extra ): string => add_query_arg( array_merge( $base_args, $extra ), admin_url( 'admin.php' ) );

		$is_all       = $filters['active_only'] === '' && $filters['has_seo'] === '';
		$is_active    = $filters['active_only'] === '1' && $filters['has_seo'] === '';
		$is_todo      = $filters['active_only'] === '1' && $filters['has_seo'] === '0';
		$has_filters  = $filters['search'] !== '' || $filters['departement_code'] !== '';
		?>
		<div class="wrap cad-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Villes & textes SEO', 'creche-adoree-directory' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Importer des textes SEO', 'creche-adoree-directory' ); ?></a>
			<hr class="wp-header-end" />

			<?php $this->render_notice(); ?>

			<nav class="cad-admin-kpis" aria-label="<?php esc_attr_e( 'Filtres rapides', 'creche-adoree-directory' ); ?>">
				<a class="card<?php echo $is_all ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array() ) ); ?>">
					<strong>Toutes</strong>
					<span class="description">Villes et arrondissements du référentiel</span>
				</a>
				<a class="card cad-kpi--online<?php echo $is_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array( 'active_only' => '1' ) ) ); ?>">
					<strong>En ligne</strong>
					<span class="description">Pages publiées (≥ 1 crèche en ligne)</span>
				</a>
				<a class="card cad-kpi--incomplete<?php echo $is_todo ? ' is-active' : ''; ?>" href="<?php echo esc_url( $quick_url( array( 'active_only' => '1', 'has_seo' => '0' ) ) ); ?>">
					<strong>À rédiger</strong>
					<span class="description">Pages en ligne sans texte SEO</span>
				</a>
			</nav>

			<form method="get" class="cad-admin-filters">
				<input type="hidden" name="page" value="cad-villes" />
				<?php if ( $filters['active_only'] !== '' ) : ?>
					<input type="hidden" name="active_only" value="<?php echo esc_attr( $filters['active_only'] ); ?>" />
				<?php endif; ?>
				<?php if ( $filters['has_seo'] !== '' ) : ?>
					<input type="hidden" name="has_seo" value="<?php echo esc_attr( $filters['has_seo'] ); ?>" />
				<?php endif; ?>
				<label class="screen-reader-text" for="cad-search"><?php esc_html_e( 'Rechercher une ville', 'creche-adoree-directory' ); ?></label>
				<input type="search" id="cad-search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="Nom, code postal, slug…" />
				<select name="dept" aria-label="Département">
					<option value="">Tous les départements</option>
					<?php foreach ( $depts as $d ) : ?>
						<option value="<?php echo esc_attr( $d['code'] ); ?>" <?php selected( $filters['departement_code'], $d['code'] ); ?>><?php echo esc_html( $d['code'] . ' — ' . $d['nom'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="button">Filtrer</button>
				<?php if ( $has_filters ) : ?>
					<a class="button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-villes' ) ); ?>">Effacer les filtres</a>
				<?php endif; ?>
				<span class="cad-admin-count"><?php echo esc_html( sprintf( _n( '%s ville', '%s villes', $total_items, 'creche-adoree-directory' ), number_format_i18n( $total_items ) ) ); ?></span>
			</form>

			<table class="wp-list-table widefat fixed striped table-view-list">
				<thead>
					<tr>
						<th scope="col" class="manage-column column-primary">Ville / arrondissement</th>
						<th scope="col" class="manage-column">Slug</th>
						<th scope="col" class="manage-column column-code">Dépt</th>
						<th scope="col" class="manage-column column-count">Crèches en ligne / total</th>
						<th scope="col" class="manage-column column-seo">Texte SEO</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr class="no-items"><td colspan="5"><?php esc_html_e( 'Aucune ville ne correspond à ces filtres.', 'creche-adoree-directory' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $v ) : ?>
							<?php
							$edit_url   = admin_url( 'admin.php?page=cad-villes&action=edit&id=' . (int) $v->id );
							$public_url = $this->public_url( $v, (int) $v->nb_en_ligne );
							?>
							<tr>
								<td class="column-primary has-row-actions" data-colname="Ville">
									<div class="cad-row-head">
										<div class="cad-row-title-line">
											<strong><a class="row-title" href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( (string) $v->nom ); ?></a></strong>
											<?php if ( ! empty( $v->is_plm_parent ) ) : ?>
												<span class="cad-tag cad-tag--muted">Ville à arrondissements</span>
											<?php endif; ?>
										</div>
										<span class="cad-row-sub"><?php echo esc_html( 'CP ' . $v->code_postal_principal ); ?></span>
									</div>
									<div class="row-actions">
										<span class="edit"><a href="<?php echo esc_url( $edit_url ); ?>">Modifier le texte SEO</a> | </span>
										<?php if ( $public_url !== '' ) : ?>
											<span class="view"><a href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener">Voir la page ↗</a> | </span>
										<?php endif; ?>
										<span><a href="<?php echo esc_url( $this->creches_url( $v ) ); ?>">Voir les crèches</a></span>
									</div>
									<button type="button" class="toggle-row"><span class="screen-reader-text"><?php esc_html_e( 'Afficher plus de détails', 'creche-adoree-directory' ); ?></span></button>
								</td>
								<td data-colname="Slug"><code><?php echo esc_html( (string) $v->slug ); ?></code></td>
								<td class="column-code" data-colname="Dépt"><?php echo esc_html( (string) $v->departement_code ); ?></td>
								<td class="column-count" data-colname="Crèches"><strong><?php echo esc_html( (string) (int) $v->nb_en_ligne ); ?></strong> / <?php echo esc_html( (string) (int) $v->nb_total ); ?></td>
								<td class="column-seo" data-colname="Texte SEO">
									<?php if ( ! empty( $v->texte_seo ) ) : ?>
										<span class="cad-status cad-status--online">Rédigé</span>
									<?php elseif ( ! empty( $v->is_plm_parent ) ) : ?>
										<span class="description">Non requis</span>
									<?php else : ?>
										<span class="cad-status cad-status--warning">À rédiger</span>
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

	private function render_edit( int $id ): void {
		$ville = $this->villes->find_by_id( $id );
		if ( ! $ville ) {
			wp_die( esc_html__( 'Ville introuvable.', 'creche-adoree-directory' ) );
		}

		$counts     = $this->villes->count_creches( $ville );
		$dept       = Departments_Data::get_by_code( (string) $ville->departement_code );
		$public_url = $this->public_url( $ville, $counts['en_ligne'] );
		$cps        = json_decode( (string) ( $ville->codes_postaux ?? '[]' ), true );
		$cps        = is_array( $cps ) && $cps ? $cps : array( (string) $ville->code_postal_principal );
		$auto_meta  = sprintf(
			'Découvrez %d crèches et micro-crèches à %s (%s) : carte interactive, adresses et inscription en ligne.',
			$counts['en_ligne'],
			$ville->nom,
			$ville->code_postal_principal
		);
		?>
		<div class="wrap cad-admin cad-edit">
			<div class="cad-edit-header">
				<div class="cad-edit-header__left">
					<h1><?php echo esc_html( 'Crèche ' . $ville->nom ); ?></h1>
					<span class="cad-status <?php echo $public_url !== '' ? 'cad-status--online' : 'cad-status--offline'; ?>"><?php echo $public_url !== '' ? 'Page en ligne' : 'Page inactive'; ?></span>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-villes' ) ); ?>">&larr; Toutes les villes</a>
			</div>
			<hr class="wp-header-end" />

			<?php $this->render_notice(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cad_save_ville" />
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $ville->id ); ?>" />
				<?php wp_nonce_field( 'cad_save_ville_' . $ville->id ); ?>

				<div id="poststuff">
					<div id="post-body" class="metabox-holder columns-2">
						<div id="post-body-content">
							<div class="postbox">
								<div class="postbox-header"><h2>Texte SEO de la page ville</h2></div>
								<div class="inside">
									<p class="description">Affiché sous la liste des crèches. Si le champ est vide, la zone n'apparaît pas (aucun texte générique dupliqué).</p>
									<?php
									wp_editor(
										(string) ( $ville->texte_seo ?? '' ),
										'cad_texte_seo',
										array(
											'textarea_name' => 'texte_seo',
											'textarea_rows' => 18,
											'media_buttons' => false,
										)
									);
									?>
								</div>
							</div>

							<div class="postbox">
								<div class="postbox-header"><h2>Référencement (SEO)</h2></div>
								<div class="inside">
									<div class="cad-admin-field cad-admin-field--full">
										<label for="cad-meta-description">Meta description personnalisée</label>
										<textarea id="cad-meta-description" name="meta_description" rows="3" data-cad-counter="155" placeholder="<?php echo esc_attr( $auto_meta ); ?>"><?php echo esc_textarea( (string) ( $ville->meta_description ?? '' ) ); ?></textarea>
										<p class="description"><span id="cad-meta-description-count" class="cad-counter"></span> — Laisser vide pour utiliser le texte automatique affiché en gris.</p>
									</div>
								</div>
							</div>
						</div>

						<div id="postbox-container-1" class="postbox-container">
							<div class="postbox">
								<div class="postbox-header"><h2>Informations</h2></div>
								<div class="inside">
									<dl class="cad-side-list">
										<div><dt>Département</dt><dd><?php echo esc_html( $dept ? $dept['nom'] . ' (' . $dept['code'] . ')' : (string) $ville->departement_code ); ?></dd></div>
										<div><dt><?php echo count( $cps ) > 1 ? 'Codes postaux' : 'Code postal'; ?></dt><dd><?php echo esc_html( implode( ', ', $cps ) ); ?></dd></div>
										<div><dt>Slug</dt><dd><code><?php echo esc_html( (string) $ville->slug ); ?></code></dd></div>
										<div><dt>Crèches en ligne</dt><dd><?php echo esc_html( $counts['en_ligne'] . ' / ' . $counts['total'] ); ?></dd></div>
									</dl>
									<?php if ( $public_url === '' ) : ?>
										<p class="description">La page sera publiée automatiquement dès qu'une crèche de cette ville passera en ligne.</p>
									<?php endif; ?>
									<div class="cad-publish-actions">
										<button type="submit" class="button button-primary button-large">Enregistrer</button>
										<?php if ( $public_url !== '' ) : ?>
											<a class="button" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener">Voir la page ↗</a>
										<?php endif; ?>
										<a class="button" href="<?php echo esc_url( $this->creches_url( $ville ) ); ?>">Voir les crèches de la ville</a>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</form>
		</div>
		<?php
	}

	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$id = (int) ( $_POST['id'] ?? 0 );
		check_admin_referer( 'cad_save_ville_' . $id );

		$texte_seo = wp_kses_post( (string) wp_unslash( $_POST['texte_seo'] ?? '' ) );
		$meta_desc = sanitize_textarea_field( (string) wp_unslash( $_POST['meta_description'] ?? '' ) );

		$this->villes->update_seo_text( $id, $texte_seo, $meta_desc );
		Directory_Cache::invalidate();

		wp_safe_redirect( admin_url( 'admin.php?page=cad-villes&action=edit&id=' . $id . '&msg=' . rawurlencode( 'Ville enregistrée.' ) ) );
		exit;
	}
}
