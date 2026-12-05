<?php
/**
 * Shortcode: [multi_step_server_form id="..."] (the older [formchain] tag also works), the whole chain on one page, one step at a time.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Draws the progress strip and only the Contact Form 7 form of the current step.
 *
 * The step is chosen by the query parameter of the chain (see param()) and is never later than the first step that is
 * not saved yet, so a visitor cannot jump ahead. After a step is saved, the page script moves to the address of the
 * next step; without JavaScript the server redirects there (see Interim::redirect()).
 */
class Shortcode {

	/**
	 * Registers the front-end script and style (loaded only when needed).
	 *
	 * @return void
	 */
	public static function register_assets(): void {
		wp_register_script( 'fcms-frontend', FCMS_URL . 'assets/js/formchain-frontend.js', array(), FCMS_VERSION, true );
		wp_register_style( 'fcms-frontend', FCMS_URL . 'assets/css/frontend.css', array(), FCMS_VERSION );
		wp_style_add_data( 'fcms-frontend', 'rtl', 'replace' );
	}

	/**
	 * Counts the steps saved one after the other from the first step, each by its current form and fields.
	 *
	 * @param Chain $chain Chain.
	 * @return int 0 to the number of steps.
	 */
	public static function saved_count( Chain $chain ): int {
		$draft = Refill::draft_for( $chain );
		$count = 0;
		foreach ( $chain->steps() as $step ) {
			if ( ! TransientStore::has_step( $chain, $step, $draft ) ) {
				break;
			}
			++$count;
		}
		return $count;
	}

	/**
	 * Returns the query parameter that selects the step of one chain (FCMS_STEP_PARAM, "_" and the chain id).
	 *
	 * Each chain has its own parameter, so two chains on one page move independently.
	 *
	 * @param Chain $chain Chain.
	 * @return string
	 */
	public static function param( Chain $chain ): string {
		return FCMS_STEP_PARAM . '_' . $chain->id();
	}

	/**
	 * Returns the step number (1-based) that the page shows.
	 *
	 * @param Chain $chain Chain.
	 * @return int
	 */
	public static function current_number( Chain $chain ): int {
		$total = count( $chain->steps() );
		$param = self::param( $chain );
		// The parameter of older versions (shared by every chain of the page) is still read when the chain's own
		// parameter is missing, so saved links keep working.
		$key = isset( $_GET[ $param ] ) ? $param : FCMS_STEP_PARAM; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter, validated as a small integer.
		$raw    = isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : '';
		$wanted = preg_match( '/^[1-9][0-9]?$/D', $raw ) ? (int) $raw : 1;
		return max( 1, min( $wanted, $total, self::saved_count( $chain ) + 1 ) );
	}

	/**
	 * Returns the address of one step of a chain on the current page.
	 *
	 * The address is the one the browser asked for, so that a chain shown by a synced pattern, a widget, a template
	 * or a page builder moves on the same page. The other query parameters (for example UTM_Source, arr[] or x.y,
	 * or the step of another chain on the same page) are kept exactly as the browser sent them; the step parameters
	 * of this chain are replaced.
	 *
	 * @param Chain $chain  Chain.
	 * @param int   $number Step number (1-based).
	 * @return string
	 */
	public static function step_url( Chain $chain, int $number ): string {
		$base  = self::request_base();
		$pairs = array();
		if ( null === $base ) {
			$base = (string) get_permalink();
			if ( '' === $base ) {
				$base = home_url( '/' );
			}
			$base = remove_query_arg( array( FCMS_STEP_PARAM, self::param( $chain ) ), $base );
		} else {
			$pairs = self::kept_pairs( $chain );
		}
		if ( $number > 1 ) {
			$pairs[] = self::param( $chain ) . '=' . $number;
		}
		if ( ! $pairs ) {
			return $base;
		}
		return $base . ( false === strpos( $base, '?' ) ? '?' : '&' ) . implode( '&', $pairs );
	}

	/**
	 * Gives the form of a chain an action address that keeps the query of the current address as the browser sent
	 * it (callback of wpcf7_form_action_url).
	 *
	 * Contact Form 7 builds the action with add_query_arg(), which changes "x.y" to "x_y" and renumbers "arr[]".
	 * Without JavaScript the browser posts to this address, and the next step is built from it.
	 *
	 * @param string $url Action address from Contact Form 7.
	 * @return string
	 */
	public static function form_action( $url ) {
		$form = class_exists( '\WPCF7_ContactForm' ) ? \WPCF7_ContactForm::get_current() : null;
		if ( ! $form || null === Registry::get()->chain_of_form( (int) $form->id() ) ) {
			return $url;
		}
		$base = self::request_base();
		if ( null === $base ) {
			return $url;
		}
		// A path from the root, as Contact Form 7 makes it, and the fragment (unit tag) of the original action.
		$path  = (string) wp_parse_url( $base, PHP_URL_PATH );
		$pairs = self::kept_pairs( null );
		$frag  = strstr( (string) $url, '#' );
		return $path . ( $pairs ? '?' . implode( '&', $pairs ) : '' ) . ( false !== $frag ? $frag : '' );
	}

