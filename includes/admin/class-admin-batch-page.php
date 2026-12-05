<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Batch\Batch_Publisher;
use CrecheAdoree\Directory\Data\Departments_Data;

defined( 'ABSPATH' ) || exit;

/**
 * Interface d'administration de la publication progressive par lots.
 */
final class Admin_Batch_Page {

	public function init_actions(): void {
		add_action( 'admin_post_cad_run_batch', array( $this, 'handle_submit' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$depts     = Departments_Data::get_all();
		$scheduled = Batch_Publisher::instance()->get_scheduled_batches();
		?>
		<div class="wrap cad-admin">
			<h1><?php esc_html_e( 'Publication progressive par lots', 'creche-adoree-directory' ); ?></h1>
			<p class="description">Sélectionnez un lot de crèches par critères et publiez-les immédiatement ou à une date planifiée.</p>

			<?php if ( ! empty( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) wp_unslash( $_GET['msg'] ) ); ?></p></div>
			<?php endif; ?>

			<div class="cad-panel cad-panel--narrow">
				<div class="card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="cad_run_batch" />
					<?php wp_nonce_field( 'cad_run_batch' ); ?>

					<table class="form-table">
						<tr>
							<th>Statut actuel ciblé</th>
							<td>
								<select name="current_status">
									<option value="hors_ligne">Hors ligne uniquement</option>
									<option value="en_ligne">En ligne uniquement</option>
									<option value="">Tous statuts</option>
								</select>
							</td>
						</tr>
						<tr>
							<th>Département</th>
							<td>
								<select name="departement_code">
									<option value="">Tous les départements</option>
									<?php foreach ( $depts as $d ) : ?>
										<option value="<?php echo esc_attr( $d['code'] ); ?>">
											<?php echo esc_html( $d['code'] . ' — ' . $d['nom'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th>Type d'établissement</th>
							<td>
								<select name="type_etablissement">
									<option value="">Tous</option>
									<option value="creche_collective">Crèche collective</option>
									<option value="micro_creche">Micro-crèche</option>
								</select>
							</td>
						</tr>
						<tr>
							<th>État contractuel (filtre texte)</th>
							<td>
								<input type="text" name="etat_contractuel" placeholder="ex : convention signée" class="regular-text" />
								<label class="cad-checkbox-row"><input type="checkbox" name="only_partenaire" value="1" /> Partenaires uniquement</label>
							</td>
						</tr>
						<tr>
							<th>Nombre max de fiches (lot)</th>
							<td><input type="number" name="limit" min="1" max="5000" value="200" class="small-text" /> <span class="description">Laisser vide pour tout le lot filtré.</span></td>
						</tr>
						<tr>
							<th>Action souhaitée</th>
							<td>
								<select name="target_status">
									<option value="en_ligne">Passer EN LIGNE (publier + activer villes)</option>
									<option value="hors_ligne">Passer HORS LIGNE (dépublier)</option>
								</select>
							</td>
						</tr>
						<tr>
							<th>Exécution</th>
							<td>
								<label><input type="radio" name="schedule_mode" value="now" checked /> Immédiate</label><br>
								<label><input type="radio" name="schedule_mode" value="scheduled" /> Planifiée le : </label>
								<input type="datetime-local" name="schedule_datetime" />
							</td>
						</tr>
					</table>

					<?php submit_button( 'Lancer / Planifier le lot' ); ?>
				</form>
				</div>
			</div>

			<?php if ( ! empty( $scheduled ) ) : ?>
				<div class="cad-panel cad-panel--narrow">
					<h2 class="cad-section-title">Lots planifiés à venir</h2>
					<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th style="width:90px;">Action ID</th>
							<th style="width:160px;">Date prévue</th>
							<th>Critères</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $scheduled as $item ) : ?>
							<tr>
								<td>#<?php echo esc_html( (string) $item['id'] ); ?></td>
								<td><?php echo esc_html( $item['scheduled'] ); ?></td>
								<td><code><?php echo esc_html( wp_json_encode( $item['payload'] ) ?: '' ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_submit(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		check_admin_referer( 'cad_run_batch' );

		$filters = array(
			'current_status'     => sanitize_key( (string) wp_unslash( $_POST['current_status'] ?? 'hors_ligne' ) ),
			'departement_code'   => sanitize_text_field( (string) wp_unslash( $_POST['departement_code'] ?? '' ) ),
			'type_etablissement' => sanitize_key( (string) wp_unslash( $_POST['type_etablissement'] ?? '' ) ),
			'etat_contractuel'   => sanitize_text_field( (string) wp_unslash( $_POST['etat_contractuel'] ?? '' ) ),
			'only_partenaire'    => ! empty( $_POST['only_partenaire'] ) ? 1 : 0,
			'limit'              => ! empty( $_POST['limit'] ) ? max( 1, (int) $_POST['limit'] ) : 0,
		);

		$target_status = sanitize_key( (string) wp_unslash( $_POST['target_status'] ?? 'en_ligne' ) );
		$mode          = sanitize_key( (string) wp_unslash( $_POST['schedule_mode'] ?? 'now' ) );
		$publisher     = Batch_Publisher::instance();

		if ( $mode === 'scheduled' ) {
			$dt_raw = sanitize_text_field( (string) wp_unslash( $_POST['schedule_datetime'] ?? '' ) );
			$dt     = $dt_raw !== '' ? date_create( $dt_raw, wp_timezone() ) : false;
			if ( ! $dt || $dt->getTimestamp() <= time() ) {
				wp_safe_redirect( admin_url( 'admin.php?page=cad-batch&msg=' . rawurlencode( 'Date planifiée invalide ou passée.' ) ) );
				exit;
			}
			$count = $publisher->count_matching( $filters );
			$publisher->schedule_batch( $filters, $dt->getTimestamp(), $target_status );
			$msg = sprintf( 'Lot planifié pour le %s (%d fiches concernées estimées).', wp_date( 'd/m/Y H:i', $dt->getTimestamp() ), $count );
		} else {
			$res = $publisher->publish_now( $filters, $target_status );
			$msg = sprintf( 'Lot exécuté : %d fiche(s) passée(s) en statut %s.', $res['affected'], $res['target_status'] );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=cad-batch&msg=' . rawurlencode( $msg ) ) );
		exit;
	}
}
