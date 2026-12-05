<?php
/**
 * FinalStep: merge, final check and draft deletion of the last form of a chain.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * The final step: merges the saved steps into the posted data, refuses a partial or forged draft, and deletes the
 * draft after the mail. The last form is a regular Contact Form 7 submission that sends its mail as usual.
 */
class FinalStep {

	/**
	 * Name of the send lock taken by the current request, or ''.
	 *
	 * @var string
	 */
	private static $held = '';

	/**
	 * Value of the send lock taken by the current request ("held:..."), or ''.
	 *
	 * @var string
	 */
	private static $held_value = '';

	/**
	 * Revision of the draft merged into the posted data of this request, or null when nothing was merged.
	 *
	 * @var int|null
	 */
	private static $merged_rev = null;

	/**
	 * Saved values of the earlier steps as they were chosen (before the pipes), by field name, for [_raw_field].
	 *
	 * @var array<string, mixed>
	 */
	private static $raw = array();

	/**
	 * Returns the chain, step and draft of the current final form, or null.
	 *
	 * @param int $form_id Form ID.
	 * @return array|null array( Chain, Step, ?array draft, string sid ), or null when the form is not the final step
	 *                    of a valid chain.
	 */
	private static function context( int $form_id ): ?array {
		$found = Registry::get()->chain_of_form( $form_id );
		if ( null === $found || ! $found[0]->is_valid() || ! $found[1]->final ) {
			return null;
		}
		$sid   = Session::sid( $found[0] );
		$draft = '' !== $sid ? TransientStore::read( $found[0], $sid ) : null;
		return array( $found[0], $found[1], $draft, $sid );
	}

	/**
	 * Writes the values of the saved steps over the posted data of the final form.
	 *
	 * The draft wins over anything the browser posts under the same names, and mail tags of fields that are not in
	 * the final form are filled from the draft.
	 *
	 * @param array $posted Contact Form 7 posted data.
	 * @return array
	 */
	public static function filter_posted_data( $posted ) {
		$form = class_exists( '\WPCF7_ContactForm' ) ? \WPCF7_ContactForm::get_current() : null;
		$ctx  = $form ? self::context( (int) $form->id() ) : null;
		if ( null === $ctx ) {
			return $posted;
		}
		list( $chain, $step, $draft ) = $ctx;
		$keys                         = array();
		foreach ( $chain->previous( $step ) as $earlier ) {
			$keys[] = $earlier->key;
		}
		/**
		 * Filters which saved steps are merged into the final submission, in order.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $keys  Step keys; default every non-final step in chain order.
		 * @param Chain    $chain Chain.
		 */
		$keys = (array) apply_filters( 'fcms_merge_steps', $keys, $chain );
		// Contact Form 7 keeps every posted key that does not start with "_". Only the final form's own fields are
		// taken from the request; the fields of earlier steps come from the saved draft only.
		$own = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			if ( '' !== $tag->name ) {
				$own[ $tag->name ] = true;
			}
		}
		$posted = array_intersect_key( (array) $posted, $own );

