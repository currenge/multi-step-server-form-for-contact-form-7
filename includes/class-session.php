<?php
/**
 * Session: token cookie of each chain.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, issues, sets and clears the token cookie of one chain.
 *
 * The cookie, not the page, ties a browser to its draft, so a page cache cannot hand one visitor's token to another.
 */
class Session {

	/**
	 * Tokens issued or cleared during this request, by cookie name. They replace the value that the browser sent,
	 * so that a page drawn in the same response (a submission without JavaScript) sees the new draft.
	 *
	 * @var array<string, string>
	 */
	private static $current = array();

	/**
	 * Returns the token of the chain: the one set during this request, else the one sent in the chain cookie.
	 *
	 * @param Chain $chain Chain.
	 * @return string Token (64 hex characters), or '' when there is no valid cookie.
	 */
	public static function sid( Chain $chain ): string {
		$name = self::name( $chain );
		if ( isset( self::$current[ $name ] ) ) {
			return self::$current[ $name ];
		}
		if ( ! isset( $_COOKIE[ $name ] ) ) {
			return '';
		}
		$sid = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) );
		return preg_match( '/^[0-9a-f]{64}$/', $sid ) ? $sid : '';
	}

	/**
	 * Returns the cookie name of a chain. On HTTPS the "__Host-" prefix makes the browser refuse a cookie set by a
	 * sibling subdomain, over HTTP or for another path, so that a token cannot be planted from outside.
	 *
	 * @param Chain $chain Chain.
	 * @return string
	 */
	public static function name( Chain $chain ): string {
		return ( self::secure() ? '__Host-' : '' ) . $chain->cookie_name();
	}

	/**
	 * Creates a new random token; a token that the server did not issue is never adopted.
	 *
	 * @return string 64 hex characters.
	 */
	public static function issue(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Tells whether the request is HTTPS, as WordPress sees it (is_ssl()).
	 *
	 * A forwarded header such as X-Forwarded-Proto is not trusted here, because any client can send it. Behind a
	 * proxy that ends TLS, map the header to $_SERVER['HTTPS'] in wp-config.php (see the FAQ), so that is_ssl()
	 * and WordPress itself know the request is HTTPS.
	 *
	 * @return bool
	 */
	private static function secure(): bool {
		return is_ssl();
	}

	/**
	 * Sends the chain cookie (HttpOnly, SameSite=Lax, Secure on HTTPS, path /, browser-session lifetime).
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Token.
	 * @return void
	 */
	public static function set_cookie( Chain $chain, string $sid ): void {
		self::$current[ self::name( $chain ) ] = preg_match( '/^[0-9a-f]{64}$/', $sid ) ? $sid : '';
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::name( $chain ),
			$sid,
			array(
				'expires'  => 0,
				'path'     => '/',
				'secure'   => self::secure(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Expires the chain cookie ("start over").
	 *
	 * @param Chain $chain Chain.
	 * @return void
	 */
	public static function clear( Chain $chain ): void {
		self::$current[ self::name( $chain ) ] = '';
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			self::name( $chain ),
			'',
			array(
				'expires'  => 1,
				'path'     => '/',
				'secure'   => self::secure(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}
}
