<?php
/**
 * Plugin Name:       Multi Step Server Form for Contact Form 7
 * Description:       Chains several Contact Form 7 forms into one multi-step flow on a single page. Steps are saved on the server, and the last form sends one email with the data of every step. Provided as is, without any warranty: use it at your own risk.
 * Version:           1.0.0
 * Requires at least: 7.1
 * Requires PHP:      8.3
 * Requires Plugins:  contact-form-7
 * Author:            Currenge
 * Author URI:        https://currenge.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       multi-step-server-form-for-contact-form-7
 * Domain Path:       /languages
 *
 * @package FormChainMultistep
 */

/*
 * Multi Step Server Form for Contact Form 7 is free software: you can redistribute it and/or modify it under the terms of the GNU General
 * Public License as published by the Free Software Foundation, either version 2 of the License, or (at your option)
 * any later version. It is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the
 * implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

defined( 'ABSPATH' ) || exit;

// Plugin version, used for asset cache busting.
define( 'FCMS_VERSION', '1.0.0' );
// Absolute path of the main plugin file.
define( 'FCMS_FILE', __FILE__ );
// Absolute path of the plugin folder, with a trailing slash.
define( 'FCMS_DIR', plugin_dir_path( __FILE__ ) );
// URL of the plugin folder, with a trailing slash.
define( 'FCMS_URL', plugin_dir_url( __FILE__ ) );

/*
 * Settings that a site owner may override in wp-config.php. Each one is defined only when it is not defined yet.
 */

// Main switch. False registers no chain hook, so every form behaves as plain Contact Form 7.
if ( ! defined( 'FCMS_ENABLED' ) ) {
	define( 'FCMS_ENABLED', true );
}
// Sliding lifetime of a draft in seconds, renewed by every saved step. Per chain: 'ttl'.
if ( ! defined( 'FCMS_TTL' ) ) {
	define( 'FCMS_TTL', 7200 );
}
// Absolute lifetime of a draft in seconds, from its creation. Per chain: 'cap'.
if ( ! defined( 'FCMS_CAP' ) ) {
	define( 'FCMS_CAP', 86400 );
}
// Maximum JSON size of one saved step in UTF-8 bytes (a Hebrew letter counts two). Per chain: 'max_body'.
if ( ! defined( 'FCMS_MAX_BODY' ) ) {
	define( 'FCMS_MAX_BODY', 20480 );
}
// Reject a step sent from a tab that holds an old revision of the draft. Per chain: 'rev_check'.
if ( ! defined( 'FCMS_REV_CHECK' ) ) {
	define( 'FCMS_REV_CHECK', true );
}
// Reject a step when an earlier step of the chain is not saved yet. Per chain: 'strict_order'.
if ( ! defined( 'FCMS_STRICT_ORDER' ) ) {
	define( 'FCMS_STRICT_ORDER', true );
}
// Remove the WordPress CORS headers from the draft endpoints, so another origin cannot read a draft.
if ( ! defined( 'FCMS_STRIP_CORS' ) ) {
	define( 'FCMS_STRIP_CORS', true );
}
// Priority of the refill filter on wpcf7_form_tag; it must run after option list builders (priority 10).
if ( ! defined( 'FCMS_REFILL_PRIORITY' ) ) {
	define( 'FCMS_REFILL_PRIORITY', 20 );
}
// Write error codes (never values) to the PHP error log.
if ( ! defined( 'FCMS_DEBUG' ) ) {
	define( 'FCMS_DEBUG', false );
}

/*
 * Internal names. They are constants so that every file uses the same value.
 */

// Version of the stored data (chain definitions, drafts); raised when a later version must migrate them.
define( 'FCMS_DB_VERSION', 1 );
// Option that holds the plugin version whose upgrade routine last ran on this site.
define( 'FCMS_OPTION_VERSION', 'fcms_version' );
// Option that holds every chain definition.
define( 'FCMS_OPTION_CHAINS', 'fcms_chains' );
// Option that holds the generated encryption key (autoload off). Not used when FCMS_KEY is defined.
define( 'FCMS_OPTION_SECRET', 'fcms_secret' );
// User meta that holds the interface language chosen by a user ('en' or 'he').
define( 'FCMS_USER_LANGUAGE', 'fcms_ui_language' );
// Prefix of the chain cookies and of the draft transients.
define( 'FCMS_PREFIX', 'fcms_' );
// Key of the chain feedback inside the Contact Form 7 REST answer.
define( 'FCMS_RESPONSE_KEY', 'fcms' );
// REST namespace of the draft endpoints.
define( 'FCMS_REST_NS', 'fcms/v1' );
// Query parameter that selects the step shown by the chain shortcode.
define( 'FCMS_STEP_PARAM', 'fcms_step' );
// Name of the chain shortcode.
define( 'FCMS_SHORTCODE', 'multi_step_server_form' );
// Older shortcode tag, still rendered so that existing pages keep working.
define( 'FCMS_SHORTCODE_LEGACY', 'formchain' );
// Name of the WP-Cron event that removes expired drafts.
define( 'FCMS_CRON_HOOK', 'fcms_cleanup' );

require_once FCMS_DIR . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'FormChainMultistep\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'FormChainMultistep\\Plugin', 'deactivate' ) );

FormChainMultistep\Plugin::boot();
