<?php
/**
 * Draft storage: StoreInterface and TransientStore.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Storage contract of drafts: the operations that TransientStore provides. The callers use TransientStore
 * directly; the interface documents the contract that another storage would have to keep.
 */
interface StoreInterface {

	/**
	 * Reads the live draft of one chain and token.
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Token (64 hex characters).
	 * @return array|null The draft, or null.
	 */
	public static function read( Chain $chain, string $sid ): ?array;

	/**
	 * Replaces the whole data of one step, raises the revision and extends the lifetime.
	 *
	 * @param Chain      $chain Chain.
	 * @param string     $sid   Token.
	 * @param Step       $step  Step being saved.
	 * @param array      $data  Field map of the step.
	 * @param array|null $cur   Current draft, or null for a new one.
	 * @param string[]   $drop  Step keys to remove.
	 * @return array The new draft.
	 */
	public static function write_step( Chain $chain, string $sid, Step $step, array $data, ?array $cur, array $drop = array() ): array;

	/**
	 * Deletes one draft.
	 *
	 * @param Chain  $chain  Chain.
	 * @param string $sid    Token.
	 * @param string $reason final_sent, start_over or expired.
	 * @return void
	 */
	public static function delete( Chain $chain, string $sid, string $reason ): void;

	/**
	 * Deletes the expired drafts of one chain.
	 *
	 * @param Chain $chain Chain.
	 * @return int Number of drafts deleted.
	 */
	public static function cleanup( Chain $chain ): int;
}

/**
 * Draft storage in WordPress transients; name = FCMS_PREFIX . chain id . '_' . sha256(token).
 *
 * The chain id inside the name means that a token of one chain never opens a draft of another chain, and only the
 * hash of the token is stored, so a database leak gives no usable token. The value is encrypted by Crypt.
 */
class TransientStore implements StoreInterface {

	/**
	 * Returns the transient name of one draft.
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Token.
	 * @return string Transient name.
	 */
	public static function name( Chain $chain, string $sid ): string {
		return FCMS_PREFIX . $chain->id() . '_' . hash( 'sha256', $sid );
	}

