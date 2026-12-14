<?php
/**
 * AdminNotice: warnings about invalid chains, shown to administrators.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a warning on the Contact Form 7 screens when a chain is invalid and therefore locked, so an administrator
 * sees it before visitors meet it. The plugin's own screens show the same problems in their health check.
 */
class AdminNotice {

	/**
	 * Tells whether the current admin screen is a Contact Form 7 screen.
	 *
	 * @return bool
	 */
	private static function is_cf7_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the screen slug.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 0 === strpos( $page, 'wpcf7' );
	}

	/**
	 * Prints the warnings.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! self::is_cf7_page() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$registry = Registry::get();
		$lines    = array();
		if ( $registry->option_invalid() ) {
			$lines[] = __( 'Multi Step Forms: the saved chain settings are damaged. Open Multi Step Forms and save each chain again.', 'multi-step-server-form-for-contact-form-7' );
		}
		foreach ( $registry->errors() as $id => $codes ) {
			$texts = array_map( array( Chains::class, 'error_text' ), $codes );
			/* translators: 1: chain id, 2: list of problems. */
			$lines[] = sprintf( __( 'Multi Step Forms: the chain "%1$s" is locked until it is fixed: %2$s', 'multi-step-server-form-for-contact-form-7' ), $id, implode( ' ', $texts ) );
		}
		if ( ! $lines ) {
			return;
		}
		$url = admin_url( 'admin.php?page=fcms-chains' );
		foreach ( $lines as $line ) {
			printf(
				'<div class="notice notice-warning fcms-notice" dir="%1$s"><p>%2$s <a href="%3$s">%4$s</a></p></div>',
				esc_attr( Language::dir() ),
				esc_html( $line ),
				esc_url( $url ),
				esc_html__( 'Open Multi Step Forms', 'multi-step-server-form-for-contact-form-7' )
			);
		}
	}
}
