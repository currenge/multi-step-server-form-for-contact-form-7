<?php
/**
 * Refill: server-side refill of a drawn form from the draft.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Writes the saved values of a step into the HTML of its form when the form is drawn.
 *
 * The values live in the HTML itself, so a form reset keeps them and a reload or a step back shows what the visitor
 * already typed.
 */
class Refill {

	/**
	 * Draft per chain id, read once per request.
	 *
	 * @var array<string, array|null>
	 */
	private static $cache = array();

	/**
	 * Returns the draft of one chain for the current visitor, read once per request.
	 *
	 * @param Chain $chain Chain.
	 * @return array|null Draft, or null.
	 */
	public static function draft_for( Chain $chain ): ?array {
		$id = $chain->id();
		if ( ! array_key_exists( $id, self::$cache ) ) {
			$sid                = Session::sid( $chain );
			self::$cache[ $id ] = '' !== $sid ? TransientStore::read( $chain, $sid ) : null;
		}
		return self::$cache[ $id ];
	}

	/**
	 * Clears the request cache of the drafts after a save or a deletion in the same request.
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * Tells whether a tag option is not a placeholder option (callback of array_filter).
	 *
	 * @param mixed $o Option.
	 * @return bool True when the option is kept.
	 */
	public static function is_not_placeholder( $o ): bool {
		return ! preg_match( '/^(placeholder|watermark)$/', (string) $o );
	}

	/**
	 * Tells whether a tag option is not a default: option (callback of array_filter).
	 *
	 * @param mixed $o Option.
	 * @return bool True when the option is kept.
	 */
	public static function is_not_default( $o ): bool {
		return 0 !== strpos( (string) $o, 'default:' );
	}

	/**
	 * Puts the saved value of one tag into the scanned tag (values[0], or the option default:N for choices).
	 *
	 * @param array $tag     Scanned form tag array.
	 * @param bool  $replace True when the form is being drawn.
	 * @return array
	 */
	public static function filter_form_tag( $tag, $replace = true ) {
		if ( ! $replace || ! is_array( $tag ) || empty( $tag['name'] ) || ! class_exists( '\WPCF7_ContactForm' ) ) {
			return $tag;
		}
		$form = \WPCF7_ContactForm::get_current();
		if ( ! $form ) {
			return $tag;
		}
		$found = Registry::get()->chain_of_form( (int) $form->id() );
		if ( null === $found || ! $found[0]->is_valid() ) {
			return $tag;
		}
		list( $chain, $step ) = $found;
		$draft                = self::draft_for( $chain );
		$name                 = (string) $tag['name'];
		// Only data saved by this same form is refilled (the draft is keyed by the current steps; see normalize()).
		if ( ! TransientStore::same_form( $step, $draft ) || ! array_key_exists( $name, (array) $draft['steps'][ $step->key ] ) ) {
			return $tag;
		}
		$value = $draft['steps'][ $step->key ][ $name ];
		/**
		 * Filters the value used to refill one tag; null skips the tag.
		 *
		 * @since 1.0.0
		 *
		 * @param mixed          $value Saved value (string or list).
		 * @param \WPCF7_FormTag $tag   Tag object of the scanned tag.
		 * @param Chain          $chain Chain.
		 * @param Step           $step  Step of the form.
		 */
		$value = apply_filters( 'fcms_refill_value', $value, new \WPCF7_FormTag( $tag ), $chain, $step );
		if ( null === $value ) {
			return $tag;
		}
		$base = (string) ( $tag['basetype'] ?? '' );
		if ( in_array( $base, array( 'text', 'email', 'tel', 'url', 'hidden', 'textarea', 'number', 'range', 'date' ), true ) ) {
			$tag['values'] = array( is_array( $value ) ? (string) reset( $value ) : (string) $value );
			// A placeholder option would turn values[0] into the placeholder text, so it is removed.
			$tag['options'] = array_values( array_filter( (array) $tag['options'], array( self::class, 'is_not_placeholder' ) ) );
		} elseif ( 'acceptance' === $base ) {
			$on             = '' !== trim( implode( '', array_map( 'strval', (array) $value ) ) );
			$tag['options'] = array_values( array_filter( (array) $tag['options'], array( self::class, 'is_not_default' ) ) );
			if ( $on ) {
				$tag['options'][] = 'default:on';
			}
		} elseif ( in_array( $base, array( 'select', 'radio', 'checkbox' ), true ) ) {
			// values holds the parts before the pipes ("label|value"); the draft keeps those parts too. Drafts saved by
			// an older version hold the parts after the pipes, which are matched as a fallback.
			$vals   = array_map( 'strval', array_values( (array) $tag['values'] ) );
			$afters = ( isset( $tag['pipes'] ) && $tag['pipes'] instanceof \WPCF7_Pipes ) ? array_map( 'strval', $tag['pipes']->collect_afters() ) : array();
			$idx    = array();
			foreach ( (array) $value as $v ) {
				$i = array_search( (string) $v, $vals, true );
				if ( false === $i && $afters ) {
					$i = array_search( (string) $v, $afters, true );
				}
				if ( false !== $i ) {
					$idx[] = $i + 1;
				}
			}
			$tag['options'] = array_values( array_filter( (array) $tag['options'], array( self::class, 'is_not_default' ) ) );
			if ( $idx ) {
				$tag['options'][] = 'default:' . implode( '_', $idx );
			}
		}
		return $tag;
	}
}
