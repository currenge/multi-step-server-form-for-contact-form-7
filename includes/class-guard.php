<?php
/**
 * Guard: checks of an interim submission that return an error code or null.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Size, revision and order checks of an interim submission.
 *
 * Interim saving is bounded (no CAPTCHA before the last form), ordered, and safe between two browser tabs.
 */
class Guard {

	/**
	 * Checks the JSON size of one step body, in UTF-8 bytes.
	 *
	 * @param Chain $chain Chain.
	 * @param array $data  Field map.
	 * @return string|null too_large, or null.
	 */
	public static function size( Chain $chain, array $data ): ?string {
		/**
		 * Filters the size limit of one step body, in bytes of UTF-8 after JSON encoding (letters such as Hebrew count
		 * two bytes each).
		 *
		 * @since 1.0.0
		 *
		 * @param int   $bytes Limit, default Config::get( 'max_body', $chain ).
		 * @param Chain $chain Chain of the submission.
		 */
		$max = (int) apply_filters( 'fcms_max_body', (int) Config::get( 'max_body', $chain ), $chain );
		// Unescaped, as the draft is stored (see Crypt::enc()): a non-Latin letter counts its UTF-8 bytes, not six.
		return strlen( (string) wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) > $max ? 'too_large' : null;
	}

	/**
	 * Checks the revision sent by the page against the revision of the stored draft.
	 *
	 * @param Chain      $chain Chain.
	 * @param array|null $draft Current draft, or null.
	 * @return string|null rev_mismatch, or null.
	 */
	public static function rev( Chain $chain, ?array $draft ): ?string {
		if ( ! Config::get( 'rev_check', $chain ) || ! $draft ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public Contact Form 7 submission handled by Contact Form 7; this is only a revision number compared with the server value.
		$in = isset( $_POST['_fcms_rev'] ) ? sanitize_text_field( wp_unslash( $_POST['_fcms_rev'] ) ) : '';
		// The form always sends the field; a request with a draft but without a valid revision is refused.
		if ( '' === $in || ! ctype_digit( $in ) ) {
			return 'rev_mismatch';
		}
		return ( (int) $in !== (int) $draft['rev'] ) ? 'rev_mismatch' : null;
	}

	/**
	 * Limits how many new drafts can be started: per connection (IP address) and for the whole site, in a window
	 * of ten minutes. This keeps an anonymous flood from filling the database. Only REMOTE_ADDR is used: headers
	 * such as X-Forwarded-For can be forged by the client.
	 *
	 * @param Chain $chain Chain.
	 * @return string|null 'too_many' when a limit is reached, otherwise null (and the start is counted).
	 */
	public static function new_draft( Chain $chain ): ?string {
		/**
		 * Filters the number of new drafts one IP address may start in ten minutes. 0 turns the limit off.
		 *
		 * @since 1.0.0
		 *
		 * @param int   $limit Default 30.
		 * @param Chain $chain Chain.
		 */
		$per_ip = (int) apply_filters( 'fcms_new_drafts_per_ip', 30, $chain );
		/**
		 * Filters the number of new drafts the whole site may start in ten minutes. 0 turns the limit off.
		 *
		 * @since 1.0.0
		 *
		 * @param int   $limit Default 1000.
		 * @param Chain $chain Chain.
		 */
		$total = (int) apply_filters( 'fcms_new_drafts_total', 1000, $chain );
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$keys  = array();
		if ( $per_ip > 0 ) {
			$keys[ FCMS_PREFIX . 'rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 32 ) ] = $per_ip;
		}
		if ( $total > 0 ) {
			$keys[ FCMS_PREFIX . 'rl_all' ] = $total;
		}
		foreach ( $keys as $key => $limit ) {
			if ( (int) get_transient( $key ) >= $limit ) {
				return 'too_many';
			}
		}
		foreach ( array_keys( $keys ) as $key ) {
			set_transient( $key, (int) get_transient( $key ) + 1, 600 );
		}
		return null;
	}

	/**
	 * Checks that every earlier step of the chain is in the draft, saved by its current form with its current fields;
	 * the first step always passes.
	 *
	 * @param Chain      $chain Chain.
	 * @param Step       $step  Step being submitted.
	 * @param array|null $draft Current draft, or null.
	 * @return string|null step_out_of_order, or null.
	 */
	public static function order( Chain $chain, Step $step, ?array $draft ): ?string {
		if ( ! Config::get( 'strict_order', $chain ) ) {
			return null;
		}
		foreach ( $chain->previous( $step ) as $earlier ) {
			if ( ! TransientStore::has_step( $chain, $earlier, $draft ) ) {
				return 'step_out_of_order';
			}
		}
		return null;
	}
}
