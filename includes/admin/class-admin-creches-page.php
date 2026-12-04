<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Data\Departments_Data;
use CrecheAdoree\Directory\Data\Slugger;
use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Redirect_Repository;
use CrecheAdoree\Directory\Db\Ville_Repository;
use CrecheAdoree\Directory\Geo\Geocoder;
use CrecheAdoree\Directory\Import\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Liste filtrable, édition unitaire et suppression (301/410) des crèches en back-office.
 */
final class Admin_Creches_Page {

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

		$items       = $this->creches->list_admin( $filters );
		$total_items = $this->creches->count_admin( $filters );
		$total_pages = max( 1, (int) ceil( $total_items / $limit ) );
		$depts       = Departments_Data::get_all();
		?>
		<div class="wrap cad-admin-wrap">
			<style>
				.cad-admin-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:10px;margin:14px 0;}
				.cad-admin-kpis .card{min-width:0;max-width:none;margin:0;padding:12px 14px;text-decoration:none;color:inherit;display:block;box-sizing:border-box;}
				.cad-admin-wrap .subsubsub{display:flex;flex-wrap:wrap;gap:4px 10px;float:none;margin:8px 0 12px;}
				.cad-admin-actions{display:flex;gap:6px;flex-wrap:nowrap;align-items:center;white-space:nowrap;}
			</style>
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Annuaire Crèches — Établissements', 'creche-adoree-directory' ); ?></h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Importer / Exporter', 'creche-adoree-directory' ); ?></a>
			<a href="<?php echo esc_url( home_url( '/creche/' ) ); ?>" target="_blank" rel="noopener" class="page-title-action"><?php esc_html_e( 'Voir l\'annuaire public ↗', 'creche-adoree-directory' ); ?></a>
			<hr class="wp-header-end" />

			<?php if ( ! empty( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) wp_unslash( $_GET['msg'] ) ); ?></p></div>
			<?php endif; ?>

			<?php
			$is_all_tab        = $filters['statut'] === '' && $filters['is_incomplete'] === '';
			$is_online_tab     = $filters['statut'] === 'en_ligne';
			$is_offline_tab    = $filters['statut'] === 'hors_ligne';
			$is_incomplete_tab = $filters['is_incomplete'] === '1';
			$kpi_style         = static fn( bool $active ): string => $active ? 'border-color:#2271b1;box-shadow:0 0 0 1px #2271b1;' : '';
			?>
			<div class="cad-admin-kpis">
				<a class="card" style="<?php echo esc_attr( $kpi_style( $is_all_tab ) ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches' ) ); ?>"><strong><?php echo esc_html( (string) $stats['total'] ); ?></strong><br><span class="description">Total fiches</span></a>
				<a class="card" style="<?php echo esc_attr( $kpi_style( $is_online_tab ) ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&statut=en_ligne' ) ); ?>"><strong style="color:#0a7a3f;"><?php echo esc_html( (string) $stats['en_ligne'] ); ?></strong><br><span class="description">En ligne</span></a>
				<a class="card" style="<?php echo esc_attr( $kpi_style( $is_offline_tab ) ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&statut=hors_ligne' ) ); ?>"><strong style="color:#646970;"><?php echo esc_html( (string) $stats['hors_ligne'] ); ?></strong><br><span class="description">Hors ligne</span></a>
				<a class="card" style="<?php echo esc_attr( $kpi_style( $is_incomplete_tab ) ); ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&incomplete=1' ) ); ?>"><strong style="color:#b35900;"><?php echo esc_html( (string) $stats['incomplete'] ); ?></strong><br><span class="description">Incomplètes</span></a>
				<a class="card" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-villes&active_only=1' ) ); ?>"><strong><?php echo esc_html( (string) $stats['villes_total'] ); ?></strong> (<?php echo esc_html( (string) $stats['villes_actives'] ); ?> actives)<br><span class="description">Villes</span></a>
				<div class="card"><strong><?php echo esc_html( (string) $stats['redirects'] ); ?></strong><br><span class="description">Redirections 301/410</span></div>
			</div>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches' ) ); ?>" class="<?php echo $is_all_tab ? 'current' : ''; ?>">Toutes <span class="count">(<?php echo esc_html( (string) $stats['total'] ); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&statut=en_ligne' ) ); ?>" class="<?php echo $is_online_tab ? 'current' : ''; ?>">En ligne <span class="count">(<?php echo esc_html( (string) $stats['en_ligne'] ); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&statut=hors_ligne' ) ); ?>" class="<?php echo $is_offline_tab ? 'current' : ''; ?>">Hors ligne <span class="count">(<?php echo esc_html( (string) $stats['hors_ligne'] ); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&incomplete=1' ) ); ?>" class="<?php echo $is_incomplete_tab ? 'current' : ''; ?>">Incomplètes <span class="count">(<?php echo esc_html( (string) $stats['incomplete'] ); ?>)</span></a></li>
			</ul>

			<form method="get" style="margin:12px 0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
				<input type="hidden" name="page" value="cad-creches" />
				<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" placeholder="Code C, nom, ville, CP..." />
				<select name="statut">
					<option value="">Tous statuts</option>
					<option value="en_ligne" <?php selected( $filters['statut'], 'en_ligne' ); ?>>En ligne</option>
					<option value="hors_ligne" <?php selected( $filters['statut'], 'hors_ligne' ); ?>>Hors ligne</option>
				</select>
				<select name="dept">
					<option value="">Tous départements</option>
					<?php foreach ( $depts as $d ) : ?>
						<option value="<?php echo esc_attr( $d['code'] ); ?>" <?php selected( $filters['departement_code'], $d['code'] ); ?>>
							<?php echo esc_html( $d['code'] . ' — ' . $d['nom'] ); ?>
						</option>
					<?php endforeach; ?>
				</select>
				<select name="type">
					<option value="">Tous types</option>
					<option value="creche_collective" <?php selected( $filters['type_etablissement'], 'creche_collective' ); ?>>Crèche collective</option>
					<option value="micro_creche" <?php selected( $filters['type_etablissement'], 'micro_creche' ); ?>>Micro-crèche</option>
				</select>
				<select name="incomplete">
					<option value="">Complétude : Toutes</option>
					<option value="1" <?php selected( $filters['is_incomplete'], '1' ); ?>>Incomplètes uniquement</option>
					<option value="0" <?php selected( $filters['is_incomplete'], '0' ); ?>>Complètes uniquement</option>
				</select>
				<button type="submit" class="button">Filtrer</button>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:90px;">Code C</th>
						<th>Nom</th>
						<th>Ville / CP</th>
						<th>Type</th>
						<th>État</th>
						<th style="width:105px;">Statut</th>
						<th style="width:80px;">GPS</th>
						<th style="width:245px;">Actions</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'Aucune fiche trouvée.', 'creche-adoree-directory' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $item ) : ?>
							<tr>
								<td><strong><?php echo esc_html( (string) $item->code_c ); ?></strong></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches&action=edit&id=' . (int) $item->id ) ); ?>">
										<strong><?php echo esc_html( (string) $item->nom ); ?></strong>
									</a>
									<?php if ( ! empty( $item->is_incomplete ) ) : ?>
										<span style="background:#fff3cd;color:#856404;padding:1px 6px;border-radius:3px;font-size:11px;margin-left:4px;">Incomplète</span>
									<?php endif; ?>
									<?php if ( ! empty( $item->gestionnaire ) ) : ?>
										<br><span class="description"><?php echo esc_html( (string) $item->gestionnaire ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $item->code_postal . ' ' . $item->ville_nom . ' (' . $item->departement_code . ')' ); ?></td>
								<td><?php echo esc_html( $item->type_libelle !== '' ? (string) $item->type_libelle : (string) $item->type_etablissement ); ?></td>
								<td><?php echo esc_html( (string) $item->etat_contractuel ); ?></td>
								<td>
									<?php if ( $item->statut === 'en_ligne' ) : ?>
										<span style="color:#0a7a3f;font-weight:600;">● En ligne</span>
									<?php else : ?>
										<span style="color:#646970;">○ Hors ligne</span>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( $item->latitude !== null && $item->longitude !== null ) : ?>
										<span title="<?php echo esc_attr( $item->latitude . ', ' . $item->longitude ); ?>">OK</span>
										<?php if ( ! empty( $item->coordonnees_verrouillees ) ) : ?>
											<span class="dashicons dashicons-lock" title="Coordonnées verrouillées" style="font-size:15px;"></span>
										<?php endif; ?>
									<?php else : ?>
										<span style="color:#b32d2e;">Manquant</span>
									<?php endif; ?>
								</td>
								<td>
									<?php
									$edit_url   = admin_url( 'admin.php?page=cad-creches&action=edit&id=' . (int) $item->id );
									$toggle_url = wp_nonce_url(
										admin_url( 'admin-post.php?action=cad_toggle_creche_status&id=' . (int) $item->id ),
										'cad_toggle_creche_' . (int) $item->id
									);
									$item_dept  = Departments_Data::get_by_code( (string) $item->departement_code );
									$public_url = ( $item->statut === 'en_ligne' && $item_dept && ! empty( $item->ville_slug ) )
										? home_url( '/creche/' . $item_dept['slug'] . '/' . $item->ville_slug . '/' . $item->slug . '/' )
										: '';
									?>
									<div class="cad-admin-actions">
										<a class="button button-small" href="<?php echo esc_url( $edit_url ); ?>">Modifier</a>
										<?php if ( $public_url !== '' ) : ?>
											<a class="button button-small" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener">Voir ↗</a>
										<?php endif; ?>
										<a class="button button-small" href="<?php echo esc_url( $toggle_url ); ?>">
											<?php echo $item->statut === 'en_ligne' ? esc_html__( 'Dépublier', 'creche-adoree-directory' ) : esc_html__( 'Publier', 'creche-adoree-directory' ); ?>
										</a>
									</div>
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
		$creche = $this->creches->find_by_id( $id );
		if ( ! $creche ) {
			wp_die( esc_html__( 'Fiche introuvable.', 'creche-adoree-directory' ) );
		}
		$ville      = $this->villes->find_by_id( (int) $creche->ville_id );
		$dept       = $ville ? Departments_Data::get_by_code( (string) $ville->departement_code ) : null;
		$public_url = ( $creche->statut === 'en_ligne' && $ville && $dept )
			? home_url( '/creche/' . $dept['slug'] . '/' . $ville->slug . '/' . $creche->slug . '/' )
			: '';
		?>
		<div class="wrap">
			<h1><?php echo esc_html( sprintf( 'Modifier : %s (%s)', $creche->nom, $creche->code_c ) ); ?></h1>
			<p style="display:flex;gap:14px;align-items:center;flex-wrap:wrap;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-creches' ) ); ?>">&larr; Retour à la liste</a>
				<?php if ( $public_url !== '' ) : ?>
					<a class="button button-secondary" href="<?php echo esc_url( $public_url ); ?>" target="_blank" rel="noopener">Voir la fiche publique ↗</a>
				<?php endif; ?>
			</p>

			<?php if ( ! empty( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) wp_unslash( $_GET['msg'] ) ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cad_save_creche" />
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $creche->id ); ?>" />
				<?php wp_nonce_field( 'cad_save_creche_' . $creche->id ); ?>

				<table class="form-table">
					<tr>
						<th>Statut de publication</th>
						<td>
							<select name="statut">
								<option value="hors_ligne" <?php selected( $creche->statut, 'hors_ligne' ); ?>>Hors ligne (404 / hors sitemap)</option>
								<option value="en_ligne" <?php selected( $creche->statut, 'en_ligne' ); ?>>En ligne (200 OK / indexable)</option>
							</select>
						</td>
					</tr>
					<tr><th>Nom crèche</th><td><input type="text" name="nom" value="<?php echo esc_attr( (string) $creche->nom ); ?>" class="regular-text" required /></td></tr>
					<tr><th>État contractuel</th><td><input type="text" name="etat_contractuel" value="<?php echo esc_attr( (string) $creche->etat_contractuel ); ?>" class="regular-text" /></td></tr>
					<tr><th>Gestionnaire</th><td><input type="text" name="gestionnaire" value="<?php echo esc_attr( (string) $creche->gestionnaire ); ?>" class="regular-text" /></td></tr>
					<tr><th>Adresse</th><td><input type="text" name="adresse" value="<?php echo esc_attr( (string) $creche->adresse ); ?>" class="regular-text" /></td></tr>
					<tr><th>Code postal</th><td><input type="text" name="code_postal" value="<?php echo esc_attr( (string) $creche->code_postal ); ?>" class="small-text" maxlength="5" required /></td></tr>
					<tr><th>Ville</th><td><input type="text" name="ville_nom" value="<?php echo esc_attr( (string) $creche->ville_nom ); ?>" class="regular-text" required /></td></tr>
					<tr><th>Type</th><td><input type="text" name="type_libelle" value="<?php echo esc_attr( (string) $creche->type_libelle ); ?>" class="regular-text" /></td></tr>
					<tr><th>Statut juridique</th><td><input type="text" name="statut_juridique" value="<?php echo esc_attr( (string) $creche->statut_juridique ); ?>" class="regular-text" /></td></tr>
					<tr><th>Capacité</th><td><input type="number" name="capacite" value="<?php echo esc_attr( $creche->capacite !== null ? (string) $creche->capacite : '' ); ?>" class="small-text" /></td></tr>
					<tr><th>Horaires</th><td><input type="text" name="horaires" value="<?php echo esc_attr( (string) $creche->horaires ); ?>" class="regular-text" /></td></tr>
					<tr><th>Date d'ouverture</th><td><input type="text" name="date_ouverture" value="<?php echo esc_attr( (string) $creche->date_ouverture ); ?>" class="regular-text" /></td></tr>
					<tr><th>Surface</th><td><input type="text" name="surface" value="<?php echo esc_attr( (string) $creche->surface ); ?>" class="small-text" /></td></tr>
					<tr>
						<th>Coordonnées GPS</th>
						<td>
							Lat <input type="text" name="latitude" value="<?php echo esc_attr( $creche->latitude !== null ? (string) $creche->latitude : '' ); ?>" class="small-text" style="width:130px;" />
							Lng <input type="text" name="longitude" value="<?php echo esc_attr( $creche->longitude !== null ? (string) $creche->longitude : '' ); ?>" class="small-text" style="width:130px;" />
							<br><label><input type="checkbox" name="coordonnees_verrouillees" value="1" <?php checked( ! empty( $creche->coordonnees_verrouillees ) ); ?> /> Coordonnées verrouillées (ne pas écraser par géocodage auto)</label>
						</td>
					</tr>
					<tr><th>Les + de la crèche</th><td><textarea name="avantages" rows="4" class="large-text"><?php echo esc_textarea( (string) ( $creche->avantages ?? '' ) ); ?></textarea></td></tr>
					<tr>
						<th>Description de l'EAJE</th>
						<td>
							<?php
							wp_editor(
								(string) ( $creche->description ?? '' ),
								'cad_creche_description',
								array(
									'textarea_name' => 'description',
									'textarea_rows' => 10,
									'media_buttons' => false,
								)
							);
							?>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Enregistrer les modifications' ); ?>
			</form>

			<hr />
			<h2>Suppression définitive</h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Confirmer la suppression définitive de cette crèche ?');">
				<input type="hidden" name="action" value="cad_delete_creche" />
				<input type="hidden" name="id" value="<?php echo esc_attr( (string) $creche->id ); ?>" />
				<?php wp_nonce_field( 'cad_delete_creche_' . $creche->id ); ?>
				<label>Comportement SEO de l'ancienne URL :
					<select name="seo_action">
						<option value="301_ville">Redirection 301 vers sa page Ville (cascade Département si ville vide)</option>
						<option value="410">Retourner HTTP 410 Gone</option>
					</select>
				</label>
				<?php submit_button( 'Supprimer cette fiche', 'delete', 'submit', false ); ?>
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
		$type_norm = Validator::normalize_type( $type_lib ) ?? 'creche_collective';
		$desc      = wp_kses_post( (string) wp_unslash( $_POST['description'] ?? '' ) );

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
				'latitude'                 => $lat,
				'longitude'                => $lng,
				'coordonnees_verrouillees' => $locked,
				'geocode_status'           => $geo_status,
				'is_incomplete'            => ( trim( $desc ) === '' || $lat === null || $lng === null ) ? 1 : 0,
			)
		);

		$updated = $this->creches->find_by_id( $id );
		if ( $geo_status === 'pending' && ! $locked ) {
			Geocoder::instance()->geocode_creche( $id );
			$updated = $this->creches->find_by_id( $id );
		}

		if ( $updated && $updated->statut === 'en_ligne' && $old_path !== '' && $new_ville ) {
			$new_path = $this->creches->build_public_path( $updated, $new_ville );
			if ( $new_path !== '' && $new_path !== $old_path ) {
				$this->redirects->upsert_redirect( $old_path, $new_path, 301, 'creche', $id );
			}
		}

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
		$old_path   = $ville ? $this->creches->build_public_path( $existing, $ville ) : '';
		$was_online = $existing->statut === 'en_ligne';

		$this->creches->delete( $id );

		if ( $was_online && $old_path !== '' && $ville ) {
			if ( $seo_action === '410' ) {
				$this->redirects->upsert_redirect( $old_path, null, 410, 'creche', $id );
			} else {
				$remaining = count( $this->creches->get_by_ville( (int) $ville->id, true ) );
				$dept      = Departments_Data::get_by_code( (string) $ville->departement_code );
				$target    = $remaining > 0
					? '/creche/' . $dept['slug'] . '/' . $ville->slug . '/'
					: '/creche/' . $dept['slug'] . '/';
				$this->redirects->upsert_redirect( $old_path, $target, 301, 'creche', $id );

				// Si la ville tombe à 0 crèche en ligne, redirige aussi la page ville vers le département.
				if ( $remaining === 0 && $dept ) {
					$ville_path = '/creche/' . $dept['slug'] . '/' . $ville->slug . '/';
					$this->redirects->upsert_redirect( $ville_path, '/creche/' . $dept['slug'] . '/', 301, 'ville', (int) $ville->id );
				}
			}
		}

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
			$msg = $next === 'en_ligne' ? 'Fiche publiée en ligne.' : 'Fiche repassée hors ligne.';
		} else {
			$msg = 'Fiche introuvable.';
		}

		$referer  = wp_get_referer();
		$redirect = $referer ? add_query_arg( 'msg', $msg, remove_query_arg( array( 'msg', '_wpnonce' ), $referer ) ) : admin_url( 'admin.php?page=cad-creches&msg=' . rawurlencode( $msg ) );
		wp_safe_redirect( $redirect );
		exit;
	}
}
