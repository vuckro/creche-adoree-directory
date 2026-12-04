<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Admin;

use CrecheAdoree\Directory\Db\Moderation_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Enregistrement du menu back-office « Annuaire Crèches ».
 */
final class Admin_Menu {

	private static ?self $instance = null;

	private Admin_Creches_Page $creches_page;
	private Admin_Villes_Page $villes_page;
	private Admin_Import_Page $import_page;
	private Admin_Batch_Page $batch_page;
	private Admin_Moderation_Page $moderation_page;

	private function __construct() {
		$this->creches_page    = new Admin_Creches_Page();
		$this->villes_page     = new Admin_Villes_Page();
		$this->import_page     = new Admin_Import_Page();
		$this->batch_page      = new Admin_Batch_Page();
		$this->moderation_page = new Admin_Moderation_Page();
	}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		$this->creches_page->init_actions();
		$this->villes_page->init_actions();
		$this->import_page->init_actions();
		$this->batch_page->init_actions();
		$this->moderation_page->init_actions();
	}

	public function register_menus(): void {
		add_menu_page(
			__( 'Annuaire Crèches', 'creche-adoree-directory' ),
			__( 'Annuaire Crèches', 'creche-adoree-directory' ),
			'manage_options',
			'cad-creches',
			array( $this->creches_page, 'render' ),
			'dashicons-location-alt',
			26
		);

		add_submenu_page(
			'cad-creches',
			__( 'Établissements (Crèches)', 'creche-adoree-directory' ),
			__( 'Crèches', 'creche-adoree-directory' ),
			'manage_options',
			'cad-creches',
			array( $this->creches_page, 'render' )
		);

		add_submenu_page(
			'cad-creches',
			__( 'Villes & Arrondissements', 'creche-adoree-directory' ),
			__( 'Villes & SEO', 'creche-adoree-directory' ),
			'manage_options',
			'cad-villes',
			array( $this->villes_page, 'render' )
		);

		add_submenu_page(
			'cad-creches',
			__( 'Import / Export CSV & XLSX', 'creche-adoree-directory' ),
			__( 'Import / Export', 'creche-adoree-directory' ),
			'manage_options',
			'cad-import',
			array( $this->import_page, 'render' )
		);

		add_submenu_page(
			'cad-creches',
			__( 'Publication par lots', 'creche-adoree-directory' ),
			__( 'Publication par lots', 'creche-adoree-directory' ),
			'manage_options',
			'cad-batch',
			array( $this->batch_page, 'render' )
		);

		$pending_count = ( new Moderation_Repository() )->count_pending();
		$mod_label     = __( 'Modération', 'creche-adoree-directory' );
		if ( $pending_count > 0 ) {
			$mod_label .= sprintf( ' <span class="update-plugins count-%1$d"><span class="plugin-count">%1$d</span></span>', $pending_count );
		}

		add_submenu_page(
			'cad-creches',
			__( 'Modération des demandes', 'creche-adoree-directory' ),
			$mod_label,
			'manage_options',
			'cad-moderation',
			array( $this->moderation_page, 'render' )
		);

		add_submenu_page(
			'cad-creches',
			__( 'Réglages Annuaire', 'creche-adoree-directory' ),
			__( 'Réglages', 'creche-adoree-directory' ),
			'manage_options',
			'cad-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function enqueue_assets(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( (string) wp_unslash( $_GET['page'] ) ) : '';
		if ( ! str_starts_with( $page, 'cad-' ) ) {
			return;
		}

		wp_enqueue_style( 'cad-admin', CAD_PLUGIN_URL . 'assets/css/admin.css', array(), CAD_VERSION );
		wp_enqueue_script(
			'cad-admin',
			CAD_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			CAD_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Accès non autorisé.', 'creche-adoree-directory' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Réglages — Crèche Adorée Annuaire', 'creche-adoree-directory' ); ?></h1>
			<form method="post" action="options.php">
				<?php
				settings_fields( 'cad_settings_group' );
				do_settings_sections( 'cad-settings' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
