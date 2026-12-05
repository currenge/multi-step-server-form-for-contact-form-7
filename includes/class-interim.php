<?php
/**
 * Interim: submission of every step except the last.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Saves an interim step on the server and aborts its mail.
 *
 * The visitor moves between the forms of a chain without a mail and without a reset of the form (the Contact Form 7
 * status "aborted" does not reset the browser form).
 */
class Interim {

	/**
	 * Chain and next step number to move to after a step was saved by a submission without JavaScript, or null.
	 *
	 * @var array|null array( Chain, int ).
	 */
	private static $next = null;

	/**
	 * Runs the interim flow for a submitted form of a chain.
	 *
	 * For a form of an invalid chain the submission is refused, the final form included. For an interim form the
	 * revision, the order, the listener rules and the size are checked, only the fields of this form are saved, and
	 * the answer tells the page that the step was saved. The final form of a valid chain and forms in no chain are
	 * not touched here.
	 *
	 * @param \WPCF7_ContactForm $form  Submitted form.
	 * @param bool               $abort Set to true to abort the mail (passed by reference by Contact Form 7).
	 * @param \WPCF7_Submission  $sub   Current submission.
	 * @return void
	 */
	public static function on_before_send_mail( $form, &$abort, $sub ): void {
		$found = Registry::get()->chain_of_form( (int) $form->id() );
		if ( null === $found ) {
			return;
		}
		list( $chain, $step ) = $found;
		if ( ! $chain->is_valid() ) {
			// Safe lock: no save and no mail for any form of an invalid chain. The details are for administrators only.
			$abort = true;
			Errors::log( 'chain_invalid', $chain, implode( ',', $chain->errors() ) );
			Errors::reject( $sub, 'chain_invalid', $chain, array(), $step );
			return;
		}
		if ( $step->final ) {
			return;
		}
		$abort  = true;
		$sid    = Session::sid( $chain );
		$cookie = '' !== $sid;
		$draft  = $cookie ? TransientStore::read( $chain, $sid ) : null;
		if ( null === $draft ) {
			// An unknown token is never adopted; a new one is sent only after a successful save.
			$sid = Session::issue();
		}
		$code = Guard::rev( $chain, $draft );
		if ( null !== $code ) {
			// No revision in the answer: the page must reload to get the current answers, not overwrite them.
			Errors::reject( $sub, $code, $chain, array(), $step );
			return;
		}
		$code = Guard::order( $chain, $step, $draft );
		if ( null !== $code && null === $draft && $cookie ) {
			// The browser had a draft that expired or was removed: tell the visitor to start again, not that a step
			// was skipped.
			Errors::reject( $sub, 'no_draft', $chain, array(), $step );
			return;
		}
		if ( null !== $code ) {
			Errors::reject(
				$sub,
				$code,
				$chain,
				array(
					'step'  => $step->key,
					'index' => $step->index,
				),
				$step
			);
			return;
		}
		$names = array();
		$piped = array();
		foreach ( $form->scan_form_tags() as $tag ) {
			// Uploaded files are never kept between steps (the health check warns about a file field before the last
			// step), so a file field is not part of the saved step.
			if ( '' === $tag->name || 'submit' === $tag->basetype || 'file' === $tag->basetype ) {
				continue;
			}
			$names[ $tag->name ] = true;
			if ( $tag->pipes instanceof \WPCF7_Pipes && ! $tag->pipes->zero() ) {
				$piped[ $tag->name ] = $tag->pipes;
			}
		}
		// Contact Form 7 accepts every posted key that does not start with "_", so only this form's tags are kept.
		$data = array_intersect_key( (array) $sub->get_posted_data(), $names );
		foreach ( $piped as $name => $pipes ) {
			if ( isset( $data[ $name ] ) ) {
				$data[ $name ] = self::unpipe( $name, $data[ $name ], $pipes );
			}
		}
		/**
		 * Filters the field map of an interim step before it is validated and saved. Choice fields with pipes
		 * ("label|value") hold the label (the part before the pipe); file fields are not included.
		 *
		 * @since 1.0.0
		 *
		 * @param array             $data  Field map of this form only.
		 * @param Chain             $chain Chain.
		 * @param Step              $step  Step being saved.
		 * @param \WPCF7_Submission $sub   Current submission.
		 */
		$data = (array) apply_filters( 'fcms_step_data', $data, $chain, $step, $sub );
		/**
		 * Filters the server-side validation errors of an interim step; any item rejects the step with step_invalid.
		 *
		 * @since 1.0.0
		 *
		 * @param array $errors List of array( code, message ); default empty.
		 * @param array $data   Field map.
		 * @param Chain $chain  Chain.
		 * @param Step  $step   Step being saved.
		 */
		$errors = (array) apply_filters( 'fcms_step_validate', array(), $data, $chain, $step );
		if ( $errors ) {
			$first = (array) reset( $errors );
			Errors::reject( $sub, 'step_invalid', $chain, array( 'details' => array_values( $errors ) ), $step, (string) ( $first[1] ?? '' ) );
			return;
		}
		$code = Guard::size( $chain, $data );
		if ( null !== $code ) {
			Errors::reject( $sub, $code, $chain, array(), $step );
			return;
		}
		/**
		 * Filters the step keys to delete from the draft after this step is saved (later steps made invalid).
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $keys  Step keys; default empty.
		 * @param Chain    $chain Chain.
		 * @param Step     $step  Step being saved.
		 * @param array    $data  Field map being saved.
		 */
		$drop  = array_map( 'strval', (array) apply_filters( 'fcms_invalidate_steps', array(), $chain, $step, $data ) );
		if ( null === $draft ) {
			$code = Guard::new_draft( $chain );
			if ( null !== $code ) {
				Errors::reject( $sub, $code, $chain, array(), $step );
				return;
			}
		}
		// A new token on every save: a token that was seen or planted before stops working after the next step.
		$old   = $sid;
		$sid   = null !== $draft ? Session::issue() : $sid;
		$draft = TransientStore::write_step( $chain, $sid, $step, $data, $draft, $drop );
		if ( $old !== $sid ) {
			delete_transient( TransientStore::name( $chain, $old ) );
		}
		Session::set_cookie( $chain, $sid );
		Refill::flush();
		if ( ! wp_is_serving_rest_request() && ! wp_doing_ajax() ) {
			// Without JavaScript the browser posted the form to the page itself: the server moves it to the next step.
			self::$next = array( $chain, $step->index + 2 );
		}
		$sub->set_response( Errors::message( 'saved', $chain ) );
		Errors::set_feedback(
			array(
				'saved'      => true,
				'chain'      => $chain->id(),
				'step'       => $step->key,
				'number'     => $step->number,
				'index'      => $step->index,
				'next_index' => $step->index + 1,
				'total'      => count( $chain->steps() ),
				'rev'        => (int) $draft['rev'],
			),
			$chain
		);
		/**
		 * Fires after an interim step was saved. Other listeners of wpcf7_before_send_mail run in interim steps too;
		 * they should check $abort or use this action instead.
		 *
		 * @since 1.0.0
		 *
		 * @param Chain $chain Chain.
		 * @param Step  $step  Saved step.
		 * @param int   $rev   New revision of the draft.
		 */
		do_action( 'fcms_step_saved', $chain, $step, (int) $draft['rev'] );
	}