	/**
	 * Reads the live draft of one chain and token.
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Token.
	 * @return array|null Draft array (v, chain, created, expires_at, rev, steps, sig), or null.
	 */
	public static function read( Chain $chain, string $sid ): ?array {
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $sid ) ) {
			return null;
		}
		return self::open( $chain, $sid, get_transient( self::name( $chain, $sid ) ) );
	}

	/**
	 * Reads the draft again from the database (or the persistent object cache), past the cache of this request.
	 * Used after the send lock is taken, to see a change or a deletion made by another request in the meantime.
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Token.
	 * @return array|null The draft, or null.
	 */
	public static function read_fresh( Chain $chain, string $sid ): ?array {
		if ( ! preg_match( '/^[0-9a-f]{64}$/', $sid ) ) {
			return null;
		}
		$name = self::name( $chain, $sid );
		if ( wp_using_ext_object_cache() ) {
			// The persistent cache is the storage of the transient: read it past the local copy, never delete it.
			$raw = wp_cache_get( $name, 'transient', true );
		} else {
			Lock::flush( '_transient_' . $name );
			Lock::flush( '_transient_timeout_' . $name );
			$raw = get_transient( $name );
		}
		return self::open( $chain, $sid, $raw );
	}

	/**
	 * Decrypts and checks a stored draft. A draft of an older format (before version 2) is ignored.
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Token.
	 * @param mixed  $raw   Stored value.
	 * @return array|null The draft, or null.
	 */
	private static function open( Chain $chain, string $sid, $raw ): ?array {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$draft = Crypt::dec( $raw );
		if ( ! $draft || ( $draft['chain'] ?? '' ) !== $chain->id() || 2 !== (int) ( $draft['v'] ?? 0 ) ) {
			return null;
		}
		if ( (int) $draft['expires_at'] < time() || (int) $draft['created'] + (int) Config::get( 'cap', $chain ) < time() ) {
			self::delete( $chain, $sid, 'expired' );
			return null;
		}
		return self::normalize( $chain, $draft );
	}

	/**
	 * Moves the saved steps of a draft to the current steps of the chain, by the form that saved each step.
	 *
	 * Each saved step records its form (sig.f). After the steps of a chain were reordered or a step was inserted,
	 * the answers of a form are found under the step that shows this form now, so they are refilled and kept; a
	 * step whose form is no longer in the chain is removed. The field signature (sig.h) is not changed here, so a
	 * step whose required fields changed still counts as not saved (see has_step()).
	 *
	 * @param Chain $chain Chain.
	 * @param array $draft Draft as stored.
	 * @return array Draft keyed by the current step keys.
	 */
	public static function normalize( Chain $chain, array $draft ): array {
		$by_form = array();
		foreach ( $chain->steps() as $step ) {
			if ( ! isset( $by_form[ $step->form_id ] ) ) {
				$by_form[ $step->form_id ] = $step->key;
			}
		}
		$steps = array();
		$sigs  = array();
		foreach ( (array) ( $draft['steps'] ?? array() ) as $key => $data ) {
			$sig  = (array) ( $draft['sig'][ $key ] ?? array() );
			$form = (int) ( $sig['f'] ?? 0 );
			if ( ! isset( $by_form[ $form ] ) || ! is_array( $data ) ) {
				continue;
			}
			$target = $by_form[ $form ];
			if ( isset( $steps[ $target ] ) && $target !== (string) $key ) {
				// Two saved steps of one form: the one already under the current key of that form wins.
				continue;
			}
			$steps[ $target ] = $data;
			$sigs[ $target ]  = $sig;
		}
		$draft['steps'] = $steps;
		$draft['sig']   = $sigs;
		return $draft;
	}

	/**
	 * Tells whether a step is saved in the draft by the form that the step has now, with the same fields.
	 *
	 * The draft is already keyed by the current steps (see normalize()), so answers survive a reorder. A step saved
	 * before a required field was added, renamed or removed counts as not saved.
	 *
	 * @param Chain      $chain Chain.
	 * @param Step       $step  Step.
	 * @param array|null $draft Draft, or null.
	 * @return bool
	 */
	public static function has_step( Chain $chain, Step $step, ?array $draft ): bool {
		unset( $chain );
		if ( ! $draft || ! isset( $draft['steps'][ $step->key ] ) ) {
			return false;
		}
		$sig = (array) ( $draft['sig'][ $step->key ] ?? array() );
		return (int) ( $sig['f'] ?? 0 ) === $step->form_id && (string) ( $sig['h'] ?? '' ) === Chains::fingerprint( $step->form_id );
	}

	/**
	 * Tells whether the draft data of a step was saved by the form that the step has now (the fields may differ).
	 *
	 * @param Step       $step  Step.
	 * @param array|null $draft Draft, or null.
	 * @return bool
	 */
	public static function same_form( Step $step, ?array $draft ): bool {
		return $draft && isset( $draft['steps'][ $step->key ] ) && (int) ( $draft['sig'][ $step->key ]['f'] ?? 0 ) === $step->form_id;
	}

	/**
	 * Replaces one step completely; later steps stay unless a listener asked to drop them.
	 *
	 * @param Chain      $chain Chain.
	 * @param string     $sid   Token.
	 * @param Step       $step  Step being saved.
	 * @param array      $data  Field map of the step.
	 * @param array|null $cur   Current draft or null.
	 * @param string[]   $drop  Step keys to remove.
	 * @return array The new draft.
	 */
	public static function write_step( Chain $chain, string $sid, Step $step, array $data, ?array $cur, array $drop = array() ): array {
		$draft                        = $cur ? $cur : array(
			'v'       => 2,
			'chain'   => $chain->id(),
			'created' => time(),
			'rev'     => 0,
			'steps'   => array(),
			'sig'     => array(),
		);
		$draft['steps'][ $step->key ] = $data;
		// The form and the field signature that saved the step: a later change of the chain or of the form shows.
		$draft['sig'][ $step->key ] = array(
			'f' => $step->form_id,
			'h' => Chains::fingerprint( $step->form_id ),
		);
		foreach ( $drop as $key ) {
			if ( $key !== $step->key ) {
				unset( $draft['steps'][ $key ], $draft['sig'][ $key ] );
			}
		}
		$draft['rev']        = (int) $draft['rev'] + 1;
		$draft['expires_at'] = time() + (int) Config::get( 'ttl', $chain );
		// The row lives only as long as the draft can still be continued: the sliding lifetime, never past the cap.
		$left = (int) $draft['created'] + (int) Config::get( 'cap', $chain ) - time();
		set_transient( self::name( $chain, $sid ), Crypt::enc( $draft ), max( 60, min( (int) Config::get( 'ttl', $chain ), $left ) ) );
		return $draft;
	}

	/**
	 * Deletes one draft and fires fcms_draft_deleted.
	 *
	 * @param Chain  $chain  Chain.
	 * @param string $sid    Token.
	 * @param string $reason final_sent, start_over or expired.
	 * @return void
	 */
	public static function delete( Chain $chain, string $sid, string $reason ): void {
		delete_transient( self::name( $chain, $sid ) );
		/**
		 * Fires after a draft of a chain was deleted.
		 *
		 * @since 1.0.0
		 *
		 * @param Chain  $chain  Chain of the draft.
		 * @param string $reason final_sent, start_over or expired.
		 */
		do_action( 'fcms_draft_deleted', $chain, $reason );
	}

	/**
	 * Deletes expired drafts of one chain.
	 *
	 * Transients stored in a persistent object cache are not listed in the options table; they expire through the
	 * cache itself.
	 *
	 * @param Chain $chain Chain.
	 * @return int Number of drafts deleted.
	 */
	public static function cleanup( Chain $chain ): int {
		global $wpdb;
		$prefix = FCMS_PREFIX . $chain->id() . '_';
		$like   = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing transient names has no API; the result is used once by the hourly cleanup.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$count = 0;
		foreach ( (array) $names as $option ) {
			$name = substr( (string) $option, strlen( '_transient_' ) );
			$hash = substr( $name, strlen( $prefix ) );
			if ( ! preg_match( '/^[0-9a-f]{64}$/', $hash ) ) {
				continue;
			}
			$draft = Crypt::dec( (string) get_transient( $name ) );
			if ( ! $draft || 2 !== (int) ( $draft['v'] ?? 0 ) || (int) $draft['expires_at'] < time() || (int) $draft['created'] + (int) Config::get( 'cap', $chain ) < time() ) {
				delete_transient( $name );
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Runs cleanup() for every chain.
	 *
	 * @return int Total number of drafts deleted.
	 */
	public static function cleanup_all(): int {
		$total = 0;
		foreach ( Registry::get()->all() as $chain ) {
			$total += self::cleanup( $chain );
		}
		// Send locks left behind by a request that ended without sending, and old "sent" marks.
		$total += Lock::cleanup();
		return $total;
	}
}
