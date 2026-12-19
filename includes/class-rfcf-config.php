<?php
defined( 'ABSPATH' ) || exit;

/**
 * Reads RFCF_CONFIG from wp-config.php.
 *
 * Top-level string keys are the defaults (and the whole config on a single
 * site). On multisite, an entry keyed by site ID replaces any of those keys it
 * sets; `false` switches the plugin off for that site.
 */
final class RFCF_Config {

	const DEFAULT_ROLES = [ 'administrator', 'editor' ];

	/** QR code image address; {url} is replaced by the percent-encoded address of a rule's source. */
	const DEFAULT_QR_CODE = 'https://api.qrserver.com/v1/create-qr-code/?data={url}';

	private static $cache = [];

	private static function raw() {
		return ( defined( 'RFCF_CONFIG' ) && is_array( RFCF_CONFIG ) ) ? RFCF_CONFIG : [];
	}

	/** Merged settings for the current site, or null if switched off. */
	public static function site() {
		$blog = get_current_blog_id();
		if ( array_key_exists( $blog, self::$cache ) ) {
			return self::$cache[ $blog ];
		}

		$raw = self::raw();
		$c   = array_filter( $raw, 'is_string', ARRAY_FILTER_USE_KEY );

		if ( is_multisite() && array_key_exists( $blog, $raw ) ) {
			if ( false === $raw[ $blog ] ) {
				self::$cache[ $blog ] = null;
				return null;
			}
			if ( is_array( $raw[ $blog ] ) ) {
				$c = array_merge( $c, array_filter( $raw[ $blog ], 'is_string', ARRAY_FILTER_USE_KEY ) );
			}
		}

		self::$cache[ $blog ] = $c;
		return $c;
	}

	public static function is_off() {
		return null === self::site();
	}

	/** Roles allowed to use Tools → Redirects. */
	public static function roles() {
		$c = self::site();
		return isset( $c['roles'] ) ? array_values( array_filter( (array) $c['roles'], 'is_string' ) ) : self::DEFAULT_ROLES;
	}

	/** @return array{token:string,domains:string[]}|null Null when Cloudflare isn't configured. */
	public static function cloudflare() {
		$c = self::site();
		if ( ! $c ) {
			return null;
		}
		$token   = trim( (string) ( $c['token'] ?? '' ) );
		$domains = array_values( array_filter( array_map( 'strtolower', array_map( 'trim', (array) ( $c['domains'] ?? [] ) ) ) ) );
		return ( '' === $token || ! $domains ) ? null : [
			'token'   => $token,
			'domains' => $domains,
		];
	}

	/**
	 * QR code image address template, or '' when the QR code column is off
	 * ('qr_code' => false). A template without {url} falls back to the default.
	 */
	public static function qr_code() {
		$c = self::site();
		if ( ! $c || ! array_key_exists( 'qr_code', $c ) ) {
			return self::DEFAULT_QR_CODE;
		}
		if ( false === $c['qr_code'] ) {
			return '';
		}
		$t = trim( (string) $c['qr_code'] );
		return ( preg_match( '#^https?://#i', $t ) && false !== strpos( $t, '{url}' ) ) ? $t : self::DEFAULT_QR_CODE;
	}

	/**
	 * The QR code image address for a CSV rule's source, or '' when there is none:
	 * the column is off, or the source has a wildcard that can't be left empty.
	 *
	 * @param string $source Path starting with /, possibly with * wildcards.
	 */
	public static function qr_code_url( $source ) {
		$template = self::qr_code();
		$path     = str_replace( '*', '', (string) $source );
		if ( '' === $template || '' === $path || false !== strpos( $path, '//' ) ) {
			return '';
		}
		// Each * matches an empty string too, so the source without its wildcards is an address the rule redirects.
		return str_replace( '{url}', rawurlencode( home_url( $path ) ), $template );
	}

	/** Super admins, plus users holding one of the configured roles. */
	public static function user_can_manage() {
		if ( self::is_off() || ! is_user_logged_in() ) {
			return false;
		}
		if ( is_multisite() && is_super_admin() ) {
			return true;
		}
		return (bool) array_intersect( (array) wp_get_current_user()->roles, self::roles() );
	}
}