	/**
	 * Returns the address that the browser asked for, without its query, on the host of the site.
	 *
	 * @return string|null Address, or null in a REST or AJAX request or when the address is not known.
	 */
	private static function request_base(): ?string {
		if ( wp_is_serving_rest_request() || wp_doing_ajax() || ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every byte outside a safe set is percent-encoded by encode_part(), and esc_url() runs on output.
		$uri  = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
		$path = (string) strtok( $uri, '?#' );
		if ( '' === $path || '/' !== $path[0] ) {
			return null;
		}
		$home = wp_parse_url( home_url( '/' ) );
		if ( ! is_array( $home ) || empty( $home['host'] ) ) {
			return null;
		}
		$origin = ( $home['scheme'] ?? 'http' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . (int) $home['port'] : '' );
		// "//" at the start would make a path look like another host to some clients: keep a single slash.
		return $origin . '/' . ltrim( self::encode_part( $path ), '/' );
	}

	/**
	 * Returns the pairs of the current query string that a step link keeps, byte for byte.
	 *
	 * The raw query string is split by hand: parse_str() would change "x.y" to "x_y", merge repeated "arr[]" keys
	 * and lose the original encoding. A pair is left out when its key, as PHP reads it, is the step
	 * parameter of this chain or the shared step parameter of older versions.
	 *
	 * @param Chain|null $chain Chain whose step parameters are left out, or null to keep every pair.
	 * @return string[] Pairs ("key=value"), already percent-encoded.
	 */
	private static function kept_pairs( ?Chain $chain ): array {
		if ( ! isset( $_SERVER['QUERY_STRING'] ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every byte outside a safe set is percent-encoded by encode_part(), and esc_url() runs on output.
		$query = (string) wp_unslash( $_SERVER['QUERY_STRING'] );
		$drop  = $chain ? array( FCMS_STEP_PARAM, self::param( $chain ) ) : array();
		$pairs = array();
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$parts = explode( '=', $pair, 2 );
			$key   = urldecode( $parts[0] );
			// PHP reads "a.b" and "a b" as "a_b", and "a[x]" as the array "a".
			$bracket = strpos( $key, '[' );
			$read    = strtr( false === $bracket ? $key : substr( $key, 0, $bracket ), ' .', '__' );
			if ( '' === $read || in_array( $read, $drop, true ) ) {
				continue;
			}
			$pairs[] = self::encode_part( $pair );
		}
		return $pairs;
	}

	/**
	 * Percent-encodes every byte of an address part that is not safe to keep as it is.
	 *
	 * Kept: RFC 3986 unreserved characters, the sub-delimiters except the apostrophe, ":", "@", "/", "?" and "%"
	 * followed by two hex digits ("[" and "]" are encoded, as esc_url() would do). Everything else (quotes, angle brackets, spaces, CR, LF, other control
	 * characters and non-ASCII bytes) is encoded, so the address can never break out of an attribute or a header.
	 *
	 * @param string $part Raw part of an address.
	 * @return string
	 */
	private static function encode_part( string $part ): string {
		return (string) preg_replace_callback(
			'/%(?![0-9A-Fa-f]{2})|[^A-Za-z0-9\-._~!$&()*+,;=:@\/?%]/',
			static function ( $m ) {
				return rawurlencode( $m[0] );
			},
			$part
		);
	}

	/**
	 * Tells whether the current request is a successful submission without JavaScript of the final form of a chain.
	 *
	 * Without JavaScript the browser posts the form to the page itself; the draft is gone by the time the page is
	 * drawn, so the confirmation is shown instead of the first step.
	 *
	 * @param Chain $chain Chain.
	 * @return bool
	 */
	private static function sent_without_script( Chain $chain ): bool {
		if ( ! class_exists( '\WPCF7_Submission' ) ) {
			return false;
		}
		$sub   = \WPCF7_Submission::get_instance();
		$steps = $chain->steps();
		$last  = end( $steps );
		if ( ! $sub || ! $last || 'mail_sent' !== $sub->get_status() ) {
			return false;
		}
		$form = $sub->get_contact_form();
		return $form && (int) $form->id() === (int) $last->form_id;
	}

	/**
	 * Renders the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes: id (chain id).
	 * @return string HTML.
	 */
	public static function render( $atts ): string {
		$atts  = shortcode_atts( array( 'id' => '' ), (array) $atts, FCMS_SHORTCODE );
		$id    = sanitize_key( (string) $atts['id'] );
		$chain = '' !== $id ? Registry::get()->chain( $id ) : null;
		if ( null === $chain || ! $chain->is_valid() ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="fcms-admin-warning">' . esc_html(
					sprintf(
						/* translators: %s: chain id. */
						__( 'Multi Step Forms: the chain "%s" does not exist or is not valid. Open Multi Step Forms in the dashboard to fix it. Only administrators see this message.', 'multi-step-server-form-for-contact-form-7' ),
						$id
					)
				) . '</p>';
			}
			return '';
		}
		$steps    = $chain->steps();
		$total    = count( $steps );
		$complete = self::sent_without_script( $chain );
		$number   = $complete ? $total : self::current_number( $chain );
		$saved    = self::saved_count( $chain );
		$step     = $steps[ $number - 1 ];

		wp_enqueue_style( 'fcms-frontend' );
		Http::no_cache();
		Frontend::mark_drawn( $chain->id() );

		$next = $number < $total ? self::step_url( $chain, $number + 1 ) : '';
		$prev = $number > 1 ? self::step_url( $chain, $number - 1 ) : '';

		$html  = '<div class="fcms-chain' . ( $complete ? ' is-complete' : '' ) . '" data-fcms-chain="' . esc_attr( $chain->id() ) . '"';
		$html .= ' data-fcms-param="' . esc_attr( self::param( $chain ) ) . '"';
		$html .= ' data-fcms-next-url="' . esc_url( $next ) . '" data-fcms-step-number="' . esc_attr( (string) $number ) . '">';
		// A heading, so that screen readers read the status alone when it gets the focus after a move.
		/* translators: 1: step number, 2: number of steps. */
		$html .= '<h2 class="screen-reader-text fcms-status" tabindex="-1">' . esc_html( sprintf( __( 'Step %1$d of %2$d', 'multi-step-server-form-for-contact-form-7' ), $number, $total ) ) . '</h2>';
		$html .= self::progress_html( $chain, $number, $total, $saved );
		$refusal = Errors::refusal_for( $chain, (int) $step->form_id );
		if ( '' !== $refusal ) {
			// A step refused without JavaScript that is not the step drawn now: Contact Form 7 would not show its message.
			$html .= '<div class="fcms-notice" role="alert"><p>' . esc_html( $refusal ) . '</p></div>';
		}
		if ( '' !== $prev ) {
			$html .= '<p class="fcms-back-wrap"><a class="fcms-back" href="' . esc_url( $prev ) . '">' . esc_html__( 'Back', 'multi-step-server-form-for-contact-form-7' ) . '</a></p>';
		}
		$html .= do_shortcode( '[contact-form-7 id="' . (int) $step->form_id . '"]' );
		if ( '' !== $next && $saved >= $number && ! $complete ) {
			// Without JavaScript a saved step is shown again only when the move to the next step did not happen.
			$html .= '<noscript><p class="fcms-continue-wrap"><a class="fcms-continue" href="' . esc_url( $next ) . '">' . esc_html(
				sprintf(
					/* translators: %d: step number. */
					__( 'Continue to step %d', 'multi-step-server-form-for-contact-form-7' ),
					$number + 1
				)
			) . '</a></p></noscript>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Builds the progress strip: one numbered item per step; saved steps link back to their step.
	 *
	 * @param Chain $chain   Chain.
	 * @param int   $current Current step number (1-based).
	 * @param int   $total   Number of steps.
	 * @param int   $saved   Number of steps saved in order.
	 * @return string HTML.
	 */
	public static function progress_html( Chain $chain, int $current, int $total, int $saved ): string {
		$html = '<ol class="fcms-progress" aria-label="' . esc_attr__( 'Progress', 'multi-step-server-form-for-contact-form-7' ) . '">';
		for ( $n = 1; $n <= $total; $n++ ) {
			if ( $n === $current ) {
				$state = 'is-current';
			} elseif ( $n <= $saved ) {
				$state = 'is-done';
			} else {
				$state = 'is-todo';
			}
			if ( 'is-done' === $state ) {
				/* translators: 1: step number, 2: number of steps. */
				$label = sprintf( __( 'Step %1$d of %2$d, completed', 'multi-step-server-form-for-contact-form-7' ), $n, $total );
			} elseif ( 'is-todo' === $state ) {
				/* translators: 1: step number, 2: number of steps. */
				$label = sprintf( __( 'Step %1$d of %2$d, not started yet', 'multi-step-server-form-for-contact-form-7' ), $n, $total );
			} else {
				/* translators: 1: step number, 2: number of steps. */
				$label = sprintf( __( 'Step %1$d of %2$d, current step', 'multi-step-server-form-for-contact-form-7' ), $n, $total );
			}
			$html .= '<li class="fcms-progress-step ' . esc_attr( $state ) . '"' . ( $n === $current ? ' aria-current="step"' : '' ) . '>';
			$inner = '<span class="fcms-progress-number" aria-hidden="true">' . esc_html( (string) $n ) . '</span><span class="screen-reader-text">' . esc_html( $label ) . '</span>';
			if ( 'is-done' === $state ) {
				$html .= '<a href="' . esc_url( self::step_url( $chain, $n ) ) . '">' . $inner . '</a>';
			} else {
				$html .= $inner;
			}
			$html .= '</li>';
		}
		return $html . '</ol>';
	}
}