		$merged           = array();
		self::$merged_rev = null;
		self::$raw        = array();
		if ( $draft ) {
			self::$merged_rev = (int) $draft['rev'];
			foreach ( $keys as $key ) {
				$earlier = $chain->step_by_key( (string) $key );
				// Only steps saved by their current form with its current fields; the final check refuses the rest.
				if ( null === $earlier || ! TransientStore::has_step( $chain, $earlier, $draft ) ) {
					continue;
				}
				// load_form() keeps the final form as the current form of Contact Form 7. Making an earlier form current
				// would let its checks (such as an unticked consent box) run on the final submission.
				$source = Chains::load_form( $earlier->form_id );
				foreach ( (array) $draft['steps'][ $earlier->key ] as $name => $value ) {
					self::$raw[ $name ] = $value;
					// The draft keeps choices before their pipes; [field] gets the part after the pipe, as Contact
					// Form 7 does for the fields of the form that is sent.
					$value           = self::pipe( $source, (string) $name, $value );
					$posted[ $name ] = $value;
					$merged[ $name ] = $value;
				}
			}
		}
		/**
		 * Filters the posted data of the final form after the merge (extra mail keys).
		 *
		 * @since 1.0.0
		 *
		 * @param array $posted Posted data with the draft values.
		 * @param array $merged The merged draft values only.
		 * @param Chain $chain  Chain.
		 */
		$posted = (array) apply_filters( 'fcms_final_posted_data', $posted, $merged, $chain );
		/**
		 * Fires after the draft was merged into the final posted data.
		 *
		 * @since 1.0.0
		 *
		 * @param Chain $chain  Chain.
		 * @param array $merged The merged draft values.
		 */
		do_action( 'fcms_final_merged', $chain, $merged );
		return $posted;
	}

	/**
	 * Applies the pipes ("label|value") of a choice field of an earlier form to its saved value.
	 *
	 * @param \WPCF7_ContactForm|null $source Form of the earlier step, or null.
	 * @param string                  $name   Field name.
	 * @param mixed                   $value  Saved value (string or list).
	 * @return mixed
	 */
	private static function pipe( $source, string $name, $value ) {
		if ( ! defined( 'WPCF7_USE_PIPE' ) || ! WPCF7_USE_PIPE || ! $source instanceof \WPCF7_ContactForm ) {
			return $value;
		}
		$pipes = $source->get_pipes( $name );
		if ( ! $pipes instanceof \WPCF7_Pipes || $pipes->zero() ) {
			return $value;
		}
		$map = static function ( $v ) use ( $pipes ) {
			return $pipes->do_pipe( (string) $v );
		};
		return is_array( $value ) ? array_map( $map, $value ) : $map( $value );
	}

	/**
	 * Gives [_raw_field] of a field of an earlier step its saved value (before the pipes) in the final email.
	 *
	 * Contact Form 7 takes the value of a [_raw_...] mail tag from the request itself, where the fields of earlier
	 * steps are not sent (and a browser could send any value under their names).
	 *
	 * @param string|null    $replaced  Replacement computed by Contact Form 7.
	 * @param mixed          $submitted Submitted value (unused).
	 * @param bool           $html      True for an HTML email.
	 * @param \WPCF7_MailTag $mail_tag  Mail tag.
	 * @return string|null
	 */
	public static function raw_mail_tag( $replaced, $submitted, $html, $mail_tag ) {
		unset( $submitted );
		if ( ! self::$raw || ! $mail_tag instanceof \WPCF7_MailTag || ! $mail_tag->get_option( 'do_not_heat' ) ) {
			return $replaced;
		}
		$name = $mail_tag->field_name();
		if ( ! array_key_exists( $name, self::$raw ) ) {
			return $replaced;
		}
		$separator = ( method_exists( '\WPCF7_Mail', 'get_current_component_name' ) && 'body' === \WPCF7_Mail::get_current_component_name() )
			? wp_get_list_item_separator()
			: ', ';
		$value     = wpcf7_flat_join( self::$raw[ $name ], array( 'separator' => $separator ) );
		return $html ? wptexturize( esc_html( $value ) ) : $value;
	}

	/**
	 * Refuses the final submission when there is no draft, an earlier step is missing, or a listener rejects the
	 * merged values.
	 *
	 * @param \WPCF7_ContactForm $form  Submitted form.
	 * @param bool               $abort Set to true to abort the mail (by reference).
	 * @param \WPCF7_Submission  $sub   Current submission.
	 * @return void
	 */
	public static function on_before_send_mail( $form, &$abort, $sub ): void {
		$ctx = self::context( (int) $form->id() );
		if ( null === $ctx ) {
			return;
		}
		list( $chain, $step, $draft ) = $ctx;
		if ( ! $draft ) {
			$abort = true;
			Errors::reject( $sub, self::missing_code( $chain, (string) $ctx[3] ), $chain, array(), $step );
			return;
		}
		$all = array();
		foreach ( $chain->previous( $step ) as $earlier ) {
			if ( ! TransientStore::has_step( $chain, $earlier, $draft ) || ! self::required_filled( $earlier, (array) $draft['steps'][ $earlier->key ] ) ) {
				$abort = true;
				Errors::reject(
					$sub,
					'missing_step',
					$chain,
					array(
						'missing' => $earlier->key,
						'index'   => $earlier->index,
					),
					$step
				);
				return;
			}
			$all = array_merge( $all, (array) $draft['steps'][ $earlier->key ] );
		}
		/**
		 * Filters the final server-side check on the merged values of all earlier steps.
		 *
		 * @since 1.0.0
		 *
		 * @param array|null $fail  null to pass, or array( code, message ) to refuse.
		 * @param array      $draft Merged values of all earlier steps.
		 * @param Chain      $chain Chain.
		 */
		$fail = apply_filters( 'fcms_final_validate', null, $all, $chain );
		if ( is_array( $fail ) && $fail ) {
			$abort = true;
			Errors::reject( $sub, (string) ( $fail[0] ?? 'step_invalid' ), $chain, array(), $step, (string) ( $fail[1] ?? '' ) );
			return;
		}
		// One draft sends one email: parallel final submissions of the same draft are refused while one is sending,
		// and after it was sent.
		if ( ! self::lock( $chain, (string) $ctx[3] ) ) {
			$abort = true;
			Errors::reject( $sub, 'busy', $chain, array(), $step );
			return;
		}
		// The draft read before the lock may be gone (sent by another request) or changed (saved in another tab).
		$fresh = TransientStore::read_fresh( $chain, (string) $ctx[3] );
		$rev   = null !== self::$merged_rev ? self::$merged_rev : (int) $draft['rev'];
		if ( null === $fresh || (int) $fresh['rev'] !== $rev || (int) $draft['rev'] !== $rev ) {
			$abort = true;
			self::release_held();
			Errors::reject( $sub, null === $fresh ? self::missing_code( $chain, (string) $ctx[3] ) : 'rev_mismatch', $chain, array(), $step );
		}
	}

	/**
	 * Tells whether every required field of a step has a value in the saved data of that step.
	 *
	 * @param Step  $step Step.
	 * @param array $data Saved field map of the step.
	 * @return bool
	 */
	private static function required_filled( Step $step, array $data ): bool {
		foreach ( Chains::required_names( $step->form_id ) as $name ) {
			$value = $data[ $name ] ?? '';
			$value = is_array( $value ) ? implode( '', array_map( 'strval', $value ) ) : (string) $value;
			if ( '' === trim( $value ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Returns the error code for a missing draft: "already_sent" when this draft was already sent (its send lock holds
	 * a "sent" mark), so a late duplicate submission is told that the answers were sent instead of "expired".
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Visitor token.
	 * @return string
	 */
	private static function missing_code( Chain $chain, string $sid ): string {
		if ( '' === $sid ) {
			return 'no_draft';
		}
		$value = Lock::value( self::lock_name( $chain, $sid ) );
		return ( null !== $value && 0 === strpos( $value, 'sent:' ) ) ? 'already_sent' : 'no_draft';
	}

	/**
	 * Returns the option name of the send lock of a draft.
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Visitor token.
	 * @return string
	 */
	private static function lock_name( Chain $chain, string $sid ): string {
		return FCMS_PREFIX . 'lock_' . substr( hash( 'sha256', $chain->id() . '|' . $sid ), 0, 40 );
	}

	/**
	 * Takes the send lock of a draft (see Lock::acquire()).
	 *
	 * @param Chain  $chain Chain.
	 * @param string $sid   Visitor token.
	 * @return bool True when this request holds the lock.
	 */
	private static function lock( Chain $chain, string $sid ): bool {
		$name  = self::lock_name( $chain, $sid );
		$value = Lock::acquire( $name );
		if ( '' === $value ) {
			return false;
		}
		self::$held       = $name;
		self::$held_value = $value;
		return true;
	}

	/**
	 * Releases the send lock held by this request, only while it still has the value this request wrote.
	 *
	 * @return void
	 */
	private static function release_held(): void {
		if ( '' !== self::$held ) {
			Lock::release( self::$held, self::$held_value );
		}
		self::$held       = '';
		self::$held_value = '';
	}

	/**
	 * Releases the send lock taken by this request when the submission ended without sending, for example because
	 * another listener aborted it. A lock held by another request is never touched.
	 *
	 * @param \WPCF7_ContactForm $form   Contact form.
	 * @param array              $result Submission result.
	 * @return void
	 */
	public static function on_submit( $form, $result ): void {
		unset( $form );
		if ( 'mail_sent' !== (string) ( ( (array) $result )['status'] ?? '' ) ) {
			self::release_held();
		}
		self::$held       = '';
		self::$held_value = '';
		self::$merged_rev = null;
		self::$raw        = array();
	}

	/**
	 * Releases the send lock of this request after Contact Form 7 failed to send the email, so that the visitor can
	 * try again.
	 *
	 * @param \WPCF7_ContactForm $form Contact form.
	 * @return void
	 */
	public static function on_mail_failed( $form ): void {
		unset( $form );
		self::release_held();
	}

	/**
	 * Deletes the draft after the final mail was sent; after a failed mail the draft stays. The send lock is kept as
	 * "sent:<time>", so that a request that read the draft before the deletion cannot send it again.
	 *
	 * @param \WPCF7_ContactForm $form The form whose mail was sent.
	 * @return void
	 */
	public static function on_mail_sent( $form ): void {
		$ctx = self::context( (int) $form->id() );
		if ( null !== $ctx && '' !== $ctx[3] ) {
			TransientStore::delete( $ctx[0], $ctx[3], 'final_sent' );
		}
		if ( '' !== self::$held ) {
			Lock::swap( self::$held, self::$held_value, 'sent:' . time() );
			self::$held       = '';
			self::$held_value = '';
		}
	}

	/**
	 * Prints [fcms_all_steps]: every answer of every step of the chain, one "Label: value" line each, in step order,
	 * with an empty line between steps. Outside the final form of a valid chain it prints nothing.
	 *
	 * @param string|null    $output   Replacement computed so far.
	 * @param string         $name     Mail tag name.
	 * @param bool           $html     True for an HTML email.
	 * @param \WPCF7_MailTag $mail_tag Mail tag (unused).
	 * @return string|null
	 */
	public static function all_steps_mail_tag( $output, $name, $html = false, $mail_tag = null ) {
		unset( $mail_tag );
		if ( Chains::ALL_STEPS_TAG !== $name ) {
			return $output;
		}
		$form = class_exists( '\WPCF7_ContactForm' ) ? \WPCF7_ContactForm::get_current() : null;
		$sub  = class_exists( '\WPCF7_Submission' ) ? \WPCF7_Submission::get_instance() : null;
		if ( ! $form || ! $sub ) {
			return '';
		}
		$found = Registry::get()->chain_of_form( (int) $form->id() );
		if ( null === $found || ! $found[1]->final ) {
			return '';
		}
		$separator = ( method_exists( '\WPCF7_Mail', 'get_current_component_name' ) && 'body' === \WPCF7_Mail::get_current_component_name() )
			? wp_get_list_item_separator()
			: ', ';
		$blocks    = array();
		$seen      = array();
		$steps     = $found[0]->previous( $found[1] );
		$steps[]   = $found[1];
		foreach ( $steps as $step ) {
			$lines = array();
			foreach ( Chains::answer_fields( $step->form_id ) as $field => $label ) {
				if ( isset( $seen[ $field ] ) ) {
					continue;
				}
				$seen[ $field ] = true;
				$value          = wpcf7_flat_join( $sub->get_posted_data( $field ), array( 'separator' => $separator ) );
				$lines[]        = $html ? esc_html( $label ) . ': ' . wptexturize( esc_html( $value ) ) : $label . ': ' . $value;
			}
			if ( $lines ) {
				$blocks[] = implode( $html ? "<br>\n" : "\n", $lines );
			}
		}
		return implode( $html ? "<br>\n<br>\n" : "\n\n", $blocks );
	}

	/**
	 * Adds the field names of the earlier steps to the mail tags of the final form.
	 *
	 * The Mail tab of the final form then lists them, and the mail configuration check of Contact Form 7 knows them.
	 *
	 * @param array                   $mailtags Mail tag names of the form.
	 * @param mixed                   $options  Options of collect_mail_tags() (unused).
	 * @param \WPCF7_ContactForm|null $form     The form.
	 * @return array
	 */
	public static function collect_mail_tags( $mailtags, $options = null, $form = null ) {
		unset( $options );
		if ( ! is_object( $form ) || ! method_exists( $form, 'id' ) ) {
			return $mailtags;
		}
		$found = Registry::get()->chain_of_form( (int) $form->id() );
		if ( null === $found || ! $found[1]->final ) {
			return $mailtags;
		}
		$extra = array();
		foreach ( $found[0]->previous( $found[1] ) as $earlier ) {
			$extra = array_merge( $extra, Chains::field_names( $earlier->form_id ) );
		}
		$extra[] = Chains::ALL_STEPS_TAG;
		return array_values( array_unique( array_merge( (array) $mailtags, $extra ) ) );
	}
}
