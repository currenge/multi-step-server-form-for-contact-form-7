<?php
/**
 * Lock: atomic option rows for the send lock of a draft and for the stored key.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Atomic rows in the options table.
 *
 * The column option_name is unique, so "INSERT IGNORE" creates a row in exactly one request when many requests try
 * at the same time. add_option() cannot be used for this: it writes with "ON DUPLICATE KEY UPDATE" and reports
 * success to every request. A lock row holds "held:<time>" while a request is sending and "sent:<time>" after the
 * email was sent. The rows are read straight from the database, never from the object cache.
 */
class Lock {

	/**
	 * Age in seconds after which a "held:" lock is treated as left over from a request that stopped.
	 *
	 * 900 seconds (15 minutes) is longer than any normal send, including a slow SMTP server that waits for its
	 * 300-second timeout, so a send that is still running is never taken over by a second request. The hourly
	 * cleanup uses the same age.
	 */
	const STALE = 900;

	/**
	 * Creates an option row only when no row with this name exists. Atomic in the database.
	 *
	 * @param string $name  Option name.
	 * @param string $value Option value (stored as given).
	 * @return bool True when this request created the row.
	 */
	public static function insert( string $name, string $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An atomic insert has no API; the cache is cleared below.
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $name, $value ) );
		$won = 1 === (int) $wpdb->rows_affected;
		self::flush( $name );
		return $won;
	}

	/**
	 * Reads the value of an option row from the database, without the object cache.
	 *
	 * @param string $name Option name.
	 * @return string|null Value, or null when there is no row.
	 */
	public static function value( string $name ): ?string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A lock must be read from the database, never from a cache.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
		// get_row(), not get_var(): get_var() gives null for an empty value, which must not look like a missing row.
		return is_object( $row ) ? (string) $row->option_value : null;
	}

	/**
	 * Replaces the value of a row only when it still has the expected value (compare and swap).
	 *
	 * @param string $name  Option name.
	 * @param string $old   Expected current value.
	 * @param string $value New value.
	 * @return bool True when this request changed the row.
	 */
	public static function swap( string $name, string $old, string $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A compare and swap has no API; the cache is cleared below.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $name, $old ) );
		$won = 1 === (int) $wpdb->rows_affected;
		self::flush( $name );
		return $won;
	}

	/**
	 * Deletes a row only when it still has the expected value, so that a lock taken over by another request stays.
	 *
	 * @param string $name  Option name.
	 * @param string $value Expected current value.
	 * @return bool True when the row was deleted.
	 */
	public static function release( string $name, string $value ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A conditional delete has no API; the cache is cleared below.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $value ) );
		$done = 1 === (int) $wpdb->rows_affected;
		self::flush( $name );
		return $done;
	}

	/**
	 * Takes a send lock: creates it as "held:<time>", or takes over a "held:" lock older than STALE seconds.
	 * A "sent:" lock is never taken over.
	 *
	 * @param string $name Option name of the lock.
	 * @return string The value now held by this request, or '' when the lock is taken by another request.
	 */
	public static function acquire( string $name ): string {
		// A random part makes the value unique, so that a request releases only the lock that it took itself.
		$mine = 'held:' . time() . ':' . bin2hex( random_bytes( 4 ) );
		if ( self::insert( $name, $mine ) ) {
			return $mine;
		}
		$current = self::value( $name );
		if ( null === $current || ! self::is_stale( $current ) ) {
			return '';
		}
		// Only one request can replace the old value it read; the others find the new value and lose.
		return self::swap( $name, $current, $mine ) ? $mine : '';
	}

	/**
	 * Tells whether a lock value is a "held:" lock older than STALE seconds. A value from version 1.0.0 (a bare time)
	 * counts as "held:".
	 *
	 * @param string $value Lock value.
	 * @return bool
	 */
	public static function is_stale( string $value ): bool {
		if ( 0 === strpos( $value, 'sent:' ) ) {
			return false;
		}
		return time() - self::since( $value ) > self::STALE;
	}

	/**
	 * Returns the time stored in a lock value.
	 *
	 * @param string $value Lock value ("held:<time>:<random>", "sent:<time>" or a bare time).
	 * @return int Unix time, or 0.
	 */
	public static function since( string $value ): int {
		$parts = explode( ':', $value );
		$time  = ctype_digit( $parts[0] ) ? $parts[0] : ( $parts[1] ?? '' );
		return ctype_digit( (string) $time ) ? (int) $time : 0;
	}

	/**
	 * Deletes the lock rows that are no longer needed: "held:" older than STALE seconds and "sent:" older than the
	 * longest life of a draft (FCMS_CAP).
	 *
	 * @return int Number of rows deleted.
	 */
	public static function cleanup(): int {
		global $wpdb;
		$like = $wpdb->esc_like( FCMS_PREFIX . 'lock_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing lock rows has no API; used once by the hourly cleanup.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) );
		$count = 0;
		foreach ( (array) $rows as $row ) {
			$value = (string) $row->option_value;
			$sent  = 0 === strpos( $value, 'sent:' );
			$old   = $sent ? time() - self::since( $value ) > (int) FCMS_CAP : self::is_stale( $value );
			if ( $old && self::release( (string) $row->option_name, $value ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Clears the object cache of one option after a direct database write.
	 *
	 * @param string $name Option name.
	 * @return void
	 */
	public static function flush( string $name ): void {
		wp_cache_delete( $name, 'options' );
		$missing = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
		$all = wp_cache_get( 'alloptions', 'options' );
		if ( is_array( $all ) && isset( $all[ $name ] ) ) {
			unset( $all[ $name ] );
			wp_cache_set( 'alloptions', $all, 'options' );
		}
	}
}
