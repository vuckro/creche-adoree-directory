<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Db\Ville_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Administration des Villes & Arrondissements (listes, compteurs et textes SEO).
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

		$paged  = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$limit  = 30;
		$offset = ( $paged - 1 ) * $limit;

		$filters = array(
			'departement_code' => isset( $_GET['dept'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['dept'] ) ) : '',
			'has_seo'          => isset( $_GET['has_seo'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['has_seo'] ) ) : '',
			'search'           => isset( $_GET['s'] ) ? sanitize_text_field( (string) wp_unslash( $_GET['s'] ) ) : '',
			'limit'            => $limit,
			'offset'           => $offset,
		);

		$items       = $this->villes->get_all_with_counts( $filters );
		$total_items = $this->villes->count_all( $filters );
		$total_pages = max( 1, (int) ceil( $total_items / $limit ) );
		$depts       = Departments_Data::get_all();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Annuaire — Villes & Textes SEO', 'creche-adoree-directory' ); ?></h1>

			<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;">
				<input type="hidden" name="page" value="cad-villes" />
				<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="Nom, CP, slug..." />
				<select name="dept">
					<option value="">Tous départements</option>
					<?php foreach ( $depts as $d ) : ?>
						<option value="<?php echo esc_attr( $d['code'] ); ?>" <?php selected( $filters['departement_code'], $d['code'] ); ?>>
							<?php echo esc_html( $d['code'] . ' — ' . $d['nom'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<select name="has_seo">
					<option value="">Texte SEO : Tous</option>
					<option value="1" <?php selected( $filters['has_seo'], '1' ); ?>>Avec texte SEO</option>
					<option value="0" <?php selected( $filters['has_seo'], '0' ); ?>>Sans texte SEO</option>
				</select>
				<button type="submit" class="button">Filtrer</button>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th>Ville / Arrondissement</th>
						<th>Slug</th>
						<th style="width:75px;">Dépt</th>
						<th style="width:110px;">CP principal</th>
						<th style="width:130px;">Crèches (En ligne / Total)</th>
						<th style="width:110px;">Texte SEO</th>
						<th style="width:100px;">Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'Aucune ville trouvée.', 'creche-adoree-directory' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $v ) : ?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $v->nom ); ?></strong>
									<?php if ( ! empty( $v->is_plm_parent ) ) : ?>
										<span class="description">(Ville mère PLM)</span>
									<?php endif; ?>
								</td>
								<td><code><?php echo esc_html( (string) $v->slug ); ?></code></td>
								<td><?php echo esc_html( (string) $v->departement_code ); ?></td>
								<td><?php echo esc_html( (string) $v->code_postal_principal ); ?></td>
								<td><strong><?php echo esc_html( (string) (int) $v->nb_en_ligne ); ?></strong> / <?php echo esc_html( (string) (int) $v->nb_total ); ?></td>
								<td>
									<?php if ( ! empty( $v->texte_seo ) ) : ?>
										<span style="color:#0a7a3f;">Oui</span>
									<?php else : ?>
										<span style="color:#646970;">Vide</span>
									<?php endif; ?>
								</td>
								<td><a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-villes&action=edit&id=' . (int) $v->id ) ); ?>">Éditer SEO</a></td>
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
		?>
		<div class="wrap">
			<h1><?php echo esc_html( sprintf( 'Texte SEO — %s (%s)', $ville->nom, $ville->slug ) ); ?></h1>
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-villes' ) ); ?>">&larr; Retour à la liste des villes</a></p>

			<?php if ( ! empty( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) wp_unslash( $_GET['msg'] ) ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cad_save_ville" />
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $ville->id ); ?>" />
				<?php wp_nonce_field( 'cad_save_ville_' . $ville->id ); ?>

				<table class="form-table">
					<tr>
						<th>Meta description</th>
						<td><textarea name="meta_description" rows="3" class="large-text"><?php echo esc_textarea( (string) ( $ville->meta_description ?? '' ) ); ?></textarea></td>
					</tr>
					<tr>
						<th>Texte SEO Ville</th>
						<td>
							<?php
							wp_editor(
								(string) ( $ville->texte_seo ?? '' ),
								'cad_texte_seo',
								array(
									'textarea_name' => 'texte_seo',
									'textarea_rows' => 14,
									'media_buttons' => false,
								)
							);
							?>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Enregistrer' ); ?>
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

		wp_safe_redirect( admin_url( 'admin.php?page=cad-villes&action=edit&id=' . $id . '&msg=' . rawurlencode( 'Texte SEO enregistré.' ) ) );
		exit;
	}
}
