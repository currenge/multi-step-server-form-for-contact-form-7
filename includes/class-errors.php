<?php
/**
 * Errors: codes, messages, rejection, and the chain feedback in the Contact Form 7 answer.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * One rejection path for interim and final steps, and one place that writes the chain feedback.
 *
 * Every refusal has a defined code and message, never a silent failure or a mail.
 */
class Errors {

	/**
	 * Chain feedback of the current request (saved, error, chain, index, next_index, rev ...).
	 *
	 * @var array|null
	 */
	private static $feedback = null;

	/**
	 * Chain of the current feedback.
	 *
	 * @var Chain|null
	 */
	private static $chain = null;

	/**
	 * Message and form id of the refusal of the current request, for a page drawn in the same response.
	 *
	 * @var array|null array( 'text' => string, 'form' => int ).
	 */
	private static $refusal = null;

	/**
	 * Returns the visitor message of one code.
	 *
	 * @param string $code  Error code, or 'saved' for the success text of an interim step.
	 * @param Chain  $chain Chain.
	 * @return string
	 */
	public static function message( string $code, Chain $chain ): string {
		$texts = array(
			'saved'             => __( 'This step was saved.', 'multi-step-server-form-for-contact-form-7' ),
			'chain_invalid'     => __( 'This form is not set up correctly. Please contact the site administrator.', 'multi-step-server-form-for-contact-form-7' ),
			'rev_mismatch'      => __( 'Your answers were changed in another browser tab. Please reload the page.', 'multi-step-server-form-for-contact-form-7' ),
			'step_out_of_order' => __( 'A step cannot be skipped. Please complete the previous step first.', 'multi-step-server-form-for-contact-form-7' ),
			'too_large'         => __( 'This step is too large to be saved.', 'multi-step-server-form-for-contact-form-7' ),
			'missing_step'      => __( 'A previous step is missing. Please go back and complete it.', 'multi-step-server-form-for-contact-form-7' ),
			'no_draft'          => __( 'Your saved answers were not found or have expired. Please start again from the first step.', 'multi-step-server-form-for-contact-form-7' ),
			'step_invalid'      => __( 'This step is not valid.', 'multi-step-server-form-for-contact-form-7' ),
			'already_sent'      => __( 'Your answers were already sent. Thank you.', 'multi-step-server-form-for-contact-form-7' ),
			'busy'              => __( 'This form is already being sent. Please wait a moment.', 'multi-step-server-form-for-contact-form-7' ),
			'too_many'          => __( 'Too many forms were started from your connection. Please try again in a few minutes.', 'multi-step-server-form-for-contact-form-7' ),
		);
		/**
		 * Filters the visitor message of one error code.
		 *
		 * @since 1.0.0
		 *
		 * @param string $msg   Default message.
		 * @param string $code  Error code, or 'saved'.
		 * @param Chain  $chain Chain of the submission.
		 */
		return (string) apply_filters( 'fcms_error_message', $texts[ $code ] ?? $code, $code, $chain );
	}

	/**
	 * Rejects a submission: sets the message and the feedback, logs the code and fires fcms_step_rejected.
	 *
	 * The caller has already set $abort = true, so Contact Form 7 reports "aborted" and sends no mail.
	 *
	 * @param \WPCF7_Submission $sub   Current submission.
	 * @param string            $code  Error code.
	 * @param Chain             $chain Chain.
	 * @param array             $extra Extra feedback keys (for example 'missing' => step key).
	 * @param Step|null         $step  Step of the submitted form, or null.
	 * @param string|null       $text  Message from a listener; null uses message( $code ).
	 * @return void
	 */
	public static function reject( $sub, string $code, Chain $chain, array $extra = array(), ?Step $step = null, ?string $text = null ): void {
		$message = ( null !== $text && '' !== $text ) ? $text : self::message( $code, $chain );
		$sub->set_response( $message );
		$form          = method_exists( $sub, 'get_contact_form' ) ? $sub->get_contact_form() : null;
		self::$refusal = array(
			'text' => $message,
			'form' => $form ? (int) $form->id() : ( $step ? $step->form_id : 0 ),
		);
		self::set_feedback(
			array_merge(
				array(
					'saved' => false,
					'error' => $code,
					'chain' => $chain->id(),
				),
				$extra
			),
			$chain
		);
		self::log( $code, $chain );
		/**
		 * Fires on every rejected interim or final submission.
		 *
		 * @since 1.0.0
		 *
		 * @param Chain     $chain Chain of the submission.
		 * @param Step|null $step  Step of the submitted form, or null.
		 * @param string    $code  Error code.
		 */
		do_action( 'fcms_step_rejected', $chain, $step, $code );
	}

