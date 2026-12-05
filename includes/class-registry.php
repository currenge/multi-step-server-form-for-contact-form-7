<?php
/**
 * Registry: the chains of the site, read from one option and validated.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * All chains of the site, read only from the option FCMS_OPTION_CHAINS and validated.
 *
 * Membership, order and final step are decided in one place only: the chain definitions saved by the admin
 * screen or by the WP-CLI command.
 */
class Registry {

	/**
	 * Instance of this request.
	 *
	 * @var Registry|null
	 */
	private static $instance = null;

	/**
	 * Chains by id.
	 *
	 * @var Chain[]
	 */
	private $chains = array();

	/**
	 * Validity errors by chain id.
	 *
	 * @var array<string,string[]>
	 */
	private $errors = array();

	/**
	 * True when the option exists but is not a list of chain definitions.
	 *
	 * @var bool
	 */
	private $option_invalid = false;

	/**
	 * Returns the registry of this request, building it on first use.
	 *
	 * @return Registry
	 */
	public static function get(): Registry {
		if ( null === self::$instance ) {
			self::$instance = new Registry();
			self::$instance->build();
		}
		return self::$instance;
	}

	/**
	 * Forgets the instance of this request, so the next get() reads the option again.
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$instance = null;
	}

	/**
	 * Returns the raw chain definitions stored in the option.
	 *
	 * @return array List of definitions; an empty list when the option is missing or broken.
	 */
	public static function definitions(): array {
		$defs = get_option( FCMS_OPTION_CHAINS, array() );
		return is_array( $defs ) ? array_values( $defs ) : array();
	}

	/**
	 * Reads the option and builds the chains.
	 *
	 * @return void
	 */
	private function build(): void {
		$defs = get_option( FCMS_OPTION_CHAINS, array() );
		if ( ! is_array( $defs ) ) {
			$this->option_invalid = true;
			$defs                 = array();
		}
		$forms = array();
		foreach ( $defs as $def ) {
			if ( ! is_array( $def ) || ! isset( $def['id'] ) || ! is_array( $def['steps'] ?? null ) ) {
				$this->option_invalid = true;
				continue;
			}
			$id = (string) $def['id'];
			if ( isset( $this->chains[ $id ] ) ) {
				$this->chains[ $id ]->add_error( 'duplicate_chain_id' );
				continue;
			}
			$chain               = new Chain( $id, $def );
			$this->chains[ $id ] = $chain;
			foreach ( $chain->steps() as $step ) {
				$forms[ $step->form_id ][] = $id;
			}
		}
		foreach ( $forms as $form_id => $ids ) {
			if ( count( $ids ) > 1 ) {
				foreach ( array_unique( $ids ) as $id ) {
					$this->chains[ $id ]->add_error( 'form_in_two_chains:' . $form_id );
				}
			}
		}
		foreach ( $this->chains as $id => $chain ) {
			if ( ! $chain->is_valid() ) {
				$this->errors[ $id ] = $chain->errors();
			}
		}
		/**
		 * Fires after the registry was built from the option and validated.
		 *
		 * @since 1.0.0
		 *
		 * @param Registry $registry The registry of this request.
		 */
		do_action( 'fcms_registry_loaded', $this );
	}

	/**
	 * Finds the chain and the step that a Contact Form 7 form belongs to.
	 *
	 * @param int $form_id Numeric form ID (decided on the server, never taken from a client field).
	 * @return array{0: Chain, 1: Step}|null The chain and the step, or null when the form is in no chain. A form of
	 *                                       an invalid chain returns its chain with Chain::is_valid() false.
	 */
	public function chain_of_form( int $form_id ): ?array {
		foreach ( $this->chains as $chain ) {
			$step = $chain->step_by_form( $form_id );
			if ( null !== $step ) {
				return array( $chain, $step );
			}
		}
		return null;
	}

	/**
	 * Returns all chains, valid or not.
	 *
	 * @return Chain[]
	 */
	public function all(): array {
		return $this->chains;
	}

	/**
	 * Returns one chain by id.
	 *
	 * @param string $id Chain id.
	 * @return Chain|null
	 */
	public function chain( string $id ): ?Chain {
		return $this->chains[ $id ] ?? null;
	}

	/**
	 * Returns the validity errors of the invalid chains.
	 *
	 * @return array<string,string[]> Chain id => error codes.
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Tells whether the option holds something that is not a list of chain definitions.
	 *
	 * @return bool
	 */
	public function option_invalid(): bool {
		return $this->option_invalid;
	}
}
