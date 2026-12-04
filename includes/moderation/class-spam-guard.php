<?php

declare(strict_types=1);

namespace CrecheAdoree\Directory\Moderation;

use CrecheAdoree\Directory\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Protections anti-bot et anti-backlinks sauvages pour les formulaires publics.
 */
final class Spam_Guard {

	public static function hash_ip( string $ip ): string {
		$ip = trim( $ip );
		if ( $ip === '' ) {
			return '';
		}
		return hash_hmac( 'sha256', $ip, (string) wp_salt( 'auth' ) );
	}

	public static function client_ip(): string {
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return sanitize_text_field( (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return '';
	}

	public static function is_honeypot_triggered( array $post ): bool {
		return trim( (string) ( $post['cad_website_hp'] ?? '' ) ) !== '';
	}

	/**
	 * Détecte la présence d'URLs, balises <a>, BBCode [url] ou domaines suspects dans les champs texte.
	 *
	 * @param array<int|string, string> $fields
	 */
	public static function has_suspicious_links( array $fields ): bool {
		$pattern = '/(https?:\/\/|www\.|<a\b|href=|\[url\b|\.[a-z]{2,6}\/\S)/i';
		foreach ( $fields as $val ) {
			if ( is_string( $val ) && $val !== '' && preg_match( $pattern, $val ) === 1 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Limitation de débit par empreinte IP (transients WP). Retourne true si autorisé.
	 */
	public static function check_rate_limit( string $ip_hash, int $max = 5, int $window_seconds = 900 ): bool {
		if ( $ip_hash === '' ) {
			return true;
		}
		$key   = 'cad_rl_' . substr( $ip_hash, 0, 24 );
		$count = (int) get_transient( $key );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $key, $count + 1, $window_seconds );
		return true;
	}

	/**
	 * Valide le jeton Cloudflare Turnstile si les clés sont configurées dans les Réglages.
	 */
	public static function verify_turnstile( string $token, string $remote_ip = '' ): bool {
		$site_key = trim( (string) Settings::get( 'turnstile_site_key', '' ) );
		$secret   = trim( (string) Settings::get( 'turnstile_secret', '' ) );

		if ( $site_key === '' || $secret === '' ) {
			return true; // Non configuré sur l'environnement : ne bloque pas.
		}

		$token = trim( $token );
		if ( $token === '' ) {
			return false;
		}

		$response = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			array(
				'timeout' => 8,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
					'remoteip' => $remote_ip,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $json ) && ! empty( $json['success'] );
	}
}