	/**
	 * Returns the refusal message of the current request for a chain page drawn in the same response, when the form
	 * that was refused is not the form drawn now.
	 *
	 * Without JavaScript the browser posts a step to the page itself. When the step is refused (for example because
	 * the saved answers expired), the page may draw another step, and Contact Form 7 shows its message only inside
	 * the form that was posted; the chain shows the message itself so that the refusal is never silent.
	 *
	 * @param Chain $chain   Chain being drawn.
	 * @param int   $form_id Form id of the step being drawn.
	 * @return string Message, or '' when there is nothing to show.
	 */
	public static function refusal_for( Chain $chain, int $form_id ): string {
		if ( null === self::$refusal || null === self::$chain || self::$chain->id() !== $chain->id() ) {
			return '';
		}
		if ( wp_is_serving_rest_request() || wp_doing_ajax() || (int) self::$refusal['form'] === $form_id ) {
			return '';
		}
		return (string) self::$refusal['text'];
	}

	/**
	 * Stores the chain feedback of the current request.
	 *
	 * @param array $feedback Feedback keys.
	 * @param Chain $chain    Chain.
	 * @return void
	 */
	public static function set_feedback( array $feedback, Chain $chain ): void {
		self::$feedback = $feedback;
		self::$chain    = $chain;
	}

	/**
	 * Writes one error code to the PHP error log when FCMS_DEBUG is on. Values typed by a visitor are never logged.
	 *
	 * @param string     $code   Error code.
	 * @param Chain|null $chain  Chain, or null.
	 * @param string     $detail Codes and form IDs, comma separated; empty for none.
	 * @return void
	 */
	public static function log( string $code, ?Chain $chain, string $detail = '' ): void {
		if ( FCMS_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Only when FCMS_DEBUG is on; codes only.
			error_log( 'multi-step-server-form ' . $code . ' chain=' . ( $chain ? $chain->id() : '-' ) . ( '' !== $detail ? ' detail=' . $detail : '' ) );
		}
	}

	/**
	 * Adds the chain feedback to the Contact Form 7 REST answer.
	 *
	 * @param array $response Contact Form 7 answer array.
	 * @param array $result   Contact Form 7 submission result (unused).
	 * @return array
	 */
	public static function feedback_response( $response, $result = array() ) {
		unset( $result );
		if ( null === self::$feedback || ! is_array( $response ) ) {
			return $response;
		}
		$response[ self::response_key( self::$chain ) ] = self::$feedback;
		return $response;
	}

	/**
	 * Returns the key of the chain feedback in the Contact Form 7 answer.
	 *
	 * @param Chain|null $chain Chain of the feedback.
	 * @return string
	 */
	public static function response_key( ?Chain $chain ): string {
		/**
		 * Filters the key of the chain feedback in the Contact Form 7 REST answer.
		 *
		 * @since 1.0.0
		 *
		 * @param string     $key   Default FCMS_RESPONSE_KEY.
		 * @param Chain|null $chain Chain of the feedback.
		 */
		return (string) apply_filters( 'fcms_response_key', FCMS_RESPONSE_KEY, $chain );
	}
}
