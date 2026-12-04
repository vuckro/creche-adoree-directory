<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Geo\Geocoder;
use CrecheAdoree\Directory\Import\Creche_Importer;
use CrecheAdoree\Directory\Import\Exporter;
use CrecheAdoree\Directory\Import\Ville_Importer;

defined( 'ABSPATH' ) || exit;

/**
 * Interface d'Import (Création, Modification avec prévisualisation, Villes) & Export CSV.
 */
final class Admin_Import_Page {

	public function init_actions(): void {
		add_action( 'admin_post_cad_export_creches', array( $this, 'handle_export_creches' ) );
		add_action( 'admin_post_cad_export_villes', array( $this, 'handle_export_villes' ) );
		add_action( 'admin_post_cad_download_report', array( $this, 'handle_download_report' ) );
		add_action( 'admin_post_cad_export_geocode_failures', array( $this, 'handle_export_geocode_failures' ) );
		add_action( 'admin_post_cad_run_geocode', array( $this, 'handle_run_geocode' ) );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}

		$tab     = isset( $_GET['tab'] ) ? sanitize_key( (string) wp_unslash( $_GET['tab'] ) ) : 'create';
		$result  = null;
		$preview = null;
		$error   = '';

		if ( $_SERVER['REQUEST_METHOD'] === 'POST' && ! empty( $_POST['cad_import_action'] ) ) {
			try {
				$act = sanitize_key( (string) wp_unslash( $_POST['cad_import_action'] ) );
				if ( $act === 'create' ) {
					check_admin_referer( 'cad_import_create' );
					$tab    = 'create';
					$file   = $this->require_uploaded_file( 'import_file' );
					$imp    = new Creche_Importer();
					$result = $imp->import_create(
						$file['tmp_name'],
						array(
							'original_filename' => $file['name'],
							'default_status'    => 'hors_ligne',
						)
					);
				} elseif ( $act === 'preview_update' ) {
					check_admin_referer( 'cad_import_update' );
					$tab     = 'update';
					$file    = $this->require_uploaded_file( 'import_file' );
					$staged  = $this->stage_temp_upload( $file['tmp_name'], $file['name'] );
					$imp     = new Creche_Importer();
					$preview = $imp->preview_update( $staged['path'], $file['name'] );
					$preview['staged_token'] = $staged['token'];
					$preview['orig_name']    = $file['name'];
				} elseif ( $act === 'confirm_update' ) {
					check_admin_referer( 'cad_confirm_update' );
					$tab   = 'update';
					$token = sanitize_file_name( (string) wp_unslash( $_POST['staged_token'] ?? '' ) );
					$orig  = sanitize_file_name( (string) wp_unslash( $_POST['orig_name'] ?? '' ) );
					$path  = Creche_Importer::reports_dir() . '/' . $token;
					if ( ! str_starts_with( $token, 'staged-' ) || ! is_readable( $path ) ) {
						throw new \RuntimeException( 'Fichier de prévisualisation expiré ou introuvable.' );
					}
					$imp    = new Creche_Importer();
					$result = $imp->import_update( $path, $orig );
					@unlink( $path );
				} elseif ( $act === 'villes' ) {
					check_admin_referer( 'cad_import_villes' );
					$tab    = 'villes';
					$file   = $this->require_uploaded_file( 'import_file' );
					$imp    = new Ville_Importer();
					$result = $imp->import_villes( $file['tmp_name'], $file['name'] );
				}
			} catch ( \Throwable $e ) {
				$error = $e->getMessage();
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import / Export CSV & XLSX', 'creche-adoree-directory' ); ?></h1>

			<h2 class="nav-tab-wrapper">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import&tab=create' ) ); ?>" class="nav-tab <?php echo $tab === 'create' ? 'nav-tab-active' : ''; ?>">1. Import Création (Crèches)</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import&tab=update' ) ); ?>" class="nav-tab <?php echo $tab === 'update' ? 'nav-tab-active' : ''; ?>">2. Import Modification (Crèches)</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import&tab=villes' ) ); ?>" class="nav-tab <?php echo $tab === 'villes' ? 'nav-tab-active' : ''; ?>">3. Import Textes Villes</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import&tab=export' ) ); ?>" class="nav-tab <?php echo $tab === 'export' ? 'nav-tab-active' : ''; ?>">4. Export</a>
			</h2>

