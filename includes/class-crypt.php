<?php
/**
 * Crypt: encryption of drafts at rest.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypts and decrypts a draft with sodium secretbox (WordPress ships a compatible fallback when the PHP sodium
 * extension is missing).
 *
 * Key source, in this order: the constant FCMS_KEY (wp-config.php), then a random key that the plugin generates
 * once and stores in the option FCMS_OPTION_SECRET (autoload off).
 */
class Crypt {

	/**
	 * Tells where the key comes from.
	 *
	 * @return string 'constant', 'option' or 'missing'.
	 */
	public static function key_source(): string {
		if ( defined( 'FCMS_KEY' ) && is_string( FCMS_KEY ) && '' !== FCMS_KEY ) {
			return 'constant';
		}
		return self::is_valid_secret( get_option( FCMS_OPTION_SECRET, '' ) ) ? 'option' : 'missing';
	}

	/**
	 * Tells whether a stored key has the format that the plugin generates (64 hex characters).
	 *
	 * @param mixed $secret Stored value.
	 * @return bool
	 */
	public static function is_valid_secret( $secret ): bool {
		return is_string( $secret ) && 1 === preg_match( '/^[0-9a-f]{64}$/i', $secret );
	}

	/**
	 * Creates the stored random key when it does not exist yet.
	 *
	 * The row is created atomically: when several first requests run at the same time, exactly one key is stored
	 * and every request then reads and uses that stored key. A row that exists but holds an empty or damaged value is
	 * replaced atomically too: only the request that still finds the damaged value replaces it (compare and swap).
	 *
	 * @return void
	 */
	public static function ensure_secret(): void {
		if ( self::is_valid_secret( get_option( FCMS_OPTION_SECRET, '' ) ) ) {
			return;
		}
		$fresh = bin2hex( random_bytes( 32 ) );
		if ( Lock::insert( FCMS_OPTION_SECRET, $fresh ) ) {
			return;
		}
		$current = Lock::value( FCMS_OPTION_SECRET );
		if ( null !== $current && ! self::is_valid_secret( $current ) ) {
			Lock::swap( FCMS_OPTION_SECRET, $current, $fresh );
		} else {
			// Another request stored a valid key; drop any stale cached copy so that this request reads it.
			Lock::flush( FCMS_OPTION_SECRET );
		}
	}

	/**
	 * Returns a new random key in the format expected by FCMS_KEY (64 hex characters).
	 *
	 * @return string
	 */
	public static function suggest_key(): string {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Returns the 32-byte secretbox key.
	 *
	 * @return string 32 raw bytes.
	 */
	private static function key(): string {
		if ( 'constant' === self::key_source() ) {
			$material = (string) FCMS_KEY;
		} else {
			self::ensure_secret();
			$material = get_option( FCMS_OPTION_SECRET, '' );
			if ( ! self::is_valid_secret( $material ) ) {
				// The cached copy may be old: read the stored row itself.
				$material = Lock::value( FCMS_OPTION_SECRET );
			}
			if ( ! self::is_valid_secret( $material ) ) {
				// The database refused the key. Never encrypt with an empty key: use the site's own secret salt.
				$material = wp_salt( 'secure_auth' ) . FCMS_OPTION_SECRET;
			}
		}
		return hash( 'sha256', (string) $material, true );
	}

	/**
	 * Encrypts a draft.
	 *
	 * @param array $draft Draft array (chain, created, expires_at, rev, steps).
	 * @return string Base64 of nonce plus cipher text.
	 */
	public static function enc( array $draft ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( (string) wp_json_encode( $draft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $nonce, self::key() ) );
	}

	/**
	 * Decrypts a draft; a damaged value or a value made with another key is treated as "no draft".
	 *
	 * @param string $blob Base64 text made by enc().
	 * @return array|null The draft, or null when it cannot be opened.
	 */
	public static function dec( string $blob ): ?array {
		$raw = base64_decode( $blob, true );
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$nonce = substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), $nonce, self::key() );
		if ( false === $plain ) {
			return null;
		}
		$draft = json_decode( $plain, true );
		return is_array( $draft ) ? $draft : null;
	}
}
