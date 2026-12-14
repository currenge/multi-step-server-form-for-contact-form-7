<?php
/**
 * Plugin bootstrap: loads the class files and registers every hook.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the plugin and attaches it to WordPress and Contact Form 7.
 */
final class Plugin {

	/**
	 * Loads the class files and registers the hooks.
	 *
	 * When FCMS_ENABLED is false only the admin screens and the translations are loaded, and every form behaves as
	 * plain Contact Form 7.
	 *
	 * @return void
	 */
	public static function boot(): void {
		$files = array(
			'class-language.php',
			'class-config.php',
			'class-step.php',
			'class-chain.php',
			'class-registry.php',
			'class-lock.php',
			'class-crypt.php',
			'class-store.php',
			'class-session.php',
			'class-guard.php',
			'class-errors.php',
			'class-interim.php',
			'class-final-step.php',
			'class-refill.php',
			'class-rest.php',
			'class-http.php',
			'class-frontend.php',
			'class-shortcode.php',
			'class-chains.php',
			'class-admin-notice.php',
			'class-integrity.php',
			'class-admin.php',
		);
		foreach ( $files as $file ) {
			require_once FCMS_DIR . 'includes/' . $file;
		}

		add_action( 'init', array( Language::class, 'load' ), 1, 0 );
		add_action( 'admin_post_fcms_set_language', array( Language::class, 'handle_switch' ), 10, 0 );

		if ( is_admin() ) {
			Admin::register();
			add_action( 'admin_notices', array( AdminNotice::class, 'render' ), 10, 0 );
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once FCMS_DIR . 'includes/class-cli.php';
			\WP_CLI::add_command( 'multi-step-server-form', Cli::class );
		}

		if ( ! FCMS_ENABLED ) {
			return;
		}
		self::register_chain_hooks();
	}

