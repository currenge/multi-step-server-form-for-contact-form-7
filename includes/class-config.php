<?php
/**
 * Config: reads a setting of a chain, with a per-chain override.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Maps a setting name to its value: the override in the chain definition first, then the site-wide constant.
 */
class Config {

	/**
	 * Returns the settings that a chain definition may override, with their constants.
	 *
	 * @return array<string,string> Setting name => constant name.
	 */
	private static function constants(): array {
		return array(
			'ttl'          => 'FCMS_TTL',
			'cap'          => 'FCMS_CAP',
			'max_body'     => 'FCMS_MAX_BODY',
			'rev_check'    => 'FCMS_REV_CHECK',
			'strict_order' => 'FCMS_STRICT_ORDER',
		);
	}

	/**
	 * Returns the value of one setting for one chain.
	 *
	 * @param string     $key   One of ttl, cap, max_body, rev_check, strict_order.
	 * @param Chain|null $chain Chain whose override applies, or null for the constant only.
	 * @return mixed The value (int or bool), or null for an unknown key.
	 */
	public static function get( string $key, ?Chain $chain = null ) {
		if ( null !== $chain && null !== $chain->setting( $key ) ) {
			return $chain->setting( $key );
		}
		$map = self::constants();
		return isset( $map[ $key ] ) ? constant( $map[ $key ] ) : null;
	}
}
