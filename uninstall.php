<?php
/**
 * Uninstall: gives every form of every chain its email settings back, then removes the plugin's own data.
 *
 * Forms and pages are never deleted.
 *
 * @package FormChainMultistep
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Cleans one site: gives the forms their email back, then removes the plugin's own data.
 *
 * @return void
 */
function fcms_uninstall_site() {
	global $wpdb;

	$keep_backups = false;
	$chains       = get_option( 'fcms_chains', array() );
	$ids          = array();
	if ( is_array( $chains ) && $chains ) {
		foreach ( $chains as $def ) {
			if ( is_array( $def ) && isset( $def['id'] ) ) {
				$ids[] = sanitize_key( (string) $def['id'] );
			}
		}
		if ( class_exists( 'WPCF7_ContactForm' ) && class_exists( 'FormChainMultistep\\Chains' ) ) {
			foreach ( $ids as $id ) {
				\FormChainMultistep\Chains::disconnect( $id );
			}
		} else {
			// Contact Form 7 is not loaded: restore the forms directly in the post meta where Contact Form 7 keeps them.
			$keep_backups = ! fcms_uninstall_restore_raw( $chains );
		}
	}

	delete_option( 'fcms_chains' );
	delete_option( 'fcms_secret' );
	delete_option( 'fcms_db_version' );
	delete_option( 'fcms_version' );

	$meta = array( '_fcms_chain', '_fcms_source', '_fcms_form_backups' );
	if ( ! $keep_backups ) {
		$meta[] = '_fcms_backup_mail';
		$meta[] = '_fcms_backup_mail_2';
	}
	foreach ( $meta as $key ) {
		delete_metadata( 'post', 0, $key, '', true );
	}

	// Only the plugin's own rows: drafts of each chain (fcms_<chain>_<hash>), admin notices, rate counters and
	// send locks.
	$prefixes = array( 'fcms_notice_', 'fcms_rl_', 'fcms_lock_' );
	foreach ( $ids as $id ) {
		$prefixes[] = 'fcms_' . $id . '_';
	}
	foreach ( $prefixes as $prefix ) {
		foreach ( array( '_transient_', '_transient_timeout_', '' ) as $kind ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time clean-up of the plugin's own rows.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $kind . $prefix ) . '%' ) );
		}
	}
	fcms_uninstall_sweep_transients();

	wp_clear_scheduled_hook( 'fcms_cleanup' );
}

/**
 * Deletes every transient of the plugin on the current site, including the drafts of chains that were deleted
 * before the uninstall (their ids are no longer in the chain list).
 *
 * @return int Number of rows deleted.
 */
function fcms_uninstall_sweep_transients() {
	global $wpdb;
	$count = 0;
	foreach ( array( '_transient_fcms_', '_transient_timeout_fcms_' ) as $prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time clean-up of the plugin's own rows.
		$count += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
	}
	return $count;
}

/**
 * Gives the forms of the chains their email back without Contact Form 7: removes the block of this plugin from the
 * Additional Settings meta, and puts back mail settings that earlier versions backed up.
 *
 * @param array $chains Chain definitions.
 * @return bool True when every form could be restored.
 */
function fcms_uninstall_restore_raw( array $chains ) {
	$ok = true;
	foreach ( $chains as $def ) {
		foreach ( (array) ( is_array( $def ) ? ( $def['steps'] ?? array() ) : array() ) as $step ) {
			$form_id = (int) ( is_array( $step ) ? ( $step['form'] ?? 0 ) : 0 );
			if ( $form_id <= 0 || 'wpcf7_contact_form' !== get_post_type( $form_id ) ) {
				continue;
			}
			$addl = str_replace( "\r\n", "\n", (string) get_post_meta( $form_id, '_additional_settings', true ) );
			$new  = trim( (string) preg_replace( array( '/\n?# multi-step-server-form:begin.*?# multi-step-server-form:end\n?/s', '/\n?# formchain:begin.*?# formchain:end\n?/s' ), "\n", $addl ) );
			if ( trim( $addl ) !== $new ) {
				update_post_meta( $form_id, '_additional_settings', wp_slash( $new ) );
			}
			foreach ( array( '_fcms_backup_mail' => '_mail', '_fcms_backup_mail_2' => '_mail_2' ) as $backup => $target ) {
				$raw = (string) get_post_meta( $form_id, $backup, true );
				if ( '' === $raw ) {
					continue;
				}
				$mail = json_decode( $raw, true );
				if ( is_array( $mail ) ) {
					update_post_meta( $form_id, $target, wp_slash( $mail ) );
				} else {
					$ok = false;
				}
			}
		}
	}
	return $ok;
}

/**
 * Runs the clean-up on every site of a network, or on the single site.
 *
 * @return void
 */
function fcms_uninstall() {
	if ( class_exists( 'WPCF7_ContactForm' ) ) {
		require_once __DIR__ . '/multi-step-server-form-for-contact-form-7.php';
	}
	delete_metadata( 'user', 0, 'fcms_ui_language', '', true );
	if ( is_multisite() ) {
		$sites = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $sites as $site_id ) {
			switch_to_blog( (int) $site_id );
			fcms_uninstall_site();
			restore_current_blog();
		}
		return;
	}
	fcms_uninstall_site();
}

fcms_uninstall();
