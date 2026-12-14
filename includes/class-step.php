<?php
/**
 * Step: value object of one step of a chain.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * One step of a chain: one Contact Form 7 form, its storage key, its number and its place in the order.
 *
 * The draft stores data by step key (S1, S2 ... by position), together with the id and the field signature of the
 * form that saved it. When a draft is read, its steps are moved to the keys that their forms have now, so a reorder
 * or an inserted step keeps the answers of the other forms, and a removed form's answers are dropped. After a
 * required field was added, renamed or removed, the step of that form counts as not saved, so the visitor fills it
 * in again.
 */
class Step {

	/**
	 * Storage key of the step in the draft (pattern ^[A-Za-z][A-Za-z0-9_]{0,15}$, default S<number>).
	 *
	 * @var string
	 */
	public $key;

	/**
	 * Numeric Contact Form 7 form ID of the step.
	 *
	 * @var int
	 */
	public $form_id;

	/**
	 * Step number; sets the order and is unique in the chain.
	 *
	 * @var int
	 */
	public $number;

	/**
	 * Zero-based position after sorting by number.
	 *
	 * @var int
	 */
	public $index = 0;

	/**
	 * True for the final step (the only one that sends mail and merges the draft).
	 *
	 * @var bool
	 */
	public $final = false;

	/**
	 * Builds a step value.
	 *
	 * @param string $key     Storage key of the step.
	 * @param int    $form_id Numeric Contact Form 7 form ID.
	 * @param int    $number  Step number.
	 */
	public function __construct( string $key, int $form_id, int $number ) {
		$this->key     = $key;
		$this->form_id = $form_id;
		$this->number  = $number;
	}
}
