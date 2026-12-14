<?php
/**
 * Chain: value object of one chain with its ordered steps and its validity.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * One chain: its id, its steps sorted by number, its settings and its validity errors.
 *
 * A chain whose definition is broken is marked invalid, and every submission of its forms is refused
 * (chain_invalid) instead of sending a mail by mistake.
 */
class Chain {

	/**
	 * Chain id (pattern ^[a-z][a-z0-9_]{0,31}$).
	 *
	 * @var string
	 */
	private $id;

	/**
	 * Steps sorted by number.
	 *
	 * @var Step[]
	 */
	private $steps = array();

	/**
	 * The whole definition.
	 *
	 * @var array
	 */
	private $def;

	/**
	 * Validity error codes, for example duplicate_step_number:2. Empty means valid.
	 *
	 * @var string[]
	 */
	private $errors = array();

	/**
	 * Builds a chain from one definition and checks the rules that belong to one chain.
	 *
	 * @param string $id  Chain id.
	 * @param array  $def Definition: 'steps' => list of array( 'form' => int, 'key' => ?string, 'number' => ?int,
	 *                    'final' => ?bool ), plus optional 'title', 'page_id', 'cookie' and setting overrides.
	 */
	public function __construct( string $id, array $def ) {
		$this->id  = $id;
		$this->def = $def;
		if ( ! preg_match( '/^[a-z][a-z0-9_]{0,31}$/', $id ) ) {
			$this->errors[] = 'bad_chain_id';
		}
		// A custom cookie name must be a plain token: it becomes part of a Set-Cookie header.
		if ( isset( $def['cookie'] ) && '' !== $def['cookie'] && ( ! is_string( $def['cookie'] ) || ! preg_match( '/^[A-Za-z0-9_]{1,64}$/', $def['cookie'] ) ) ) {
			$this->errors[] = 'bad_cookie';
		}
		$rows = array();
		$keys = array();
		$nums = array();
		$pos  = 0;
		foreach ( (array) ( $def['steps'] ?? array() ) as $raw ) {
			++$pos;
			$raw  = (array) $raw;
			$form = (int) ( $raw['form'] ?? 0 );
			$num  = isset( $raw['number'] ) ? (int) $raw['number'] : $pos;
			$key  = isset( $raw['key'] ) && '' !== $raw['key'] ? (string) $raw['key'] : 'S' . $num;
			if ( ! preg_match( '/^[A-Za-z][A-Za-z0-9_]{0,15}$/', $key ) ) {
				$this->errors[] = 'bad_step_key:' . $key;
			}
			if ( isset( $keys[ $key ] ) ) {
				$this->errors[] = 'duplicate_step_key:' . $key;
			}
			if ( isset( $nums[ $num ] ) || $num < 1 ) {
				$this->errors[] = 'duplicate_step_number:' . $num;
			}
			// A form in the trash (or in any state but published) counts as missing: the chain is locked as it is for a
			// deleted form.
			if ( $form <= 0 || 'wpcf7_contact_form' !== get_post_type( $form ) || 'publish' !== get_post_status( $form ) ) {
				$this->errors[] = 'missing_form:' . $form;
			}
			$keys[ $key ] = 1;
			$nums[ $num ] = 1;
			$rows[]       = array( new Step( $key, $form, $num ), ! empty( $raw['final'] ) );
		}
		usort( $rows, array( self::class, 'compare_rows' ) );
		$finals = array();
		foreach ( $rows as $i => $row ) {
			$row[0]->index = $i;
			$this->steps[] = $row[0];
			if ( $row[1] ) {
				$finals[] = $i;
			}
		}
		if ( count( $this->steps ) < 2 ) {
			$this->errors[] = 'fewer_than_two_steps';
		}
		if ( count( $finals ) > 1 ) {
			$this->errors[] = 'more_than_one_final';
		}
		if ( $finals && count( $this->steps ) - 1 !== $finals[0] ) {
			$this->errors[] = 'final_not_last';
		}
		if ( $this->steps ) {
			$this->steps[ count( $this->steps ) - 1 ]->final = true;
		}
	}

