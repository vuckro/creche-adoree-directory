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

	/**
	 * IP client : l'en-tête Cloudflare n'est cru que si la requête arrive réellement d'un proxy Cloudflare
	 * (sinon un robot pourrait le forger pour contourner la limite de débit).
	 */
	public static function client_ip(): string {
		$remote = ! empty( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( $remote !== '' && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && self::is_cloudflare_ip( $remote ) ) {
			$cf_ip = sanitize_text_field( (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
			if ( filter_var( $cf_ip, FILTER_VALIDATE_IP ) ) {
				return $cf_ip;
			}
		}
		return $remote;
	}

	/**
	 * Plages publiques Cloudflare (https://www.cloudflare.com/ips/).
	 */
	private static function is_cloudflare_ip( string $ip ): bool {
		$ranges = array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
			'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
			'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
			'2a06:98c0::/29', '2c0f:f248::/32',
		);
		foreach ( $ranges as $range ) {
			if ( self::ip_in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	private static function ip_in_range( string $ip, string $cidr ): bool {
		[ $subnet, $bits ] = explode( '/', $cidr );
		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );
		if ( $ip_bin === false || $subnet_bin === false || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $bytes ) !== substr( $subnet_bin, 0, $bytes ) ) {
			return false;
		}
		$rem = $bits % 8;
		if ( $rem === 0 ) {
			return true;
		}
		$mask = chr( ( 0xFF << ( 8 - $rem ) ) & 0xFF );
		return ( $ip_bin[ $bytes ] & $mask ) === ( $subnet_bin[ $bytes ] & $mask );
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