	/**
	 * Gives the values of a choice field with pipes ("label|value") their label (the part before the pipe) back.
	 *
	 * Contact Form 7 posts the part after the pipe. The draft keeps the part before it, so the form can be refilled
	 * and the final form can give both [field] (after the pipe) and [_raw_field] (before the pipe) in the email.
	 * When several labels share one value, the label that the browser posted is used.
	 *
	 * @param string       $name  Field name.
	 * @param mixed        $value Posted value (string or list) after the pipes.
	 * @param \WPCF7_Pipes $pipes Pipes of the field.
	 * @return mixed The value before the pipes, in the same shape.
	 */
	private static function unpipe( string $name, $value, $pipes ) {
		$pairs = $pipes->to_array();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public Contact Form 7 submission handled by Contact Form 7; only compared with the labels of the form.
		$raw = isset( $_POST[ $name ] ) ? array_map( 'strval', (array) map_deep( wp_unslash( $_POST[ $name ] ), 'sanitize_text_field' ) ) : array();
		$map = static function ( $after ) use ( $pairs, $raw ) {
			$found = null;
			foreach ( $pairs as $pair ) {
				if ( (string) $pair[1] !== (string) $after ) {
					continue;
				}
				if ( null === $found || in_array( (string) $pair[0], $raw, true ) ) {
					$found = (string) $pair[0];
				}
			}
			return null === $found ? $after : $found;
		};
		return is_array( $value ) ? array_map( $map, $value ) : $map( $value );
	}

	/**
	 * Moves the browser to the next step after a step was saved by a submission without JavaScript.
	 *
	 * Contact Form 7 handles such a submission before the page is known, so the move waits for template_redirect.
	 * The browser goes back to the address it posted to, with the step parameter of the chain set to the next step.
	 * The page content is not checked for the shortcode: the chain may come from a synced pattern, a widget, a
	 * template or a page builder, and the saved step already proves that the visitor is in this chain.
	 * 303: the browser asks for the next step with GET.
	 *
	 * @return void
	 */
	public static function redirect(): void {
		if ( null === self::$next || headers_sent() ) {
			return;
		}
		list( $chain, $number ) = self::$next;
		self::$next             = null;
		wp_safe_redirect( Shortcode::step_url( $chain, (int) $number ), 303 );
		exit;
	}
}