	/**
	 * Orders two step rows by step number (callback of usort).
	 *
	 * @param array $a Row array( Step, bool final ).
	 * @param array $b Row array( Step, bool final ).
	 * @return int Negative, zero or positive.
	 */
	public static function compare_rows( $a, $b ): int {
		return $a[0]->number <=> $b[0]->number;
	}

	/**
	 * Returns the chain id.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * Returns the title shown in the admin screens (the id when no title is set).
	 *
	 * @return string
	 */
	public function title(): string {
		return isset( $this->def['title'] ) && '' !== (string) $this->def['title'] ? (string) $this->def['title'] : $this->id;
	}

	/**
	 * Returns the id of the page that holds the chain shortcode, or 0.
	 *
	 * @return int
	 */
	public function page_id(): int {
		return (int) ( $this->def['page_id'] ?? 0 );
	}

	/**
	 * Returns the steps sorted by number.
	 *
	 * @return Step[]
	 */
	public function steps(): array {
		return $this->steps;
	}

	/**
	 * Finds the step of one Contact Form 7 form.
	 *
	 * @param int $form_id Numeric form ID.
	 * @return Step|null The step, or null when the form is not in this chain.
	 */
	public function step_by_form( int $form_id ): ?Step {
		foreach ( $this->steps as $step ) {
			if ( $step->form_id === $form_id ) {
				return $step;
			}
		}
		return null;
	}

	/**
	 * Finds a step by its storage key.
	 *
	 * @param string $key Step key.
	 * @return Step|null The step, or null when no step has this key.
	 */
	public function step_by_key( string $key ): ?Step {
		foreach ( $this->steps as $step ) {
			if ( $step->key === $key ) {
				return $step;
			}
		}
		return null;
	}

	/**
	 * Returns the steps before one step, in order.
	 *
	 * @param Step $step A step of this chain.
	 * @return Step[] Steps at positions 0 to index-1.
	 */
	public function previous( Step $step ): array {
		return array_slice( $this->steps, 0, $step->index );
	}

	/**
	 * Returns the final step (the last in order).
	 *
	 * @return Step|null The final step, or null for a chain without steps.
	 */
	public function final_step(): ?Step {
		return $this->steps ? $this->steps[ count( $this->steps ) - 1 ] : null;
	}

	/**
	 * Returns the cookie name of the chain; one cookie per chain keeps several chains in one browser apart.
	 *
	 * @return string
	 */
	public function cookie_name(): string {
		if ( ! empty( $this->def['cookie'] ) && is_string( $this->def['cookie'] ) && preg_match( '/^[A-Za-z0-9_]{1,64}$/', $this->def['cookie'] ) ) {
			return (string) $this->def['cookie'];
		}
		// On multisite, sites of one network can share a cookie path, so the site id keeps their cookies apart.
		return FCMS_PREFIX . ( is_multisite() ? get_current_blog_id() . '_' : '' ) . $this->id;
	}

	/**
	 * Returns one setting of the definition (a setting override such as 'strict_order').
	 *
	 * @param string $key Setting name.
	 * @return mixed|null The value, or null when the definition does not set it.
	 */
	public function setting( string $key ) {
		return array_key_exists( $key, $this->def ) ? $this->def[ $key ] : null;
	}

	/**
	 * Adds a validity error found outside the chain (for example the same form in two chains).
	 *
	 * @param string $code Error code with detail, for example form_in_two_chains:17.
	 * @return void
	 */
	public function add_error( string $code ): void {
		$this->errors[] = $code;
	}

	/**
	 * Returns the validity error codes.
	 *
	 * @return string[]
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Tells whether the chain is valid; an invalid chain is locked (no save, no mail).
	 *
	 * @return bool
	 */
	public function is_valid(): bool {
		return ! $this->errors;
	}
}
