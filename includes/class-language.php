<?php
/**
 * Language: the English / Hebrew switch of the plugin interface.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the translations of the plugin and keeps the interface language chosen by each user.
 *
 * The interface is English (left to right) by default. A button in the plugin screens switches the whole plugin
 * interface to Hebrew (right to left) for the current user. Without a choice, a site or user locale that starts
 * with "he" shows Hebrew. The rest of the WordPress dashboard keeps the user's WordPress language.
 */
class Language {

	/**
	 * Text domain of the plugin.
	 */
	const DOMAIN = 'multi-step-server-form-for-contact-form-7';

	/**
	 * Returns the language chosen by the current user, or '' when the user made no choice.
	 *
	 * @return string 'en', 'he' or ''.
	 */
	public static function chosen(): string {
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return '';
		}
		$value = (string) get_user_meta( $user, FCMS_USER_LANGUAGE, true );
		return in_array( $value, array( 'en', 'he' ), true ) ? $value : '';
	}

	/**
	 * Returns the interface language of the plugin for this request.
	 *
	 * @return string 'en' or 'he'.
	 */
	public static function current(): string {
		$chosen = self::chosen();
		if ( '' !== $chosen ) {
			return $chosen;
		}
		// The dashboard screens of the plugin start in English. Visitors see the language of the site.
		if ( is_admin() ) {
			return 'en';
		}
		return 0 === strpos( determine_locale(), 'he' ) ? 'he' : 'en';
	}

	/**
	 * Tells whether the plugin interface is right to left.
	 *
	 * @return bool
	 */
	public static function is_rtl(): bool {
		return 'he' === self::current();
	}

	/**
	 * Returns the dir attribute value of the plugin interface.
	 *
	 * @return string 'rtl' or 'ltr'.
	 */
	public static function dir(): string {
		return self::is_rtl() ? 'rtl' : 'ltr';
	}

	/**
	 * Loads the translations that match the interface language.
	 *
	 * Hebrew loads the Hebrew file shipped with the plugin. English (the default of the dashboard, or the user's
	 * choice) unloads every translation of the plugin, so the original English texts are shown even on a site in
	 * another language.
	 *
	 * @return void
	 */
	public static function load(): void {
		$lang = self::current();
		if ( 'he' === $lang ) {
			// The file is loaded for the current locale of the request, so that it is used whatever the site language is.
			unload_textdomain( self::DOMAIN );
			load_textdomain( self::DOMAIN, FCMS_DIR . 'languages/' . self::DOMAIN . '-he_IL.mo' );
		} elseif ( 'en' === self::chosen() || ( is_admin() && '' === self::chosen() ) ) {
			unload_textdomain( self::DOMAIN );
			// WordPress loads translations again just in time; this stops it for this text domain only.
			add_filter( 'override_load_textdomain', array( self::class, 'block_domain' ), 10, 2 );
		}
	}

	/**
	 * Stops WordPress from loading a translation file of the plugin (used when the user chose English).
	 *
	 * @param bool   $override Whether to skip loading.
	 * @param string $domain   Text domain.
	 * @return bool
	 */
	public static function block_domain( $override, $domain ) {
		return self::DOMAIN === $domain ? true : $override;
	}

	/**
	 * Runs a callback in the language of the site, then gives the plugin interface its language back.
	 *
	 * Forms and pages created by the plugin are seen by visitors, so their texts (such as the "Next" button) follow
	 * the site language, not the interface language that the administrator chose for the plugin screens.
	 *
	 * @param callable $callback Code to run.
	 * @return mixed What the callback returns.
	 */
	public static function with_site_locale( callable $callback ) {
		remove_filter( 'override_load_textdomain', array( self::class, 'block_domain' ), 10 );
		unload_textdomain( self::DOMAIN );
		$locale   = get_locale();
		$switched = switch_to_locale( $locale );
		$file     = FCMS_DIR . 'languages/' . self::DOMAIN . '-' . $locale . '.mo';
		unload_textdomain( self::DOMAIN );
		if ( is_readable( $file ) ) {
			load_textdomain( self::DOMAIN, $file, $locale );
		}
		try {
			$result = $callback();
		} finally {
			unload_textdomain( self::DOMAIN );
			if ( $switched ) {
				restore_previous_locale();
			}
			self::load();
		}
		return $result;
	}

	/**
	 * Returns the URL that switches the interface to the other language and comes back to the current screen.
	 *
	 * @return string
	 */
	public static function switch_url(): string {
		$target = self::is_rtl() ? 'en' : 'he';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the screen slug is read, to come back to it.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : 'fcms-chains';
		$args = array(
			'action' => 'fcms_set_language',
			'lang'   => $target,
			'back'   => $page,
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the chain id is read, to come back to it.
		$chain = isset( $_GET['chain'] ) ? sanitize_key( wp_unslash( $_GET['chain'] ) ) : '';
		if ( '' !== $chain ) {
			$args['chain'] = $chain;
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'fcms_set_language' );
	}

	/**
	 * Prints the language switch button.
	 *
	 * @return void
	 */
	public static function render_button(): void {
		if ( self::is_rtl() ) {
			// Not translated on purpose: a user who cannot read Hebrew must still find the way back.
			$label = 'English';
			$lang  = 'en';
			$dir   = 'ltr';
			$title = __( 'Switch the plugin interface to English (left to right)', 'multi-step-server-form-for-contact-form-7' );
		} else {
			$label = __( 'Hebrew', 'multi-step-server-form-for-contact-form-7' );
			$lang  = 'en';
			$dir   = 'ltr';
			$title = __( 'Switch the plugin interface to Hebrew (right to left)', 'multi-step-server-form-for-contact-form-7' );
		}
		printf(
			'<a class="button fcms-lang-switch" href="%1$s" lang="%2$s" dir="%3$s" title="%4$s">%5$s</a>',
			esc_url( self::switch_url() ),
			esc_attr( $lang ),
			esc_attr( $dir ),
			esc_attr( $title ),
			esc_html( $label )
		);
	}

	/**
	 * Handles the language switch: checks the nonce and the capability, saves the choice and returns to the screen.
	 *
	 * @return void
	 */
	public static function handle_switch(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'multi-step-server-form-for-contact-form-7' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'fcms_set_language' );
		$lang = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : '';
		if ( in_array( $lang, array( 'en', 'he' ), true ) ) {
			update_user_meta( get_current_user_id(), FCMS_USER_LANGUAGE, $lang );
		}
		$back  = isset( $_GET['back'] ) ? sanitize_key( wp_unslash( $_GET['back'] ) ) : 'fcms-chains';
		$back  = in_array( $back, array( 'fcms-chains', 'fcms-settings' ), true ) ? $back : 'fcms-chains';
		$args  = array( 'page' => $back );
		$chain = isset( $_GET['chain'] ) ? sanitize_key( wp_unslash( $_GET['chain'] ) ) : '';
		if ( '' !== $chain ) {
			$args['chain']  = $chain;
			$args['action'] = 'edit';
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
