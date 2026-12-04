<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory;

defined( 'ABSPATH' ) || exit;

/**
 * Réglages globaux du plugin (API Adresse IGN, Tuiles Leaflet, Turnstile, Modération, RGPD).
 */
final class Settings {

	public const OPTION_NAME = 'cad_settings';

	private static ?self $instance = null;

	private function __construct() {}

	public static function instance(): self {
		if ( self::$instance === null ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function defaults(): array {
		return array(
			'ign_tile_url'       => 'https://data.geopf.fr/wmts?SERVICE=WMTS&REQUEST=GetTile&VERSION=1.0.0&LAYER=GEOGRAPHICALGRIDSYSTEMS.PLANIGNV2&STYLE=normal&FORMAT=image/png&TILEMATRIXSET=PM&TILEMATRIX={z}&TILEROW={y}&TILECOL={x}',
			'ban_geocode_url'    => 'https://data.geopf.fr/geocodage/search',
			'ban_completion_url' => 'https://data.geopf.fr/geocodage/completion',
			'turnstile_site_key' => '',
			'turnstile_secret'   => '',
			'moderation_email'   => 'contact@crecheadoree.fr',
			'rgpd_retention_days'=> 90,
		);
	}

	public static function ensure_defaults(): void {
		$current = get_option( self::OPTION_NAME );
		if ( ! is_array( $current ) ) {
			update_option( self::OPTION_NAME, self::defaults(), false );
		}
	}

	public static function get_all(): array {
		$saved = get_option( self::OPTION_NAME, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( string $key, mixed $default = null ): mixed {
		$all = self::get_all();
		return $all[ $key ] ?? $default;
	}

	public function init(): void {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	public function register_settings(): void {
		register_setting(
			'cad_settings_group',
			self::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'cad_geo_section',
			__( 'Cartographie IGN & Géocodage (Géoplateforme BAN)', 'creche-adoree-directory' ),
			'__return_false',
			'cad-settings'
		);

		$this->add_url_field( 'ign_tile_url', __( 'URL des tuiles Leaflet (IGN Plan v2)', 'creche-adoree-directory' ), 'cad_geo_section' );
		$this->add_url_field( 'ban_geocode_url', __( 'Endpoint Géocodage BAN / IGN', 'creche-adoree-directory' ), 'cad_geo_section' );
		$this->add_url_field( 'ban_completion_url', __( 'Endpoint Autocomplétion BAN / IGN', 'creche-adoree-directory' ), 'cad_geo_section' );

		add_settings_section(
			'cad_moderation_section',
			__( 'Sécurité, Modération & RGPD', 'creche-adoree-directory' ),
			'__return_false',
			'cad-settings'
		);

		$this->add_text_field( 'moderation_email', __( 'Email de notification modération', 'creche-adoree-directory' ), 'cad_moderation_section', 'email' );
		$this->add_text_field( 'turnstile_site_key', __( 'Clé site Cloudflare Turnstile', 'creche-adoree-directory' ), 'cad_moderation_section' );
		$this->add_text_field( 'turnstile_secret', __( 'Clé secrète Cloudflare Turnstile', 'creche-adoree-directory' ), 'cad_moderation_section', 'password' );
		$this->add_text_field( 'rgpd_retention_days', __( 'Durée conservation RGPD (jours)', 'creche-adoree-directory' ), 'cad_moderation_section', 'number' );
	}

	private function add_url_field( string $key, string $label, string $section ): void {
		add_settings_field(
			'cad_' . $key,
			$label,
			function () use ( $key ): void {
				$val = (string) self::get( $key, '' );
				printf(
					'<input type="url" name="%1$s[%2$s]" value="%3$s" class="large-text code" />',
					esc_attr( self::OPTION_NAME ),
					esc_attr( $key ),
					esc_attr( $val )
				);
			},
			'cad-settings',
			$section
		);
	}

	private function add_text_field( string $key, string $label, string $section, string $type = 'text' ): void {
		add_settings_field(
			'cad_' . $key,
			$label,
			function () use ( $key, $type ): void {
				$val   = (string) self::get( $key, '' );
				$class = $type === 'number' ? 'small-text' : 'regular-text';
				printf(
					'<input type="%1$s" name="%2$s[%3$s]" value="%4$s" class="%5$s" />',
					esc_attr( $type ),
					esc_attr( self::OPTION_NAME ),
					esc_attr( $key ),
					esc_attr( $val ),
					esc_attr( $class )
				);
			},
			'cad-settings',
			$section
		);
	}

	public function sanitize( mixed $input ): array {
		$defaults = self::defaults();
		if ( ! is_array( $input ) ) {
			return $defaults;
		}

		return array(
			'ign_tile_url'       => esc_url_raw( trim( (string) ( $input['ign_tile_url'] ?? $defaults['ign_tile_url'] ) ) ),
			'ban_geocode_url'    => esc_url_raw( trim( (string) ( $input['ban_geocode_url'] ?? $defaults['ban_geocode_url'] ) ) ),
			'ban_completion_url' => esc_url_raw( trim( (string) ( $input['ban_completion_url'] ?? $defaults['ban_completion_url'] ) ) ),
			'moderation_email'   => sanitize_email( (string) ( $input['moderation_email'] ?? $defaults['moderation_email'] ) ),
			'turnstile_site_key' => sanitize_text_field( (string) ( $input['turnstile_site_key'] ?? '' ) ),
			'turnstile_secret'   => sanitize_text_field( (string) ( $input['turnstile_secret'] ?? '' ) ),
			'rgpd_retention_days'=> max( 7, min( 3650, (int) ( $input['rgpd_retention_days'] ?? 90 ) ) ),
		);
	}
}