	/**
	 * Registers the chain hooks on Contact Form 7 and WordPress.
	 *
	 * @return void
	 */
	private static function register_chain_hooks(): void {
		// Priority 1: the plugin must set $abort before any other listener of this action runs.
		add_action( 'wpcf7_before_send_mail', array( Interim::class, 'on_before_send_mail' ), 1, 3 );
		add_action( 'wpcf7_before_send_mail', array( FinalStep::class, 'on_before_send_mail' ), 1, 3 );
		add_filter( 'wpcf7_posted_data', array( FinalStep::class, 'filter_posted_data' ), 20, 1 );
		add_action( 'wpcf7_mail_sent', array( FinalStep::class, 'on_mail_sent' ), 10, 1 );
		add_action( 'wpcf7_mail_failed', array( FinalStep::class, 'on_mail_failed' ), 10, 1 );
		add_action( 'wpcf7_submit', array( FinalStep::class, 'on_submit' ), 10, 2 );
		add_filter( 'wpcf7_collect_mail_tags', array( FinalStep::class, 'collect_mail_tags' ), 10, 3 );
		add_filter( 'wpcf7_form_tag', array( Refill::class, 'filter_form_tag' ), (int) FCMS_REFILL_PRIORITY, 2 );
		add_filter( 'wpcf7_feedback_response', array( Errors::class, 'feedback_response' ), 10, 2 );
		add_filter( 'wpcf7_form_additional_atts', array( Frontend::class, 'form_atts' ), 10, 1 );
		add_filter( 'wpcf7_form_hidden_fields', array( Frontend::class, 'hidden_fields' ), 10, 1 );
		add_filter( 'wpcf7_form_action_url', array( Shortcode::class, 'form_action' ), 10, 1 );
		add_action( 'wp_footer', array( Frontend::class, 'enqueue' ), 10, 0 );
		add_action( 'wp_enqueue_scripts', array( Shortcode::class, 'register_assets' ), 10, 0 );
		add_action( 'fcms_step_saved', array( Refill::class, 'flush' ), 10, 0 );
		add_action( 'fcms_draft_deleted', array( Refill::class, 'flush' ), 10, 0 );
		add_action( 'rest_api_init', array( Rest::class, 'register' ), 10, 0 );
		add_filter( 'rest_post_dispatch', array( Http::class, 'rest_headers' ), 10, 3 );
		// Priority 11: after rest_send_cors_headers() of WordPress (priority 10), so its CORS headers can be removed.
		add_filter( 'rest_pre_serve_request', array( Http::class, 'strip_cors' ), 11, 3 );
		add_action( 'template_redirect', array( Http::class, 'page_nocache' ), 1, 0 );
		add_action( 'template_redirect', array( Interim::class, 'redirect' ), 5, 0 );
		add_filter( 'wpcf7_mail_tag_replaced', array( FinalStep::class, 'raw_mail_tag' ), 10, 4 );
		add_filter( 'wpcf7_special_mail_tags', array( FinalStep::class, 'all_steps_mail_tag' ), 10, 4 );
		add_action( FCMS_CRON_HOOK, array( TransientStore::class, 'cleanup_all' ), 10, 0 );
		add_action( 'init', array( self::class, 'schedule_cleanup' ), 10, 0 );
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ), 10, 0 );
		if ( wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			// Late on init, so that Contact Form 7 is fully loaded. One autoloaded option read when nothing is to do.
			add_action( 'init', array( self::class, 'maybe_upgrade' ), 99, 0 );
		}
		add_shortcode( FCMS_SHORTCODE, array( Shortcode::class, 'render' ) );
		add_shortcode( FCMS_SHORTCODE_LEGACY, array( Shortcode::class, 'render' ) );
	}

	/**
	 * Schedules the hourly removal of expired drafts, once.
	 *
	 * @return void
	 */
	public static function schedule_cleanup(): void {
		if ( ! wp_next_scheduled( FCMS_CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', FCMS_CRON_HOOK );
		}
	}

	/**
	 * Runs on plugin activation: creates the encryption key when needed, schedules the cleanup, and sets every chain
	 * up again (the interim forms get their email turned off again after a deactivation).
	 *
	 * @param bool $network_wide True when the plugin is activated for the whole network.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		self::each_site(
			(bool) $network_wide,
			static function () {
				Crypt::ensure_secret();
				self::schedule_cleanup();
				self::upgrade();
				foreach ( Chains::all() as $def ) {
					if ( is_array( $def ) && isset( $def['id'] ) ) {
						Chains::apply( (string) $def['id'] );
					}
				}
				if ( Chains::cf7_ready() ) {
					update_option( FCMS_OPTION_VERSION, FCMS_VERSION, true );
				}
			}
		);
	}

	/**
	 * Runs on plugin deactivation: removes the scheduled cleanup and gives every form of every chain its email back,
	 * so that no form stays silent while the plugin is off. The chains themselves are kept for the next activation.
	 *
	 * @param bool $network_wide True when the plugin is deactivated for the whole network.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ): void {
		self::each_site(
			(bool) $network_wide,
			static function () {
				wp_clear_scheduled_hook( FCMS_CRON_HOOK );
				if ( ! Chains::cf7_ready() ) {
					return;
				}
				foreach ( Chains::all() as $def ) {
					if ( is_array( $def ) ) {
						foreach ( Chains::form_ids( $def ) as $form_id ) {
							Chains::make_final( (int) $form_id, '' );
						}
					}
				}
			}
		);
	}

	/**
	 * Runs a task on the current site, or on every site of the network.
	 *
	 * @param bool     $network_wide True for every site of the network.
	 * @param callable $task         Task.
	 * @return void
	 */
	private static function each_site( bool $network_wide, callable $task ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			$task();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			Registry::flush();
			$task();
			restore_current_blog();
		}
		Registry::flush();
	}

	/**
	 * Runs the upgrade routine once after the plugin files were replaced by a newer (or older) version.
	 *
	 * Replacing the plugin with an uploaded zip keeps it active, so the activation hook does not run. This routine
	 * does what activation does for the current site: it keeps the encryption key, schedules the cleanup, records the
	 * data version and sets every chain up again. Every part is idempotent and nothing is deleted, so chains,
	 * settings, the key and the drafts of visitors are kept. The new version is stored only when Contact Form 7 is
	 * loaded, so a site without it retries on a later request.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( FCMS_VERSION === (string) get_option( FCMS_OPTION_VERSION, '' ) ) {
			return;
		}
		self::upgrade();
		if ( ! Chains::cf7_ready() ) {
			return;
		}
		Crypt::ensure_secret();
		self::schedule_cleanup();
		foreach ( Chains::all() as $def ) {
			if ( is_array( $def ) && isset( $def['id'] ) ) {
				Chains::apply( (string) $def['id'] );
			}
		}
		update_option( FCMS_OPTION_VERSION, FCMS_VERSION, true );
	}

	/**
	 * Records the version of the stored data, so that a later version knows what to migrate.
	 *
	 * @return void
	 */
	public static function upgrade(): void {
		if ( FCMS_DB_VERSION !== (int) get_option( 'fcms_db_version', 0 ) ) {
			update_option( 'fcms_db_version', FCMS_DB_VERSION, true );
		}
	}
}
