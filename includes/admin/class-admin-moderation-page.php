<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Db\Creche_Repository;
use CrecheAdoree\Directory\Db\Moderation_Repository;
use CrecheAdoree\Directory\Moderation\Moderation_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Interface d'administration de la file de modération (Diff Avant/Après et validation 1 clic).
 */
final class Admin_Moderation_Page {

	private Moderation_Repository $moderation;
	private Creche_Repository $creches;

	public function __construct() {
		$this->moderation = new Moderation_Repository();
		$this->creches    = new Creche_Repository();
	}

	public function init_actions(): void {
		add_action( 'admin_post_cad_mod_approve', array( $this, 'handle_approve' ) );
		add_action( 'admin_post_cad_mod_reject', array( $this, 'handle_reject' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$action = isset( $_GET['action'] ) ? sanitize_key( (string) wp_unslash( $_GET['action'] ) ) : 'list';
		if ( $action === 'review' && ! empty( $_GET['id'] ) ) {
			$this->render_review( (int) $_GET['id'] );
			return;
		}

		$this->render_list();
	}

	private function render_list(): void {
		$status = isset( $_GET['status'] ) ? sanitize_key( (string) wp_unslash( $_GET['status'] ) ) : 'pending';
		$type   = isset( $_GET['type'] ) ? sanitize_key( (string) wp_unslash( $_GET['type'] ) ) : '';
		$paged  = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
		$limit  = 30;
		$offset = ( $paged - 1 ) * $limit;

		$args = array(
			'status'       => $status,
			'request_type' => $type,
			'limit'        => $limit,
			'offset'       => $offset,
		);

		$items       = $this->moderation->list_admin( $args );
		$total_items = $this->moderation->count_admin( $args );
		$total_pages = max( 1, (int) ceil( $total_items / $limit ) );
		$pending_cnt = $this->moderation->count_pending();

		$type_labels = array(
			'add'    => 'Ajout',
			'edit'   => 'Modification',
			'delete' => 'Suppression',
		);
		$status_labels = array(
			'pending'  => 'En attente',
			'approved' => 'Acceptée',
			'rejected' => 'Refusée',
		);
		$status_classes = array(
			'pending'  => 'cad-status--warning',
			'approved' => 'cad-status--online',
			'rejected' => 'cad-status--danger',
		);
		?>
		<div class="wrap cad-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Modération des demandes visiteurs', 'creche-adoree-directory' ); ?></h1>
			<?php if ( $pending_cnt > 0 ) : ?>
				<span class="cad-status cad-status--warning"><?php echo esc_html( (string) $pending_cnt ); ?> en attente</span>
			<?php endif; ?>
			<hr class="wp-header-end" />

			<?php if ( ! empty( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) wp_unslash( $_GET['msg'] ) ); ?></p></div>
			<?php endif; ?>

			<form method="get" class="cad-admin-filters">
				<input type="hidden" name="page" value="cad-moderation" />
				<select name="status">
					<option value="pending" <?php selected( $status, 'pending' ); ?>>En attente uniquement</option>
					<option value="approved" <?php selected( $status, 'approved' ); ?>>Acceptées</option>
					<option value="rejected" <?php selected( $status, 'rejected' ); ?>>Refusées</option>
					<option value="all" <?php selected( $status, 'all' ); ?>>Toutes</option>
				</select>
				<select name="type">
					<option value="">Tous les types</option>
					<option value="add" <?php selected( $type, 'add' ); ?>>Ajout</option>
					<option value="edit" <?php selected( $type, 'edit' ); ?>>Modification</option>
					<option value="delete" <?php selected( $type, 'delete' ); ?>>Suppression</option>
				</select>
				<button type="submit" class="button">Filtrer</button>
			</form>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th style="width:65px;">ID</th>
						<th style="width:120px;">Type</th>
						<th>Établissement</th>
						<th>Déclarant</th>
						<th style="width:140px;">Date</th>
						<th style="width:110px;">Statut</th>
						<th style="width:180px;">Décision</th>
						<th style="width:110px;">Action</th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'Aucune demande pour ce filtre.', 'creche-adoree-directory' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $items as $item ) : ?>
							<?php
							$payload = json_decode( (string) $item->payload_json, true ) ?: array();
							$nom     = (string) ( $item->current_nom ?: ( $payload['nom'] ?? '' ) );
							$ville   = (string) ( $item->current_ville ?: ( $payload['ville_nom'] ?? '' ) );
							$reviewer = ! empty( $item->reviewed_by ) ? get_userdata( (int) $item->reviewed_by ) : null;
							?>
							<tr>
								<td>#<?php echo esc_html( (string) $item->id ); ?></td>
								<td><strong><?php echo esc_html( $type_labels[ $item->request_type ] ?? $item->request_type ); ?></strong></td>
								<td>
									<strong><?php echo esc_html( $nom ); ?></strong>
									<?php if ( ! empty( $item->current_code_c ) ) : ?>
										<code><?php echo esc_html( (string) $item->current_code_c ); ?></code>
									<?php endif; ?>
									<?php if ( $ville !== '' ) : ?>
										<br><span class="description"><?php echo esc_html( $ville ); ?></span>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( (string) $item->reporter_name ); ?>
									<?php if ( ! empty( $item->reporter_email ) ) : ?>
										<br><span class="description"><?php echo esc_html( (string) $item->reporter_email ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( (string) $item->created_at ) ?: time() ) ); ?></td>
								<td>
									<span class="cad-status <?php echo esc_attr( $status_classes[ $item->status ] ?? 'cad-status--offline' ); ?>">
										<?php echo esc_html( $status_labels[ $item->status ] ?? $item->status ); ?>
									</span>
								</td>
								<td>
									<?php if ( $reviewer ) : ?>
										<?php echo esc_html( $reviewer->display_name ); ?><br>
										<span class="description"><?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( (string) $item->reviewed_at ) ?: time() ) ); ?></span>
									<?php else : ?>
										—
									<?php endif; ?>
								</td>
								<td>
									<a class="button button-small button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-moderation&action=review&id=' . (int) $item->id ) ); ?>">Examiner</a>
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

	private function render_review( int $id ): void {
		$req = $this->moderation->find_by_id( $id );
		if ( ! $req ) {
			wp_die( esc_html__( 'Demande introuvable.', 'creche-adoree-directory' ) );
		}

		$payload  = json_decode( (string) $req->payload_json, true ) ?: array();
		$existing = ! empty( $req->creche_id ) ? $this->creches->find_by_id( (int) $req->creche_id ) : null;
		$fields   = array(
			'nom'              => 'Nom crèche',
			'gestionnaire'     => 'Gestionnaire',
			'adresse'          => 'Adresse',
			'code_postal'      => 'Code postal',
			'ville_nom'        => 'Ville',
			'type_libelle'     => 'Type',
			'statut_juridique' => 'Statut juridique',
			'capacite'         => 'Capacité',
			'horaires'         => 'Horaires',
			'surface'          => 'Surface',
			'date_ouverture'   => 'Date d\'ouverture',
			'avantages'        => 'Les + de la crèche',
			'description'      => 'Description',
		);
		$type_labels = array(
			'add'    => 'Ajout',
			'edit'   => 'Modification',
			'delete' => 'Suppression',
		);
		$status_labels = array(
			'pending'  => 'En attente',
			'approved' => 'Acceptée',
			'rejected' => 'Refusée',
		);
		$status_classes = array(
			'pending'  => 'cad-status--warning',
			'approved' => 'cad-status--online',
			'rejected' => 'cad-status--danger',
		);
		?>
		<div class="wrap cad-admin">
			<div class="cad-edit-header">
				<div class="cad-edit-header__left">
					<h1><?php echo esc_html( sprintf( 'Demande #%d — %s', $req->id, $type_labels[ $req->request_type ] ?? $req->request_type ) ); ?></h1>
					<span class="cad-status <?php echo esc_attr( $status_classes[ $req->status ] ?? 'cad-status--offline' ); ?>"><?php echo esc_html( $status_labels[ $req->status ] ?? (string) $req->status ); ?></span>
				</div>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=cad-moderation' ) ); ?>">&larr; Retour à la file de modération</a>
			</div>
			<hr class="wp-header-end" />

			<div class="card cad-mod-meta-card">
				<p>
					<strong>Déclarant :</strong> <?php echo esc_html( $req->reporter_name ?: '[Anonymisé RGPD]' ); ?>
					<?php if ( ! empty( $req->reporter_email ) ) : ?>
						— <a href="mailto:<?php echo esc_attr( (string) $req->reporter_email ); ?>"><?php echo esc_html( (string) $req->reporter_email ); ?></a>
					<?php endif; ?>
					<?php if ( ! empty( $req->reporter_phone ) ) : ?>
						— <?php echo esc_html( (string) $req->reporter_phone ); ?>
					<?php endif; ?>
					<br>
					<strong>Date :</strong> <?php echo esc_html( wp_date( 'd/m/Y H:i', strtotime( (string) $req->created_at ) ?: time() ) ); ?>
				</p>
				<?php if ( ! empty( $req->reason ) ) : ?>
					<p><strong>Motif / Commentaire :</strong><br><?php echo nl2br( esc_html( (string) $req->reason ) ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( $req->request_type === 'edit' && $existing ) : ?>
				<h2>Comparatif Avant / Après (Diff)</h2>
				<table class="wp-list-table widefat fixed striped cad-diff-table">
					<thead>
						<tr>
							<th style="width:170px;">Champ</th>
							<th>Valeur actuelle en ligne (Avant)</th>
							<th>Valeur proposée (Après)</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $fields as $k => $label ) : ?>
							<?php
							$before  = (string) ( $existing->{$k} ?? '' );
							$after   = array_key_exists( $k, $payload ) ? (string) ( $payload[ $k ] ?? '' ) : $before;
							if ( $k === 'description' ) {
								// Comparaison sur le texte brut : la description importée contient du HTML.
								$before = trim( wp_strip_all_tags( $before ) );
								$after  = trim( wp_strip_all_tags( $after ) );
							}
							// Même règle que l'approbation : un champ vidé par le visiteur n'efface rien.
							$changed = trim( $after ) !== '' && trim( $before ) !== trim( $after );
							?>
							<tr class="<?php echo $changed ? 'cad-diff-row--changed' : ''; ?>">
								<td><strong><?php echo esc_html( $label ); ?></strong> <?php echo $changed ? '<span class="cad-diff-badge">● Modifié</span>' : ''; ?></td>
								<td class="<?php echo $changed ? 'cad-diff-before' : ''; ?>"><?php echo nl2br( esc_html( $before !== '' ? $before : '—' ) ); ?></td>
								<td class="<?php echo $changed ? 'cad-diff-after' : ''; ?>"><?php echo nl2br( esc_html( $after !== '' ? $after : '—' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php elseif ( $req->request_type === 'add' ) : ?>
				<h2>Nouvel établissement proposé</h2>
				<table class="wp-list-table widefat fixed striped cad-diff-table">
					<tbody>
						<?php foreach ( $fields as $k => $label ) : ?>
							<tr>
								<th style="width:200px;"><?php echo esc_html( $label ); ?></th>
								<td><?php echo nl2br( esc_html( (string) ( $payload[ $k ] ?? '—' ) ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<div class="notice notice-warning cad-panel cad-panel--wide"><p>Demande de suppression / fermeture pour <strong><?php echo esc_html( $existing ? $existing->nom . ' (' . $existing->code_c . ')' : (string) ( $payload['nom'] ?? '' ) ); ?></strong>.</p></div>
			<?php endif; ?>

			<?php if ( $req->status === 'pending' ) : ?>
				<div class="cad-mod-decisions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card cad-mod-decision-card">
						<input type="hidden" name="action" value="cad_mod_approve" />
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $req->id ); ?>" />
						<?php wp_nonce_field( 'cad_mod_approve_' . $req->id ); ?>
						<h3 class="cad-mod-approve-title">Accepter et appliquer</h3>

						<?php if ( $req->request_type === 'add' ) : ?>
							<p>
								<label>Code C attribué : <input type="text" name="code_c" value="<?php echo esc_attr( Moderation_Service::instance()->generate_next_code_c() ); ?>" required class="small-text" /></label>
							</p>
							<p>
								<label>Statut à la création :
									<select name="statut">
										<option value="en_ligne">En ligne immédiatement</option>
										<option value="hors_ligne">Hors ligne</option>
									</select>
								</label>
							</p>
							<p><label><input type="checkbox" name="is_partenaire" value="1" /> Marquer comme partenaire</label></p>
						<?php elseif ( $req->request_type === 'delete' ) : ?>
							<p>
								<label>Redirection SEO :
									<select name="seo_action">
										<option value="301_ville">301 vers sa page Ville (cascade Département si vide)</option>
										<option value="410">HTTP 410 Gone</option>
									</select>
								</label>
							</p>
						<?php endif; ?>

						<p><label>Note interne (optionnelle) :<br><textarea name="review_note" rows="2" class="large-text"></textarea></label></p>
						<?php submit_button( 'Accepter et publier la décision', 'primary', 'submit', false ); ?>
					</form>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card cad-mod-decision-card">
						<input type="hidden" name="action" value="cad_mod_reject" />
						<input type="hidden" name="id" value="<?php echo esc_attr( (string) $req->id ); ?>" />
						<?php wp_nonce_field( 'cad_mod_reject_' . $req->id ); ?>
						<h3 class="cad-mod-reject-title">Refuser la demande</h3>
						<p><label>Motif / Note interne (optionnel) :<br><textarea name="review_note" rows="4" class="large-text"></textarea></label></p>
						<button type="submit" class="button button-link-delete">Refuser</button>
					</form>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_approve(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		$id = (int) ( $_POST['id'] ?? 0 );
		check_admin_referer( 'cad_mod_approve_' . $id );

		$options = array(
			'code_c'        => sanitize_text_field( (string) wp_unslash( $_POST['code_c'] ?? '' ) ),
			'statut'        => sanitize_key( (string) wp_unslash( $_POST['statut'] ?? 'en_ligne' ) ),
			'is_partenaire' => ! empty( $_POST['is_partenaire'] ) ? 1 : 0,
			'seo_action'    => sanitize_key( (string) wp_unslash( $_POST['seo_action'] ?? '301_ville' ) ),
			'review_note'   => sanitize_textarea_field( (string) wp_unslash( $_POST['review_note'] ?? '' ) ),
		);

		$res = Moderation_Service::instance()->approve_request( $id, get_current_user_id(), $options );
		wp_safe_redirect( admin_url( 'admin.php?page=cad-moderation&msg=' . rawurlencode( $res['message'] ) ) );
		exit;
	}

	public function handle_reject(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		$id = (int) ( $_POST['id'] ?? 0 );
		check_admin_referer( 'cad_mod_reject_' . $id );

		$note = sanitize_textarea_field( (string) wp_unslash( $_POST['review_note'] ?? '' ) );
		Moderation_Service::instance()->reject_request( $id, get_current_user_id(), $note );
		wp_safe_redirect( admin_url( 'admin.php?page=cad-moderation&msg=' . rawurlencode( 'Demande refusée.' ) ) );
		exit;
	}
}
