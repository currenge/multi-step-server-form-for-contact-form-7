<?php
/**
 * Frontend: data attributes, the revision field and the page script of chain forms.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Marks the forms of a chain in the HTML and loads the page script only where such a form was drawn.
 *
 * Forms in no chain get no attribute, and pages without a chain form get no script.
 */
class Frontend {

	/**
	 * Chains whose forms were drawn on this page, by chain id.
	 *
	 * @var array<string, bool>
	 */
	private static $drawn = array();

	/**
	 * Returns the chain and step of the form being drawn, or null.
	 *
	 * @return array|null array( Chain, Step ), or null for a form in no chain or of an invalid chain.
	 */
	private static function current(): ?array {
		if ( ! class_exists( '\WPCF7_ContactForm' ) ) {
			return null;
		}
		$form = \WPCF7_ContactForm::get_current();
		if ( ! $form ) {
			return null;
		}
		$found = Registry::get()->chain_of_form( (int) $form->id() );
		return ( null !== $found && $found[0]->is_valid() ) ? $found : null;
	}

	/**
	 * Adds data-fcms-chain, data-fcms-step, data-fcms-index, data-fcms-total and data-fcms-final to the form.
	 *
	 * @param array $atts Attributes.
	 * @return array
	 */
	public static function form_atts( $atts ) {
		$found = self::current();
		if ( null === $found ) {
			return $atts;
		}
		list( $chain, $step )        = $found;
		self::$drawn[ $chain->id() ] = true;
		$atts                        = (array) $atts;
		$atts['data-fcms-chain']     = $chain->id();
		$atts['data-fcms-step']      = $step->key;
		$atts['data-fcms-index']     = (string) $step->index;
		$atts['data-fcms-total']     = (string) count( $chain->steps() );
		$atts['data-fcms-final']     = $step->final ? '1' : '0';
		return $atts;
	}

	/**
	 * Adds the hidden field _fcms_rev with the current revision of the visitor's draft (empty without a draft).
	 *
	 * @param array $fields Hidden fields.
	 * @return array
	 */
	public static function hidden_fields( $fields ) {
		$found = self::current();
		if ( null === $found ) {
			return $fields;
		}
		$draft               = Refill::draft_for( $found[0] );
		$fields              = (array) $fields;
		$fields['_fcms_rev'] = $draft ? (string) (int) $draft['rev'] : '';
		return $fields;
	}

	/**
	 * Marks a chain as drawn on this page (used by the shortcode).
	 *
	 * @param string $chain_id Chain id.
	 * @return void
	 */
	public static function mark_drawn( string $chain_id ): void {
		self::$drawn[ $chain_id ] = true;
	}

	/**
	 * Loads the page script in the footer, only when a form of a chain was drawn on this page.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( ! self::$drawn || ! wp_script_is( 'fcms-frontend', 'registered' ) ) {
			return;
		}
		$keys = array();
		foreach ( array_keys( self::$drawn ) as $id ) {
			$keys[ $id ] = Errors::response_key( Registry::get()->chain( (string) $id ) );
		}
		wp_enqueue_script( 'fcms-frontend' );
		$config = array(
			'keys' => $keys,
			'i18n' => array(
				'leave' => __( 'Your changes on this step are not saved yet. Go back anyway?', 'multi-step-server-form-for-contact-form-7' ),
			),
		);
		wp_add_inline_script( 'fcms-frontend', 'window.fcmsConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