			<?php if ( ! empty( $_GET['msg'] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( (string) wp_unslash( $_GET['msg'] ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( $error !== '' ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<?php if ( is_array( $result ) ) : ?>
				<div class="notice notice-success">
					<p><strong>Traitement terminé :</strong>
					<?php if ( isset( $result['created'] ) ) : ?>
						<?php echo esc_html( sprintf( '%d créées, %d rejetées, %d incomplètes, %d GPS en attente (sur %d lignes).', $result['created'], $result['rejected'], $result['incomplete'], $result['geocode_pending'], $result['total_rows'] ) ); ?>
					<?php elseif ( isset( $result['field_counts'] ) ) : ?>
						<?php echo esc_html( sprintf( '%d mises à jour, %d inchangées, %d rejetées (sur %d lignes).', $result['updated'], $result['unchanged'], $result['rejected'], $result['total_rows'] ) ); ?>
					<?php else : ?>
						<?php echo esc_html( sprintf( '%d textes villes mis à jour, %d ignorées, %d erreurs (sur %d lignes).', $result['updated'], $result['skipped_empty'], count( $result['errors'] ), $result['total_rows'] ) ); ?>
					<?php endif; ?>
					</p>
					<?php if ( ! empty( $result['report_filename'] ) ) : ?>
						<?php
						$dl_url = wp_nonce_url(
							admin_url( 'admin-post.php?action=cad_download_report&file=' . rawurlencode( (string) $result['report_filename'] ) ),
							'cad_download_report_' . $result['report_filename']
						);
						?>
						<p><a class="button" href="<?php echo esc_url( $dl_url ); ?>">Télécharger le rapport d'erreurs CSV</a></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div style="margin-top:18px;max-width:860px;">
				<?php if ( $tab === 'create' ) : ?>
					<div class="card" style="max-width:100%;padding:16px 20px;">
						<h3>Import Création (nouveaux Code C uniquement)</h3>
						<p>Accepte <code>.xlsx</code> ou <code>.csv</code>. Tout <code>Code C</code> déjà existant en base est rejeté sans écrasement et consigné dans le rapport d'erreurs.</p>
						<form method="post" enctype="multipart/form-data">
							<input type="hidden" name="cad_import_action" value="create" />
							<?php wp_nonce_field( 'cad_import_create' ); ?>
							<p><input type="file" name="import_file" accept=".csv,.xlsx" required /></p>
							<?php submit_button( 'Lancer l\'import Création' ); ?>
						</form>
					</div>

				<?php elseif ( $tab === 'update' ) : ?>
					<div class="card" style="max-width:100%;padding:16px 20px;">
						<h3>Import Modification (Code C existants uniquement)</h3>
						<p>Les cellules vides sont ignorées (zéro effacement accidentel). Prévisualisation obligatoire avant validation.</p>
						<?php if ( is_array( $preview ) ) : ?>
							<h4>Résumé avant validation (<?php echo esc_html( (string) $preview['orig_name'] ); ?>)</h4>
							<ul>
								<li>Fiches qui seront modifiées : <strong><?php echo esc_html( (string) $preview['will_update'] ); ?></strong></li>
								<li>Fiches inchangées : <strong><?php echo esc_html( (string) $preview['unchanged'] ); ?></strong></li>
								<li>Lignes rejetées (Code C inconnu / erreur) : <strong><?php echo esc_html( (string) $preview['rejected'] ); ?></strong></li>
								<li>Changements d'adresse (recodage GPS / 301 auto) : <strong><?php echo esc_html( (string) $preview['address_changes'] ); ?></strong></li>
							</ul>
							<?php if ( ! empty( $preview['field_counts'] ) ) : ?>
								<p>Champs impactés :
								<?php foreach ( $preview['field_counts'] as $k => $cnt ) : ?>
									<code><?php echo esc_html( $k . ': ' . $cnt ); ?></code>
								<?php endforeach; ?>
								</p>
							<?php endif; ?>
							<form method="post">
								<input type="hidden" name="cad_import_action" value="confirm_update" />
								<input type="hidden" name="staged_token" value="<?php echo esc_attr( (string) $preview['staged_token'] ); ?>" />
								<input type="hidden" name="orig_name" value="<?php echo esc_attr( (string) $preview['orig_name'] ); ?>" />
								<?php wp_nonce_field( 'cad_confirm_update' ); ?>
								<?php submit_button( 'Confirmer et appliquer les modifications', 'primary', 'submit', false ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=cad-import&tab=update' ) ); ?>" class="button" style="margin-left:8px;">Annuler</a>
							</form>
						<?php else : ?>
							<form method="post" enctype="multipart/form-data">
								<input type="hidden" name="cad_import_action" value="preview_update" />
								<?php wp_nonce_field( 'cad_import_update' ); ?>
								<p><input type="file" name="import_file" accept=".csv,.xlsx" required /></p>
								<?php submit_button( 'Prévisualiser les modifications' ); ?>
							</form>
						<?php endif; ?>
					</div>

				<?php elseif ( $tab === 'villes' ) : ?>
					<div class="card" style="max-width:100%;padding:16px 20px;">
						<h3>Import des Textes SEO « Pages Villes »</h3>
						<p>Colonnes attendues : <code>CP</code>, <code>Ville</code> (ou <code>slug_ville</code>) et <code>Description</code> / <code>Présentation ville</code>.</p>
						<form method="post" enctype="multipart/form-data">
							<input type="hidden" name="cad_import_action" value="villes" />
							<?php wp_nonce_field( 'cad_import_villes' ); ?>
							<p><input type="file" name="import_file" accept=".csv,.xlsx" required /></p>
							<?php submit_button( 'Importer les textes villes' ); ?>
						</form>
					</div>

				<?php elseif ( $tab === 'export' ) : ?>
					<div class="card" style="max-width:100%;padding:16px 20px;">
						<h3>Export CSV complet (UTF-8 BOM, séparateur ;)</h3>
						<p>
							<a class="button button-primary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cad_export_creches' ), 'cad_export_creches' ) ); ?>">Exporter toutes les crèches (CSV)</a>
							&nbsp;
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cad_export_villes' ), 'cad_export_villes' ) ); ?>">Exporter les villes (CSV)</a>
						</p>
						<hr />
						<h3>Géocodage BAN / Géoplateforme IGN</h3>
						<p>
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cad_run_geocode' ), 'cad_run_geocode' ) ); ?>">Lancer le géocodage des adresses en attente</a>
							&nbsp;
							<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=cad_export_geocode_failures' ), 'cad_export_geocode_failures' ) ); ?>">Télécharger le rapport des échecs de géocodage (CSV)</a>
						</p>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * @return array{tmp_name: string, name: string}
	 */
	private function require_uploaded_file( string $field ): array {
		if ( empty( $_FILES[ $field ] ) || ! is_array( $_FILES[ $field ] ) ) {
			throw new \RuntimeException( 'Aucun fichier envoyé.' );
		}
		$file = $_FILES[ $field ];
		if ( ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
			throw new \RuntimeException( 'Erreur lors du téléversement du fichier.' );
		}
		return array(
			'tmp_name' => (string) $file['tmp_name'],
			'name'     => sanitize_file_name( (string) ( $file['name'] ?? 'import.csv' ) ),
		);
	}

	/**
	 * @return array{token: string, path: string}
	 */
	private function stage_temp_upload( string $tmp_name, string $orig_name ): array {
		$dir = Creche_Importer::reports_dir();
		wp_mkdir_p( $dir );
		$ext   = strtolower( pathinfo( $orig_name, PATHINFO_EXTENSION ) ) === 'xlsx' ? 'xlsx' : 'csv';
		$token = 'staged-' . wp_generate_password( 12, false, false ) . '.' . $ext;
		$path  = $dir . '/' . $token;
		if ( ! move_uploaded_file( $tmp_name, $path ) && ! copy( $tmp_name, $path ) ) {
			throw new \RuntimeException( 'Impossible de sauvegarder le fichier temporaire.' );
		}
		return array(
			'token' => $token,
			'path'  => $path,
		);
	}

	public function handle_export_creches(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		check_admin_referer( 'cad_export_creches' );
		( new Exporter() )->stream_creches_csv();
	}

	public function handle_export_villes(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		check_admin_referer( 'cad_export_villes' );
		( new Exporter() )->stream_villes_csv();
	}

	public function handle_download_report(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		$file = sanitize_file_name( (string) wp_unslash( $_GET['file'] ?? '' ) );
		check_admin_referer( 'cad_download_report_' . $file );

		$path = Creche_Importer::reports_dir() . '/' . $file;
		if ( $file === '' || ! str_starts_with( $file, 'rapport-erreurs-' ) || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'Rapport introuvable.', 'creche-adoree-directory' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		readfile( $path );
		exit;
	}

	public function handle_export_geocode_failures(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		check_admin_referer( 'cad_export_geocode_failures' );
		Geocoder::instance()->stream_failed_csv();
	}

	public function handle_run_geocode(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		check_admin_referer( 'cad_run_geocode' );
		$res = Geocoder::instance()->process_batch( 25 );
		$msg = sprintf( 'Géocodage exécuté : %d traitée(s), %d OK, %d échec(s), %d restante(s).', $res['processed'], $res['ok'], $res['failed'], $res['remaining'] );
		wp_safe_redirect( admin_url( 'admin.php?page=cad-import&tab=export&msg=' . rawurlencode( $msg ) ) );
		exit;
	}
}
