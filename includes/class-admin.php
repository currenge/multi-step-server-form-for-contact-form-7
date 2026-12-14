<?php
/**
 * Admin: the plugin screens (chains list, chain editor, settings and help) and their form handlers.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * The Multi Step Forms menu in the dashboard. Every screen and every action requires the manage_options capability, and
 * every action that writes is a POST (or a link) checked with a nonce.
 */
class Admin {

	/**
	 * Capability required by every screen and action.
	 */
	const CAP = 'manage_options';

	/**
	 * Hook suffixes of the plugin screens.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Registers the menu, the assets and the form handlers.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ), 10, 0 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ), 10, 1 );
		add_action( 'admin_post_fcms_create_chain', array( self::class, 'handle_create' ), 10, 0 );
		add_action( 'admin_post_fcms_save_chain', array( self::class, 'handle_save' ), 10, 0 );
		add_action( 'admin_post_fcms_disconnect_chain', array( self::class, 'handle_disconnect' ), 10, 0 );
		add_action( 'admin_post_fcms_add_shortcode', array( self::class, 'handle_add_shortcode' ), 10, 0 );
		add_action( 'admin_post_fcms_add_mail_fields', array( self::class, 'handle_add_mail_fields' ), 10, 0 );
		add_action( 'admin_post_fcms_sync', array( self::class, 'handle_sync' ), 10, 0 );
		add_filter( 'plugin_action_links_' . plugin_basename( FCMS_FILE ), array( self::class, 'action_links' ), 10, 1 );
	}

	/**
	 * Adds the top-level menu and its items.
	 *
	 * @return void
	 */
	public static function menu(): void {
		self::$hooks[] = add_menu_page(
			__( 'Multi Step Server Form for Contact Form 7', 'multi-step-server-form-for-contact-form-7' ),
			__( 'Multi Step Forms', 'multi-step-server-form-for-contact-form-7' ),
			self::CAP,
			'fcms-chains',
			array( self::class, 'route' ),
			'dashicons-forms',
			58
		);
		self::$hooks[] = add_submenu_page( 'fcms-chains', __( 'Chains', 'multi-step-server-form-for-contact-form-7' ), __( 'Chains', 'multi-step-server-form-for-contact-form-7' ), self::CAP, 'fcms-chains', array( self::class, 'route' ) );
		self::$hooks[] = add_submenu_page( 'fcms-chains', __( 'Settings & Help', 'multi-step-server-form-for-contact-form-7' ), __( 'Settings & Help', 'multi-step-server-form-for-contact-form-7' ), self::CAP, 'fcms-settings', array( self::class, 'render_settings' ) );
	}

	/**
	 * Adds a "Chains" link in the plugins list.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$links   = (array) $links;
		$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=fcms-chains' ) ) . '">' . esc_html__( 'Chains', 'multi-step-server-form-for-contact-form-7' ) . '</a>';
		return $links;
	}

	/**
	 * Loads the admin script and style on the plugin screens only.
	 *
	 * @param string $hook Hook suffix of the current screen.
	 * @return void
	 */
	public static function assets( $hook ): void {
		if ( ! in_array( $hook, self::$hooks, true ) ) {
			return;
		}
		wp_enqueue_style( 'fcms-admin', FCMS_URL . 'assets/css/admin.css', array(), FCMS_VERSION );
		if ( Language::is_rtl() ) {
			wp_enqueue_style( 'fcms-admin-rtl', FCMS_URL . 'assets/css/admin-rtl.css', array( 'fcms-admin' ), FCMS_VERSION );
		}
		wp_enqueue_script( 'fcms-admin', FCMS_URL . 'assets/js/formchain-admin.js', array( 'jquery', 'jquery-ui-sortable' ), FCMS_VERSION, true );
		wp_localize_script(
			'fcms-admin',
			'fcmsAdmin',
			array(
				/* translators: 1: form title, 2: step number, 3: number of steps. */
				'moved'       => __( '%1$s is now step %2$d of %3$d.', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: %s: form title. */
				'removed'     => __( '%s was removed from the chain.', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: %s: form title. */
				'added'       => __( '%s was added to the chain.', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: %s: form title. */
				'moveUp'      => __( 'Move %s up', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: %s: form title. */
				'moveDown'    => __( 'Move %s down', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: %s: form title. */
				'remove'      => __( 'Remove %s', 'multi-step-server-form-for-contact-form-7' ),
				'up'          => __( 'Up', 'multi-step-server-form-for-contact-form-7' ),
				'down'        => __( 'Down', 'multi-step-server-form-for-contact-form-7' ),
				'removeLabel' => __( 'Remove', 'multi-step-server-form-for-contact-form-7' ),
				'final'       => __( 'Final step: sends the email', 'multi-step-server-form-for-contact-form-7' ),
				'mailOff'     => __( 'Sends no email (answers are saved)', 'multi-step-server-form-for-contact-form-7' ),
				'newForm'     => __( 'New blank form', 'multi-step-server-form-for-contact-form-7' ),
				'copied'      => __( 'Copied.', 'multi-step-server-form-for-contact-form-7' ),
				'confirmOff'  => __( 'Delete this chain? The forms and the page are kept, and every form sends its own email again.', 'multi-step-server-form-for-contact-form-7' ),
				'confirmMail' => __( 'Add a line for each missing field to the email of the last form? You can edit the lines later in the Mail tab of Contact Form 7.', 'multi-step-server-form-for-contact-form-7' ),
				'confirmBack' => __( 'Put the previous version back into the Form tab of this form? The current text of the Form tab is replaced.', 'multi-step-server-form-for-contact-form-7' ),
				'unsaved'     => __( 'The steps or the page were changed and not saved. Click "Save changes" first, or the change is lost.', 'multi-step-server-form-for-contact-form-7' ),
				'copy'        => __( 'Copy', 'multi-step-server-form-for-contact-form-7' ),
				'fewSteps'    => __( 'A chain needs at least two forms. Add another step, then save again.', 'multi-step-server-form-for-contact-form-7' ),
			)
		);
	}

	/**
	 * Stores a notice for the current user, shown once on the next screen.
	 *
	 * @param string $type 'success', 'error', 'warning' or 'info'.
	 * @param string $text Message.
	 * @return void
	 */
	private static function notice( string $type, string $text ): void {
		set_transient(
			'fcms_notice_' . get_current_user_id(),
			array(
				'type' => $type,
				'text' => $text,
			),
			120
		);
	}

	/**
	 * Prints and forgets the stored notice of the current user.
	 *
	 * @return void
	 */
	private static function print_notice(): void {
		$key    = 'fcms_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		$type = in_array( $notice['type'] ?? '', array( 'success', 'error', 'warning', 'info' ), true ) ? $notice['type'] : 'info';
		printf(
			'<div class="notice notice-%1$s is-dismissible fcms-flash" tabindex="-1"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( (string) ( $notice['text'] ?? '' ) )
		);
	}

	/**
	 * Stops the request when the user may not use the plugin screens.
	 *
	 * @return void
	 */
	private static function require_cap(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'multi-step-server-form-for-contact-form-7' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Redirects to a plugin screen and ends the request.
	 *
	 * @param array $args Query arguments.
	 * @return void
	 */
	private static function go( array $args ): void {
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Prints the opening of a plugin screen: wrapper, title and language button.
	 *
	 * @param string $title Screen title.
	 * @return void
	 */
	private static function open( string $title ): void {
		$lang = Language::is_rtl() ? 'he' : 'en';
		echo '<div class="wrap fcms-wrap" dir="' . esc_attr( Language::dir() ) . '" lang="' . esc_attr( $lang ) . '">';
		echo '<div class="fcms-header"><h1>' . esc_html( $title ) . '</h1>';
		Language::render_button();
		echo '</div>';
		// Admin notices are moved here by WordPress, below the title row.
		echo '<hr class="wp-header-end">';
		if ( ! Chains::cf7_ready() ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Contact Form 7 is required. Install and activate it to use Multi Step Server Form for Contact Form 7.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
		}
		self::print_notice();
	}

	/**
	 * Sends the current screen to the list, the creation form or the editor.
	 *
	 * @return void
	 */
	public static function route(): void {
		self::require_cap();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen selection.
		$chain = isset( $_GET['chain'] ) ? sanitize_key( wp_unslash( $_GET['chain'] ) ) : '';
		if ( 'edit' === $action && null !== Chains::get( $chain ) ) {
			self::render_editor( $chain );
		} elseif ( 'new' === $action ) {
			self::render_editor( '' );
		} else {
			self::render_list();
		}
	}

	/**
	 * Prints a page select field.
	 *
	 * @param string $name     Field name.
	 * @param int    $selected Selected page id; 0 = create a new page, -1 = no page.
	 * @param string $id       Field id.
	 * @return void
	 */
	private static function page_select( string $name, int $selected, string $id ): void {
		$pages = get_pages(
			array(
				'post_status' => array( 'publish', 'draft', 'private' ),
				'sort_column' => 'post_title',
			)
		);
		echo '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( $id ) . '">';
		echo '<option value="0"' . selected( 0, $selected, false ) . '>' . esc_html__( 'Create a new page for this chain', 'multi-step-server-form-for-contact-form-7' ) . '</option>';
		echo '<option value="-1"' . selected( -1, $selected, false ) . '>' . esc_html__( 'No page for now', 'multi-step-server-form-for-contact-form-7' ) . '</option>';
		foreach ( (array) $pages as $page ) {
			$label = '' !== $page->post_title ? $page->post_title : '#' . $page->ID;
			if ( 'publish' !== $page->post_status ) {
				$label .= ' (' . $page->post_status . ')';
			}
			echo '<option value="' . esc_attr( (string) $page->ID ) . '"' . selected( (int) $page->ID, $selected, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Prints a read-only shortcode field with a copy button.
	 *
	 * @param string $chain_id Chain id.
	 * @return void
	 */
	private static function shortcode_field( string $chain_id ): void {
		$field = 'fcms-sc-' . $chain_id;
		echo '<span class="fcms-copy-wrap" dir="ltr"><input type="text" readonly class="regular-text code fcms-shortcode" id="' . esc_attr( $field ) . '" value="' . esc_attr( Chains::shortcode( $chain_id ) ) . '" aria-label="' . esc_attr__( 'Shortcode', 'multi-step-server-form-for-contact-form-7' ) . '"> ';
		echo '<button type="button" class="button fcms-copy" data-target="' . esc_attr( $field ) . '">' . esc_html__( 'Copy', 'multi-step-server-form-for-contact-form-7' ) . '</button></span>';
	}

	/**
	 * Prints the chains list and the "create chain" form.
	 *
	 * @return void
	 */
	public static function render_list(): void {
		self::open( __( 'Multi Step Server Form for Contact Form 7', 'multi-step-server-form-for-contact-form-7' ) );
		$defs = Chains::all();
		echo '<p class="fcms-intro">' . esc_html__( 'A chain shows several Contact Form 7 forms as steps on one page. Each step is saved on the server, and the last step sends one email with the answers of every step.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		self::risk_notice();

		echo '<h2>' . esc_html__( 'Chains', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		if ( ! $defs ) {
			echo '<div class="fcms-empty"><p><strong>' . esc_html__( 'No chains yet.', 'multi-step-server-form-for-contact-form-7' ) . '</strong></p></div>';
		} else {
			echo '<table class="widefat striped fcms-table"><thead><tr>';
			echo '<th scope="col">' . esc_html__( 'Name', 'multi-step-server-form-for-contact-form-7' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Steps', 'multi-step-server-form-for-contact-form-7' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Page', 'multi-step-server-form-for-contact-form-7' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Status', 'multi-step-server-form-for-contact-form-7' ) . '</th>';
			echo '<th scope="col">' . esc_html__( 'Shortcode', 'multi-step-server-form-for-contact-form-7' ) . '</th>';
			echo '</tr></thead><tbody>';
			foreach ( $defs as $def ) {
				if ( ! is_array( $def ) || ! isset( $def['id'] ) ) {
					continue;
				}
				$id     = (string) $def['id'];
				$issues = Chains::health( $id );
				$errors = array_filter( $issues, array( self::class, 'is_error' ) );
				$edit   = add_query_arg(
					array(
						'page'   => 'fcms-chains',
						'action' => 'edit',
						'chain'  => $id,
					),
					admin_url( 'admin.php' )
				);
				echo '<tr><td data-colname="' . esc_attr__( 'Name', 'multi-step-server-form-for-contact-form-7' ) . '"><a href="' . esc_url( $edit ) . '"><strong><bdi>' . esc_html( (string) ( $def['title'] ?? $id ) ) . '</bdi></strong></a>';
				/* translators: %s: chain id, as used in the shortcode and in WP-CLI commands. */
				echo '<div class="fcms-chain-id">' . esc_html( sprintf( __( 'ID: %s', 'multi-step-server-form-for-contact-form-7' ), $id ) ) . '</div></td>';
				/* translators: %d: number of forms. */
				echo '<td data-colname="' . esc_attr__( 'Steps', 'multi-step-server-form-for-contact-form-7' ) . '">' . esc_html( sprintf( _n( '%d form', '%d forms', count( Chains::form_ids( $def ) ), 'multi-step-server-form-for-contact-form-7' ), count( Chains::form_ids( $def ) ) ) ) . '</td>';
				$page_id = (int) ( $def['page_id'] ?? 0 );
				echo '<td data-colname="' . esc_attr__( 'Page', 'multi-step-server-form-for-contact-form-7' ) . '">';
				if ( $page_id > 0 && get_post( $page_id ) ) {
					echo '<a href="' . esc_url( (string) get_permalink( $page_id ) ) . '"><bdi>' . esc_html( get_the_title( $page_id ) ) . '</bdi></a>';
				} else {
					echo esc_html__( 'None', 'multi-step-server-form-for-contact-form-7' );
				}
				echo '</td><td data-colname="' . esc_attr__( 'Status', 'multi-step-server-form-for-contact-form-7' ) . '">';
				if ( $errors ) {
					echo '<span class="fcms-badge fcms-badge-error">' . esc_html__( 'Locked: needs fixing', 'multi-step-server-form-for-contact-form-7' ) . '</span>';
				} elseif ( $issues ) {
					echo '<span class="fcms-badge fcms-badge-warning">' . esc_html__( 'Needs attention', 'multi-step-server-form-for-contact-form-7' ) . '</span>';
				} else {
					echo '<span class="fcms-badge fcms-badge-ok">' . esc_html__( 'Active', 'multi-step-server-form-for-contact-form-7' ) . '</span>';
				}
				echo '</td><td data-colname="' . esc_attr__( 'Shortcode', 'multi-step-server-form-for-contact-form-7' ) . '">';
				self::shortcode_field( $id );
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<div class="fcms-cards">';
		echo '<div class="fcms-card"><h2>' . esc_html__( 'Create a new chain', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'Creates one blank Contact Form 7 form per step and a page with the shortcode, in one click. The email is turned off on every step except the last one.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'fcms_create_chain' );
		echo '<input type="hidden" name="action" value="fcms_create_chain">';
		echo '<p><label for="fcms-new-title">' . esc_html__( 'Chain name', 'multi-step-server-form-for-contact-form-7' ) . '</label><br><input type="text" class="regular-text" name="title" id="fcms-new-title" required maxlength="100"></p>';
		echo '<p><label for="fcms-new-count">' . esc_html__( 'Number of steps', 'multi-step-server-form-for-contact-form-7' ) . '</label><br><input type="number" name="count" id="fcms-new-count" min="2" max="20" value="3" class="small-text"></p>';
		echo '<p><label for="fcms-new-page">' . esc_html__( 'Page', 'multi-step-server-form-for-contact-form-7' ) . '</label><br>';
		self::page_select( 'page_id', 0, 'fcms-new-page' );
		echo '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Create chain', 'multi-step-server-form-for-contact-form-7' ) . '</button></p>';
		echo '</form></div>';

		$new_url = add_query_arg(
			array(
				'page'   => 'fcms-chains',
				'action' => 'new',
			),
			admin_url( 'admin.php' )
		);
		echo '<div class="fcms-card"><h2>' . esc_html__( 'Build from existing forms', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'Choose forms that already exist in Contact Form 7, put them in order, and choose the page.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $new_url ) . '">' . esc_html__( 'Choose forms', 'multi-step-server-form-for-contact-form-7' ) . '</a></p></div>';
		echo '</div></div>';
	}

	/**
	 * Tells whether a health issue is an error (callback of array_filter).
	 *
	 * @param array $issue Issue.
	 * @return bool
	 */
	public static function is_error( $issue ): bool {
		return is_array( $issue ) && 'error' === ( $issue['level'] ?? '' );
	}

	/**
	 * Prints the chain editor. An empty chain id shows the editor of a new chain built from existing forms.
	 *
	 * @param string $chain_id Chain id, or '' for a new chain.
	 * @return void
	 */
	public static function render_editor( string $chain_id ): void {
		$def   = '' !== $chain_id ? Chains::get( $chain_id ) : null;
		$title = $def ? (string) ( $def['title'] ?? $chain_id ) : '';
		/* translators: %s: chain name. */
		self::open( $def ? sprintf( __( 'Edit chain: %s', 'multi-step-server-form-for-contact-form-7' ), $title ) : __( 'New chain from existing forms', 'multi-step-server-form-for-contact-form-7' ) );
		echo '<p><a href="' . esc_url( admin_url( 'admin.php?page=fcms-chains' ) ) . '">' . esc_html__( 'Back to all chains', 'multi-step-server-form-for-contact-form-7' ) . '</a></p>';

		if ( $def ) {
			self::render_health( $chain_id, (int) ( $def['page_id'] ?? 0 ) );
		}

		$forms   = Chains::forms_list();
		$ids     = $def ? Chains::form_ids( $def ) : array();
		$page_id = $def ? (int) ( $def['page_id'] ?? 0 ) : 0;
		if ( $def && $page_id <= 0 ) {
			$page_id = -1;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fcms-editor">';
		wp_nonce_field( 'fcms_save_chain' );
		echo '<input type="hidden" name="action" value="fcms_save_chain">';
		echo '<input type="hidden" name="chain" value="' . esc_attr( $chain_id ) . '">';
		echo '<p><label for="fcms-title"><strong>' . esc_html__( 'Chain name', 'multi-step-server-form-for-contact-form-7' ) . '</strong></label><br><input type="text" class="regular-text" name="title" id="fcms-title" value="' . esc_attr( $title ) . '" required maxlength="100"></p>';

		echo '<h2>' . esc_html__( 'Steps', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Put the forms in the order the visitor fills them in. The last form is the final step: it sends the email with the answers of every step. Every other form sends no email: the plugin adds one skip_mail line to its Additional Settings and does not change its Mail tab. The line is removed when the form leaves the chain.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<ol class="fcms-steps" id="fcms-steps">';
		foreach ( $ids as $form_id ) {
			$label = $forms[ $form_id ] ?? '#' . $form_id;
			self::step_row( (string) $form_id, $label, $form_id );
		}
		echo '</ol>';
		echo '<p class="fcms-empty-steps"' . ( $ids ? ' hidden' : '' ) . '>' . esc_html__( 'Add at least two forms.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<div class="notice notice-error inline fcms-steps-error" id="fcms-steps-error" role="alert" tabindex="-1" hidden><p>' . esc_html__( 'A chain needs at least two forms. Add another step, then save again.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
		echo '<div class="screen-reader-text" aria-live="polite" id="fcms-live"></div>';

		echo '<p class="fcms-add"><label for="fcms-add-form">' . esc_html__( 'Add a step', 'multi-step-server-form-for-contact-form-7' ) . '</label> ';
		echo '<select id="fcms-add-form">';
		echo '<option value="new">' . esc_html__( '+ New blank form', 'multi-step-server-form-for-contact-form-7' ) . '</option>';
		// On a new chain built from existing forms, the first free form is preselected instead of "New blank form".
		$preselect = '' === $chain_id;
		foreach ( $forms as $form_id => $form_title ) {
			$used     = Chains::chain_using_form( (int) $form_id, $chain_id );
			$disabled = '' !== $used || in_array( (int) $form_id, $ids, true );
			$selected = $preselect && ! $disabled;
			if ( $selected ) {
				$preselect = false;
			}
			$label    = $form_title . ' (#' . $form_id . ')';
			if ( '' !== $used ) {
				/* translators: %s: chain id. */
				$label .= ' ' . sprintf( __( '(used in chain %s)', 'multi-step-server-form-for-contact-form-7' ), $used );
			}
			echo '<option value="' . esc_attr( (string) $form_id ) . '"' . disabled( $disabled, true, false ) . selected( $selected, true, false ) . ( '' !== $used ? ' data-locked="1"' : '' ) . ' data-title="' . esc_attr( $form_title ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> <button type="button" class="button" id="fcms-add-button">' . esc_html__( 'Add', 'multi-step-server-form-for-contact-form-7' ) . '</button></p>';

		echo '<h2>' . esc_html__( 'Page', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The page shows the chain. It needs only the shortcode; the plugin adds it to the page you choose.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<p><label for="fcms-page">' . esc_html__( 'Page of this chain', 'multi-step-server-form-for-contact-form-7' ) . '</label><br>';
		self::page_select( 'page_id', $page_id, 'fcms-page' );
		echo '</p>';
		if ( $def ) {
			echo '<p>' . esc_html__( 'Shortcode:', 'multi-step-server-form-for-contact-form-7' ) . ' ';
			self::shortcode_field( $chain_id );
			echo '</p>';
		}
		echo '<p class="submit"><button type="submit" class="button button-primary">' . esc_html( $def ? __( 'Save changes', 'multi-step-server-form-for-contact-form-7' ) : __( 'Create chain', 'multi-step-server-form-for-contact-form-7' ) ) . '</button></p>';
		echo '</form>';

		if ( $def ) {
			self::render_content( $chain_id, $ids, $forms );
			self::render_disconnect( $chain_id );
		}
		echo '</div>';
	}

	/**
	 * Prints one row of the steps list.
	 *
	 * @param string $value   Value of the hidden field (form id, or "new").
	 * @param string $label   Form title.
	 * @param int    $form_id Form id, or 0 for a new form.
	 * @return void
	 */
	private static function step_row( string $value, string $label, int $form_id ): void {
		echo '<li class="fcms-step" data-title="' . esc_attr( $label ) . '">';
		echo '<span class="fcms-handle dashicons dashicons-menu" aria-hidden="true"></span>';
		echo '<input type="hidden" name="forms[]" value="' . esc_attr( $value ) . '">';
		echo '<span class="fcms-step-title">';
		if ( $form_id > 0 ) {
			echo '<a href="' . esc_url( admin_url( 'admin.php?page=wpcf7&post=' . $form_id . '&action=edit' ) ) . '"><bdi>' . esc_html( $label ) . '</bdi></a> <span class="fcms-id">#' . esc_html( (string) $form_id ) . '</span>';
		} else {
			echo '<bdi>' . esc_html( $label ) . '</bdi>';
		}
		echo '</span>';
		echo '<span class="fcms-badge fcms-step-badge"></span>';
		echo '<span class="fcms-step-actions">';
		/* translators: %s: form title. */
		echo '<button type="button" class="button button-small fcms-up" aria-label="' . esc_attr( sprintf( __( 'Move %s up', 'multi-step-server-form-for-contact-form-7' ), $label ) ) . '">' . esc_html__( 'Up', 'multi-step-server-form-for-contact-form-7' ) . '</button> ';
		/* translators: %s: form title. */
		echo '<button type="button" class="button button-small fcms-down" aria-label="' . esc_attr( sprintf( __( 'Move %s down', 'multi-step-server-form-for-contact-form-7' ), $label ) ) . '">' . esc_html__( 'Down', 'multi-step-server-form-for-contact-form-7' ) . '</button> ';
		/* translators: %s: form title. */
		echo '<button type="button" class="button button-small button-link-delete fcms-remove" aria-label="' . esc_attr( sprintf( __( 'Remove %s', 'multi-step-server-form-for-contact-form-7' ), $label ) ) . '">' . esc_html__( 'Remove', 'multi-step-server-form-for-contact-form-7' ) . '</button>';
		echo '</span></li>';
	}

	/**
	 * Prints the health check of a chain.
	 *
	 * @param string $chain_id Chain id.
	 * @param int    $page_id  Page id.
	 * @return void
	 */
	private static function render_health( string $chain_id, int $page_id ): void {
		$issues = Chains::health( $chain_id );
		echo '<div class="fcms-health">';
		echo '<h2>' . esc_html__( 'Health check', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		if ( ! $issues ) {
			echo '<p class="fcms-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'All checks passed. The chain is active.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
			return;
		}
		$mail_button = false;
		echo '<ul>';
		foreach ( $issues as $issue ) {
			$is_error = 'error' === $issue['level'];
			echo '<li class="' . esc_attr( $is_error ? 'fcms-issue-error' : 'fcms-issue-warning' ) . '">';
			echo '<span class="dashicons ' . esc_attr( $is_error ? 'dashicons-dismiss' : 'dashicons-warning' ) . '" aria-hidden="true"></span> ';
			echo '<strong>' . esc_html( $is_error ? __( 'Error:', 'multi-step-server-form-for-contact-form-7' ) : __( 'Warning:', 'multi-step-server-form-for-contact-form-7' ) ) . '</strong> ' . esc_html( $issue['message'] );
			if ( 'page_without_shortcode' === $issue['code'] && $page_id > 0 ) {
				echo ' <form method="post" class="fcms-inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fcms_add_shortcode' );
				echo '<input type="hidden" name="action" value="fcms_add_shortcode"><input type="hidden" name="chain" value="' . esc_attr( $chain_id ) . '">';
				echo '<button type="submit" class="button button-small">' . esc_html__( 'Add the shortcode to the page', 'multi-step-server-form-for-contact-form-7' ) . '</button></form>';
			}
			if ( 'mail_missing_fields' === $issue['code'] && ! $mail_button ) {
				$mail_button = true;
				echo ' <form method="post" class="fcms-inline fcms-add-mail" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fcms_add_mail_fields' );
				echo '<input type="hidden" name="action" value="fcms_add_mail_fields"><input type="hidden" name="chain" value="' . esc_attr( $chain_id ) . '">';
				echo '<button type="submit" class="button button-small">' . esc_html__( 'Add the missing fields to the email', 'multi-step-server-form-for-contact-form-7' ) . '</button></form>';
			}
			echo '</li>';
		}
		echo '</ul>';
		if ( array_filter( $issues, array( self::class, 'is_error' ) ) ) {
			echo '<p>' . esc_html__( 'While there is an error, every form of this chain refuses submissions and sends no email.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Returns the label of a sync state.
	 *
	 * @param string $state same, differs, no_source or no_form.
	 * @return string
	 */
	private static function state_label( string $state ): string {
		switch ( $state ) {
			case 'same':
				return __( 'Same as the source', 'multi-step-server-form-for-contact-form-7' );
			case 'differs':
				return __( 'Differs from the source', 'multi-step-server-form-for-contact-form-7' );
			case 'no_source':
				return __( 'No source yet', 'multi-step-server-form-for-contact-form-7' );
			default:
				return __( 'Form missing', 'multi-step-server-form-for-contact-form-7' );
		}
	}

	/**
	 * Prints the "Form content" section: one row per step with paste, upload, update and restore.
	 *
	 * @param string $chain_id Chain id.
	 * @param int[]  $ids      Form ids in order.
	 * @param array  $forms    Form titles by id.
	 * @return void
	 */
	private static function render_content( string $chain_id, array $ids, array $forms ): void {
		echo '<h2>' . esc_html__( 'Form content', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Paste the text of the Form tab of each step, or upload it as a .txt or .html file. The plugin writes it into the Form tab of Contact Form 7 only; Mail, Messages and Additional Settings are not changed. The previous text is backed up and can be restored.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'The source is the last text you pasted or uploaded here; the plugin keeps it. "State" compares it with the current Form tab, so you can see when someone changed the form in Contact Form 7 after that.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		$differs = 0;
		echo '<table class="widefat striped fcms-content"><thead><tr><th scope="col">' . esc_html__( 'Step', 'multi-step-server-form-for-contact-form-7' ) . '</th><th scope="col">' . esc_html__( 'Form', 'multi-step-server-form-for-contact-form-7' ) . '</th><th scope="col">' . esc_html__( 'State', 'multi-step-server-form-for-contact-form-7' ) . '</th><th scope="col">' . esc_html__( 'Update', 'multi-step-server-form-for-contact-form-7' ) . '</th></tr></thead><tbody>';
		foreach ( $ids as $n => $form_id ) {
			$state    = Chains::source_state( $form_id );
			$differs += 'differs' === $state ? 1 : 0;
			echo '<tr><td data-colname="' . esc_attr__( 'Step', 'multi-step-server-form-for-contact-form-7' ) . '">' . esc_html( (string) ( $n + 1 ) ) . '</td><td data-colname="' . esc_attr__( 'Form', 'multi-step-server-form-for-contact-form-7' ) . '"><bdi>' . esc_html( $forms[ $form_id ] ?? '#' . $form_id ) . '</bdi></td>';
			echo '<td data-colname="' . esc_attr__( 'State', 'multi-step-server-form-for-contact-form-7' ) . '"><span class="fcms-badge fcms-state-' . esc_attr( $state ) . '">' . esc_html( self::state_label( $state ) ) . '</span></td><td data-colname="' . esc_attr__( 'Update', 'multi-step-server-form-for-contact-form-7' ) . '">';
			if ( 'no_form' !== $state ) {
				$field = 'fcms-src-' . $form_id;
				echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'fcms_sync' );
				echo '<input type="hidden" name="action" value="fcms_sync"><input type="hidden" name="chain" value="' . esc_attr( $chain_id ) . '"><input type="hidden" name="form_id" value="' . esc_attr( (string) $form_id ) . '">';
				echo '<details><summary>' . esc_html__( 'Paste or upload content', 'multi-step-server-form-for-contact-form-7' ) . '</summary>';
				echo '<p><label for="' . esc_attr( $field ) . '">' . esc_html__( 'Form tab text', 'multi-step-server-form-for-contact-form-7' ) . '</label><br><textarea dir="ltr" class="large-text code" rows="8" name="source" id="' . esc_attr( $field ) . '"></textarea></p>';
				echo '<p><label for="' . esc_attr( $field . '-file' ) . '">' . esc_html__( 'Or upload a .txt or .html file', 'multi-step-server-form-for-contact-form-7' ) . '</label><br><input type="file" name="source_file" id="' . esc_attr( $field . '-file' ) . '" accept=".txt,.html,.htm,text/plain,text/html"></p>';
				echo '<p><button type="submit" name="op" value="apply" class="button button-primary">' . esc_html__( 'Save and update the form', 'multi-step-server-form-for-contact-form-7' ) . '</button></p>';
				echo '<p><label>' . esc_html__( 'Current text of the Form tab', 'multi-step-server-form-for-contact-form-7' ) . '<br><textarea dir="ltr" class="large-text code" rows="6" readonly>' . esc_textarea( (string) get_post_meta( $form_id, '_form', true ) ) . '</textarea></label></p>';
				echo '</details>';
				if ( 'differs' === $state ) {
					echo '<button type="submit" name="op" value="update" class="button">' . esc_html__( 'Update from the saved source', 'multi-step-server-form-for-contact-form-7' ) . '</button> ';
				}
				if ( Chains::backups( $form_id ) ) {
					echo '<button type="submit" name="op" value="restore" class="button button-small fcms-restore">' . esc_html__( 'Restore the previous version', 'multi-step-server-form-for-contact-form-7' ) . '</button>';
				}
				echo '</form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $differs > 0 ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fcms-bulk">';
			wp_nonce_field( 'fcms_sync' );
			echo '<input type="hidden" name="action" value="fcms_sync"><input type="hidden" name="chain" value="' . esc_attr( $chain_id ) . '">';
			/* translators: %d: number of forms. */
			echo '<button type="submit" name="op" value="update_all" class="button">' . esc_html( sprintf( __( 'Update all forms that differ (%d)', 'multi-step-server-form-for-contact-form-7' ), $differs ) ) . '</button></form>';
		}
	}

	/**
	 * Prints the "Delete chain" section.
	 *
	 * @param string $chain_id Chain id.
	 * @return void
	 */
	private static function render_disconnect( string $chain_id ): void {
		echo '<h2>' . esc_html__( 'Delete chain', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Deletes only the chain. The forms and the page are kept, and every form sends its own email again.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="fcms-disconnect">';
		wp_nonce_field( 'fcms_disconnect_chain' );
		echo '<input type="hidden" name="action" value="fcms_disconnect_chain"><input type="hidden" name="chain" value="' . esc_attr( $chain_id ) . '">';
		echo '<button type="submit" class="button button-link-delete">' . esc_html__( 'Delete chain (forms and page are kept)', 'multi-step-server-form-for-contact-form-7' ) . '</button></form>';
	}

	/**
	 * Prints the short "use at your own risk" notice shown on the plugin screens.
	 *
	 * @return void
	 */
	private static function risk_notice(): void {
		echo '<div class="notice notice-info inline fcms-risk"><p><strong>' . esc_html__( 'Use at your own risk.', 'multi-step-server-form-for-contact-form-7' ) . '</strong> ' . esc_html__( 'This plugin is free software, provided as is, without any warranty. Test every chain on your site before you rely on it, and keep backups. The developer accepts no liability for any loss or damage that may result from using the plugin.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
	}

	/**
	 * Prints the "Settings & Help" screen.
	 *
	 * @return void
	 */
	public static function render_settings(): void {
		self::require_cap();
		self::open( __( 'Settings & Help', 'multi-step-server-form-for-contact-form-7' ) );
		$steps = self::help_steps();
		self::render_toc( $steps );

		echo '<h2 id="fcms-how">' . esc_html__( 'How it works', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'A chain shows several Contact Form 7 forms as steps on one page. The visitor fills in one step at a time; every step is saved on the server, and the last step sends one email with the answers of all steps. Follow these steps to set one up. The numbers in each picture match the numbered explanations above it.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<ol class="fcms-guide">';
		foreach ( $steps as $n => $step ) {
			self::render_help_step( $n + 1, $step );
		}
		echo '</ol>';

		echo '<h2 id="fcms-key">' . esc_html__( 'Encryption key', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'The answers of each step wait on the server, encrypted, until the last step is sent.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		$source = Crypt::key_source();
		if ( 'constant' === $source ) {
			echo '<p class="fcms-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'The key is set in wp-config.php (FCMS_KEY).', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
			if ( strlen( (string) FCMS_KEY ) < 32 ) {
				echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The key in wp-config.php is shorter than 32 characters. Use a long random key, such as the line below.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
				echo '<p class="fcms-copy-wrap" dir="ltr"><code>' . esc_html( "define( 'FCMS_KEY', '" . Crypt::suggest_key() . "' );" ) . '</code></p>';
			}
		} else {
			Crypt::ensure_secret();
			echo '<p class="fcms-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'The plugin created a random key and keeps it in the database. Nothing else is needed.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
			echo '<p>' . esc_html__( 'Optional, for more security: keep the key outside the database. Copy this line into wp-config.php, above the line "That\'s all, stop editing". Steps that visitors started before the change cannot be continued.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
			$line = "define( 'FCMS_KEY', '" . Crypt::suggest_key() . "' );";
			echo '<p class="fcms-copy-wrap fcms-key" dir="ltr"><input type="text" readonly class="large-text code" id="fcms-key-line" value="' . esc_attr( $line ) . '" aria-label="' . esc_attr__( 'Line for wp-config.php', 'multi-step-server-form-for-contact-form-7' ) . '" aria-describedby="fcms-key-note"> ';
			echo '<button type="button" class="button fcms-copy" data-target="fcms-key-line">' . esc_html__( 'Copy', 'multi-step-server-form-for-contact-form-7' ) . '</button></p>';
			echo '<p class="description" id="fcms-key-note">' . esc_html__( 'A new random key is suggested each time this screen is loaded. Any of them works; copy one line and keep it.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		}

		self::render_file_check();

		echo '<h2 id="fcms-warranty">' . esc_html__( 'No warranty', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		self::risk_notice();
		echo '<p>' . esc_html__( 'This plugin is released under the GNU General Public License, version 2 or later. As the license says in sections 11 and 12, the program is provided "as is", without warranty of any kind, and the entire risk as to its quality and performance is with you. No copyright holder is liable for damages arising from its use, including loss of data or lost submissions.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<h2 id="fcms-deactivate">' . esc_html__( 'Deactivating the plugin', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'Deactivating the plugin gives every form of every chain its email back, and the chain pages show the shortcode as plain text until you activate the plugin again. Activating it again sets the chains up again. Delete a chain only when you want to remove it for good.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';

		echo '<h2 id="fcms-cli">' . esc_html__( 'Command line (optional)', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'With WP-CLI the same actions are available:', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '<pre dir="ltr" class="fcms-pre">wp multi-step-server-form list
wp multi-step-server-form create --title="Order" --steps=3
wp multi-step-server-form create --title="Order" --forms=12,13,14 --page=new
wp multi-step-server-form apply &lt;chain&gt;
wp multi-step-server-form import-form &lt;chain&gt; &lt;step&gt; &lt;file&gt;
wp multi-step-server-form disconnect &lt;chain&gt;</pre>';
		echo '</div>';
	}

	/**
	 * Prints the table of contents of the "Settings & Help" screen.
	 *
	 * @param array $steps Steps of the guide, as returned by help_steps().
	 * @return void
	 */
	private static function render_toc( array $steps ): void {
		echo '<nav class="fcms-toc" aria-labelledby="fcms-toc-title"><h2 id="fcms-toc-title">' . esc_html__( 'On this screen', 'multi-step-server-form-for-contact-form-7' ) . '</h2><ol>';
		echo '<li><a href="#fcms-how">' . esc_html__( 'How it works', 'multi-step-server-form-for-contact-form-7' ) . '</a><ol>';
		foreach ( $steps as $n => $step ) {
			echo '<li><a href="' . esc_attr( '#fcms-step-' . ( $n + 1 ) ) . '">' . esc_html( $step['title'] ) . '</a></li>';
		}
		echo '</ol></li>';
		$sections = array(
			'fcms-key'        => __( 'Encryption key', 'multi-step-server-form-for-contact-form-7' ),
			'fcms-files'      => __( 'File check', 'multi-step-server-form-for-contact-form-7' ),
			'fcms-warranty'   => __( 'No warranty', 'multi-step-server-form-for-contact-form-7' ),
			'fcms-deactivate' => __( 'Deactivating the plugin', 'multi-step-server-form-for-contact-form-7' ),
			'fcms-cli'        => __( 'Command line (optional)', 'multi-step-server-form-for-contact-form-7' ),
		);
		foreach ( $sections as $anchor => $label ) {
			echo '<li><a href="' . esc_attr( '#' . $anchor ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ol></nav>';
	}

	/**
	 * Prints one step of the guide: heading, introduction, numbered explanations, notes and the screenshot.
	 *
	 * @param int   $number Step number.
	 * @param array $step   Step, as returned by help_steps().
	 * @return void
	 */
	private static function render_help_step( int $number, array $step ): void {
		echo '<li class="fcms-guide-step" id="' . esc_attr( 'fcms-step-' . $number ) . '">';
		/* translators: 1: step number of the guide, 2: title of the step. */
		echo '<h3>' . esc_html( sprintf( __( 'Step %1$d: %2$s', 'multi-step-server-form-for-contact-form-7' ), $number, $step['title'] ) ) . '</h3>';
		echo '<div class="fcms-guide-body"><div class="fcms-guide-text">';
		if ( '' !== $step['intro'] ) {
			echo '<p>' . esc_html( $step['intro'] ) . '</p>';
		}
		if ( $step['points'] ) {
			echo '<ol class="fcms-callouts">';
			foreach ( $step['points'] as $point ) {
				echo '<li>' . esc_html( $point ) . '</li>';
			}
			echo '</ol>';
		}
		foreach ( $step['notes'] as $note ) {
			if ( is_array( $note ) ) {
				echo '<p><strong>' . esc_html( $note[0] ) . '</strong> ' . esc_html( $note[1] ) . '</p>';
			} else {
				echo '<p>' . esc_html( $note ) . '</p>';
			}
		}
		echo '</div>';
		self::help_figure( $number, $step['image'], $step['alt'] );
		echo '</div></li>';
	}

	/**
	 * Prints a screenshot of the guide. The Hebrew set is shown when the plugin interface is in Hebrew; a picture
	 * missing from that set falls back to the English one. Images are local files of the plugin.
	 *
	 * @param int    $number Step number, used in the caption.
	 * @param string $file   File name (e.g. 01-create-chain.png); the file inside assets/images/help/<language>/ is help-<language>-<File name>.
	 * @param string $alt    Text alternative of the picture.
	 * @return void
	 */
	private static function help_figure( int $number, string $file, string $alt ): void {
		$file = sanitize_file_name( $file );
		$path = '';
		foreach ( array_unique( array( Language::is_rtl() ? 'he' : 'en', 'en' ) ) as $lang ) {
			if ( is_file( FCMS_DIR . 'assets/images/help/' . $lang . '/help-' . $lang . '-' . $file ) ) {
				$path = 'assets/images/help/' . $lang . '/help-' . $lang . '-' . $file;
				break;
			}
		}
		if ( '' === $path ) {
			return;
		}
		$size = wp_getimagesize( FCMS_DIR . $path );
		echo '<figure class="fcms-shot">';
		echo '<a href="' . esc_url( FCMS_URL . $path ) . '" target="_blank" rel="noopener">';
		echo '<img src="' . esc_url( FCMS_URL . $path ) . '" alt="' . esc_attr( $alt ) . '"';
		if ( is_array( $size ) && $size[0] > 0 && $size[1] > 0 ) {
			echo ' width="' . esc_attr( (string) (int) $size[0] ) . '" height="' . esc_attr( (string) (int) $size[1] ) . '"';
		}
		echo ' loading="lazy" decoding="async"></a>';
		/* translators: %d: picture number, the same as the step number of the guide. */
		echo '<figcaption>' . esc_html( sprintf( __( 'Picture %d. Click the picture to open it at full size.', 'multi-step-server-form-for-contact-form-7' ), $number ) ) . '</figcaption>';
		echo '</figure>';
	}

	/**
	 * Returns the steps of the guide on the "Settings & Help" screen. Each numbered point matches the number drawn
	 * on the screenshot of the step.
	 *
	 * @return array List of array( 'title', 'intro', 'points', 'notes', 'image', 'alt' ).
	 */
	private static function help_steps(): array {
		return array(
			array(
				'title'  => __( 'Create a chain in one click', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
				'intro'  => __( 'The quickest way to start. Open Multi Step Forms > Chains and use the "Create a new chain" box.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Type a name for the chain, for example "Service request". The new page gets the same name.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Choose how many steps the chain has, from 2 to 20. Each step is one Contact Form 7 form.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Choose the page. The default, "Create a new page for this chain", makes a new page with the shortcode already in it.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Click "Create chain". The plugin creates one blank form per step and the page, turns off the email of every step except the last one, and opens the chain editor.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(),
				'image'  => '01-create-chain.png',
				/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
				'alt'    => __( 'The "Create a new chain" box on the Chains screen, with the chain name, the number of steps, the page and the "Create chain" button.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'Or build a chain from forms you already have', 'multi-step-server-form-for-contact-form-7' ),
				/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
				'intro'  => __( 'If your forms already exist in Contact Form 7, click "Choose forms" in the "Build from existing forms" box.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'In "Add a step", choose a form. A form that is already used in another chain cannot be chosen.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Click "Add". Repeat for every step, in the order the visitor fills them in.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Change the order by dragging a step, or with Up and Down. "Remove" takes a form out of the list; the form itself is not deleted.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Choose the page that shows the chain: a new page, an existing page, or no page for now.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Click "Create chain".', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(),
				'image'  => '02-build-from-forms.png',
				/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
				'alt'    => __( 'The screen for a new chain from existing forms, with two forms added as steps, the page choice and the "Create chain" button.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'The chain editor: steps, order, page, shortcode and health check', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => __( 'Click the name of a chain on the Chains screen to open its editor.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Health check: tells whether the chain is ready. "All checks passed" means the chain is active. Step 8 explains the warnings.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Steps: the forms in the order the visitor fills them in. Drag a step, or use Up and Down, to change the order. Click the name of a form to open it in Contact Form 7.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'The label shows what each step does. The last step sends the email; every other step saves the answers and sends no email.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Add a step: adds another existing form, or a new blank form, at the end of the list.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Page: the page that shows the chain. The plugin adds the shortcode to the page you choose.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Shortcode: copy it if you want to show the chain on another page yourself.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Click "Save changes". Nothing is changed before you save.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(),
				'image'  => '03-chain-editor.png',
				/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
				'alt'    => __( 'The chain editor with the health check, the list of steps and their labels, "Add a step", the page, the shortcode and the "Save changes" button.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'Edit the fields of each step in Contact Form 7', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => __( 'Each step is a normal Contact Form 7 form. In the chain editor, click the name of a step to open it.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
					__( 'In the Form tab, add the fields of this step. Give each field a name that no other step uses, for example fc-name in step 1 and fc-email in step 2. Two fields with the same name would overwrite each other in the email.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
					__( 'You do not need to change the email settings of the first steps. The plugin turns their email off for you with a skip_mail line in the Additional Settings tab, and removes the line when the form leaves the chain.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'Click "Save" in Contact Form 7.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'You can also paste the text of each form in "Form content" at the bottom of the chain editor.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'image'  => '04-cf7-form-tab.png',
				/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
				'alt'    => __( 'The Form tab of step 2 in Contact Form 7, with a field named fc-email.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'Write the email in the Mail tab of the last form', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => __( 'Only the last form of the chain sends an email. Open it in Contact Form 7, then open its Mail tab.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					__( 'The list of mail-tags includes the fields of every step of the chain, not only the fields of this form.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Fill in To, From and Subject as for any Contact Form 7 form.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
					__( 'In Message body, use the fields of every step, for example [fc-name] from step 1, [fc-email] from step 2 and [fc-message] from step 3. Then save the form.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(
					/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
					__( 'Shortcut: put [fcms_all_steps] in Message body. It prints every answer of every step, one "Label: answer" line each. The label is the text of the label around the field in the Form tab, or the field name.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( 'If the email leaves out a field of an earlier step, the health check of the chain warns you, and the button "Add the missing fields to the email" adds one line for each missing field.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'image'  => '05-cf7-mail-tab.png',
				'alt'    => __( 'The Mail tab of the last form in Contact Form 7. The message body uses fields from all three steps.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'The page as the visitor sees it', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => __( 'Open the page of the chain to test it. The visitor sees one step at a time, in the language of the site.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					__( 'The numbers show the progress. A step that is already done can be clicked to go back to it.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( '"Back" returns to the previous step. The answers given there are filled in again.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'Each step is checked when the visitor clicks the button, so a mistake, such as an email address that is not valid, is shown on the same step.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'The button saves the step on the server and opens the next step.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(),
				'image'  => '06-visitor-step.png',
				'alt'    => __( 'Step 2 of 3 on the page: the progress numbers, the Back link, an email field with an error message, and the button.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'The finished screen and the one email', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => '',
				'points' => array(
					__( 'After the last step, the visitor sees the usual thank-you message of Contact Form 7.', 'multi-step-server-form-for-contact-form-7' ),
					__( 'You receive one email, written by the Mail tab of the last form, with the answers of every step. The saved steps are then removed from the server.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(),
				'image'  => '07-finished-and-email.png',
				'alt'    => __( 'The thank-you message after the last step, and the one email with the answers of all three steps.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'Health check warnings and how to fix them', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => __( 'The health check at the top of the chain editor lists what needs attention. A warning means the chain works, but something should be fixed. An error locks the chain: its forms refuse submissions and send no email until it is fixed.', 'multi-step-server-form-for-contact-form-7' ),
				'points' => array(
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( '"The page does not contain the shortcode of this chain": click "Add the shortcode to the page", or paste the shortcode into the page yourself.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( '"The Mail tab of the last form does not show these answers of earlier steps": click "Add the missing fields to the email" and confirm. One line "Label: [field]" is added for each missing field, above the signature line of the email. Or put [fcms_all_steps] in Message body.', 'multi-step-server-form-for-contact-form-7' ),
					/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
					__( '"The field ... appears in steps ...": rename the field in one of the forms, so that each step uses its own names.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(
					__( 'Other messages you may see:', 'multi-step-server-form-for-contact-form-7' ),
					array(
						__( 'No page is linked to this chain.', 'multi-step-server-form-for-contact-form-7' ),
						/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
						__( 'Choose a page in "Page of this chain" and save.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'The page of this chain is not published.', 'multi-step-server-form-for-contact-form-7' ),
						__( 'Publish the page in WordPress.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'The email of a step is not turned off.', 'multi-step-server-form-for-contact-form-7' ),
						/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
						__( 'Click "Save changes" in the chain editor.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'A step has a file field.', 'multi-step-server-form-for-contact-form-7' ),
						__( 'Move the file field to the last step.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'A form does not exist or is in the trash (error).', 'multi-step-server-form-for-contact-form-7' ),
						__( 'Restore the form in Contact Form 7, or remove the step and choose another form.', 'multi-step-server-form-for-contact-form-7' ),
					),
				),
				'image'  => '08-health-check.png',
				'alt'    => __( 'A health check with three warnings: the page has no shortcode, the email leaves out a field of an earlier step, and one field name is used in two steps.', 'multi-step-server-form-for-contact-form-7' ),
			),
			array(
				'title'  => __( 'Troubleshooting', 'multi-step-server-form-for-contact-form-7' ),
				'intro'  => '',
				'points' => array(
					/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
					__( 'The Additional Settings tab of every step except the last one holds the lines of the plugin, between "# multi-step-server-form:begin" and "# multi-step-server-form:end". They turn the email of that step off. Do not edit or remove them; the plugin manages them.', 'multi-step-server-form-for-contact-form-7' ),
				),
				'notes'  => array(
					array(
						__( 'Caching or a CDN:', 'multi-step-server-form-for-contact-form-7' ),
						/* translators: Keep field names, mail-tags, file names and code (such as fc-name, [fc-email], skip_mail, fcms_) unchanged. */
						__( 'the chain page must not be cached. The plugin asks browsers and caches not to store it, but some caching plugins and CDNs ignore this. Exclude the chain page from the cache, and bypass the cache for visitors who have a cookie whose name starts with fcms_.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'No email received:', 'multi-step-server-form-for-contact-form-7' ),
						__( 'first send a normal Contact Form 7 form on your site. If that email does not arrive either, the mail settings of the site need fixing, for example with an SMTP plugin. Then check the Mail tab of the last form, and check that the health check shows no error.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'File fields:', 'multi-step-server-form-for-contact-form-7' ),
						__( 'put them in the last step only. Files are not kept between steps.', 'multi-step-server-form-for-contact-form-7' ),
					),
					array(
						__( 'Deactivation:', 'multi-step-server-form-for-contact-form-7' ),
						/* translators: Text in double quotes is a label of the plugin or of Contact Form 7; use the same translation as that label. */
						__( 'deactivating the plugin gives every form its email back, and the page shows the shortcode as plain text. See "Deactivating the plugin" below.', 'multi-step-server-form-for-contact-form-7' ),
					),
				),
				'image'  => '09-additional-settings.png',
				'alt'    => __( 'The Additional Settings tab of step 1 in Contact Form 7, with the lines that the plugin added to turn the email of the step off.', 'multi-step-server-form-for-contact-form-7' ),
			),
		);
	}

	/**
	 * Prints the "File check" section: compares the plugin files with the checksums.json manifest of the release.
	 *
	 * @return void
	 */
	private static function render_file_check(): void {
		echo '<h2 id="fcms-files">' . esc_html__( 'File check', 'multi-step-server-form-for-contact-form-7' ) . '</h2>';
		echo '<p>' . esc_html__( 'Compares the files of the plugin with the list of files and checksums written when this version was built. A changed file can mean an edit, a failed update or an attack. A PHP, JS or CSS file that is not in the list is usually left over from an older version after the plugin was uploaded by hand.', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$check = Integrity::check();
		if ( 'missing' === $check['status'] ) {
			/* translators: checksums.json is a file name; keep it unchanged. */
			echo '<div class="notice notice-warning inline fcms-file-check"><p>' . esc_html__( 'File check is not available: checksums.json is missing.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
			return;
		}
		if ( 'invalid' === $check['status'] ) {
			/* translators: checksums.json is a file name; keep it unchanged. */
			echo '<div class="notice notice-warning inline fcms-file-check"><p>' . esc_html__( 'File check is not available: checksums.json is not valid.', 'multi-step-server-form-for-contact-form-7' ) . '</p></div>';
			return;
		}
		if ( FCMS_VERSION !== $check['version'] ) {
			/* translators: 1: version written in checksums.json, 2: version of the plugin. */
			echo '<div class="notice notice-warning inline fcms-file-check"><p>' . esc_html( sprintf( __( 'checksums.json belongs to version %1$s, but the plugin is version %2$s.', 'multi-step-server-form-for-contact-form-7' ), $check['version'], FCMS_VERSION ) ) . '</p></div>';
		}
		if ( 'ok' === $check['status'] ) {
			/* translators: 1: number of files, 2: plugin version. */
			echo '<div class="notice notice-success inline fcms-file-check"><p>' . esc_html( sprintf( _n( 'All %1$d plugin file matches version %2$s.', 'All %1$d plugin files match version %2$s.', $check['count'], 'multi-step-server-form-for-contact-form-7' ), $check['count'], $check['version'] ) ) . '</p></div>';
			return;
		}
		echo '<div class="notice notice-error inline fcms-file-check">';
		$groups = array(
			'changed' => __( 'Changed files (the content differs from the release):', 'multi-step-server-form-for-contact-form-7' ),
			'missing' => __( 'Missing files:', 'multi-step-server-form-for-contact-form-7' ),
			'extra'   => __( 'Extra PHP, JS or CSS files that are not part of this version (often left over from an older version; delete them):', 'multi-step-server-form-for-contact-form-7' ),
		);
		foreach ( $groups as $key => $label ) {
			if ( ! $check[ $key ] ) {
				continue;
			}
			echo '<p><strong>' . esc_html( $label ) . '</strong></p><ul class="fcms-file-list">';
			foreach ( $check[ $key ] as $rel ) {
				echo '<li><code dir="ltr">' . esc_html( $rel ) . '</code></li>';
			}
			echo '</ul>';
		}
		/* translators: Text in double quotes is a label of WordPress; use the same translation as that label. */
		echo '<p>' . esc_html__( 'To repair the plugin, upload the release zip of this version again in Plugins > Add New Plugin > Upload Plugin, and choose "Replace current with uploaded".', 'multi-step-server-form-for-contact-form-7' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Handles the "Create chain" form.
	 *
	 * @return void
	 */
	public static function handle_create(): void {
		self::require_cap();
		check_admin_referer( 'fcms_create_chain' );
		$title   = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$count   = isset( $_POST['count'] ) ? absint( wp_unslash( $_POST['count'] ) ) : 3;
		$page_id = isset( $_POST['page_id'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['page_id'] ) ) : 0;
		$result  = Chains::create_chain( $title, $count, $page_id );
		if ( is_wp_error( $result ) ) {
			self::notice( 'error', $result->get_error_message() );
			self::go( array( 'page' => 'fcms-chains' ) );
		}
		/* translators: %d: number of forms. */
		self::notice( 'success', sprintf( __( 'Chain created with %d forms. Next: add the fields of each form, and write the email in the last form.', 'multi-step-server-form-for-contact-form-7' ), count( $result['steps'] ) ) );
		self::go(
			array(
				'page'   => 'fcms-chains',
				'action' => 'edit',
				'chain'  => $result['id'],
			)
		);
	}

	/**
	 * Handles the chain editor form (new chain from existing forms, or changes of an existing chain).
	 *
	 * @return void
	 */
	public static function handle_save(): void {
		self::require_cap();
		check_admin_referer( 'fcms_save_chain' );
		$chain_id = isset( $_POST['chain'] ) ? sanitize_key( wp_unslash( $_POST['chain'] ) ) : '';
		$title    = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$page_id  = isset( $_POST['page_id'] ) ? (int) sanitize_text_field( wp_unslash( $_POST['page_id'] ) ) : 0;
		$raw      = isset( $_POST['forms'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['forms'] ) ) : array();
		$back     = '' !== $chain_id ? array(
			'page'   => 'fcms-chains',
			'action' => 'edit',
			'chain'  => $chain_id,
		) : array(
			'page'   => 'fcms-chains',
			'action' => 'new',
		);
		if ( count( $raw ) < 2 ) {
			self::notice( 'error', __( 'A chain needs at least two forms.', 'multi-step-server-form-for-contact-form-7' ) );
			self::go( $back );
		}
		$name  = '' !== $title ? $title : __( 'Multi-step form', 'multi-step-server-form-for-contact-form-7' );
		$ids   = array();
		$total = count( $raw );
		foreach ( array_values( $raw ) as $n => $value ) {
			if ( 'new' === $value ) {
				// New forms are seen by visitors, so they are created in the language of the site.
				$form_id = Language::with_site_locale(
					static function () use ( $name, $n, $total ) {
						/* translators: 1: chain title, 2: step number. */
						return Chains::create_form( sprintf( __( '%1$s – Step %2$d', 'multi-step-server-form-for-contact-form-7' ), $name, $n + 1 ), $n + 1 < $total ? $n + 1 : 0 );
					}
				);
				if ( $form_id <= 0 ) {
					self::notice( 'error', __( 'A form could not be created.', 'multi-step-server-form-for-contact-form-7' ) );
					self::go( $back );
				}
				$ids[] = $form_id;
			} else {
				$ids[] = absint( $value );
			}
		}
		if ( '' === $chain_id ) {
			$result = Chains::connect_forms( $name, $ids, $page_id );
		} else {
			if ( 0 === $page_id ) {
				$page_id = Chains::create_page( $name, $chain_id );
			}
			$result = Chains::update_chain( $chain_id, $name, $ids, $page_id );
			if ( ! is_wp_error( $result ) && $page_id > 0 ) {
				Chains::add_shortcode_to_page( $page_id, $chain_id );
			}
		}
		if ( is_wp_error( $result ) ) {
			self::notice( 'error', $result->get_error_message() );
			self::go( $back );
		}
		self::notice( 'success', __( 'The chain was saved. The email is off on every step except the last one.', 'multi-step-server-form-for-contact-form-7' ) );
		self::go(
			array(
				'page'   => 'fcms-chains',
				'action' => 'edit',
				'chain'  => $result['id'],
			)
		);
	}

	/**
	 * Handles "Delete chain".
	 *
	 * @return void
	 */
	public static function handle_disconnect(): void {
		self::require_cap();
		check_admin_referer( 'fcms_disconnect_chain' );
		$chain_id = isset( $_POST['chain'] ) ? sanitize_key( wp_unslash( $_POST['chain'] ) ) : '';
		if ( Chains::disconnect( $chain_id ) ) {
			self::notice( 'success', __( 'The chain was deleted. The forms and the page are kept, and every form sends its own email again.', 'multi-step-server-form-for-contact-form-7' ) );
		} else {
			self::notice( 'error', __( 'This chain does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		self::go( array( 'page' => 'fcms-chains' ) );
	}

	/**
	 * Handles "Add the missing fields to the email".
	 *
	 * @return void
	 */
	public static function handle_add_mail_fields(): void {
		self::require_cap();
		check_admin_referer( 'fcms_add_mail_fields' );
		$chain_id = isset( $_POST['chain'] ) ? sanitize_key( wp_unslash( $_POST['chain'] ) ) : '';
		$added    = null !== Chains::get( $chain_id ) ? Chains::add_missing_to_mail( $chain_id ) : 0;
		if ( $added > 0 ) {
			/* translators: %d: number of lines. */
			self::notice( 'success', sprintf( _n( '%d line was added to the email of the last form.', '%d lines were added to the email of the last form.', $added, 'multi-step-server-form-for-contact-form-7' ), $added ) );
		} else {
			self::notice( 'error', __( 'The email of the last form could not be updated.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		self::go(
			array(
				'page'   => 'fcms-chains',
				'action' => 'edit',
				'chain'  => $chain_id,
			)
		);
	}

	/**
	 * Handles "Add the shortcode to the page".
	 *
	 * @return void
	 */
	public static function handle_add_shortcode(): void {
		self::require_cap();
		check_admin_referer( 'fcms_add_shortcode' );
		$chain_id = isset( $_POST['chain'] ) ? sanitize_key( wp_unslash( $_POST['chain'] ) ) : '';
		$def      = Chains::get( $chain_id );
		if ( $def && Chains::add_shortcode_to_page( (int) ( $def['page_id'] ?? 0 ), $chain_id ) ) {
			self::notice( 'success', __( 'The shortcode was added to the page.', 'multi-step-server-form-for-contact-form-7' ) );
		} else {
			self::notice( 'error', __( 'The page could not be updated.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		self::go(
			array(
				'page'   => 'fcms-chains',
				'action' => 'edit',
				'chain'  => $chain_id,
			)
		);
	}

	/**
	 * Reads the uploaded source file, when one was sent.
	 *
	 * @return string|null The text, '' when no file was sent, or null when the file is refused.
	 */
	private static function uploaded_source(): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The caller checked the nonce.
		if ( empty( $_FILES['source_file'] ) || ! is_array( $_FILES['source_file'] ) ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The caller checked the nonce; the file is validated below and only read.
		$file = $_FILES['source_file'];
		if ( (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) === UPLOAD_ERR_NO_FILE ) {
			return '';
		}
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		$name = sanitize_file_name( (string) ( $file['name'] ?? '' ) );
		$ext  = strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( (int) $file['error'] !== UPLOAD_ERR_OK || ! in_array( $ext, array( 'txt', 'html', 'htm' ), true )
			|| '' === $tmp || ! is_uploaded_file( $tmp ) || (int) filesize( $tmp ) > Chains::MAX_SOURCE_BYTES ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the local temporary upload; the file is not stored.
		$text = file_get_contents( $tmp );
		return false === $text ? null : (string) $text;
	}

	/**
	 * Handles the "Form content" actions: save and update, update from source, update all, restore.
	 *
	 * @return void
	 */
	public static function handle_sync(): void {
		self::require_cap();
		check_admin_referer( 'fcms_sync' );
		$chain_id = isset( $_POST['chain'] ) ? sanitize_key( wp_unslash( $_POST['chain'] ) ) : '';
		$op       = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		$form_id  = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;
		$back     = array(
			'page'   => 'fcms-chains',
			'action' => 'edit',
			'chain'  => $chain_id,
		);
		$def      = Chains::get( $chain_id );
		if ( null === $def ) {
			self::notice( 'error', __( 'This chain does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
			self::go( array( 'page' => 'fcms-chains' ) );
		}
		$ids = Chains::form_ids( $def );
		if ( 'update_all' === $op ) {
			$done = 0;
			foreach ( $ids as $id ) {
				$done += Chains::apply_source( $id ) ? 1 : 0;
			}
			/* translators: %d: number of forms. */
			self::notice( 'success', sprintf( __( '%d forms updated. The previous versions were backed up.', 'multi-step-server-form-for-contact-form-7' ), $done ) );
			self::go( $back );
		}
		if ( ! in_array( $form_id, $ids, true ) ) {
			self::notice( 'error', __( 'This form is not part of the chain.', 'multi-step-server-form-for-contact-form-7' ) );
			self::go( $back );
		}
		if ( 'restore' === $op ) {
			$ok = Chains::restore_backup( $form_id );
			self::notice( $ok ? 'success' : 'error', $ok ? __( 'The previous version was restored.', 'multi-step-server-form-for-contact-form-7' ) : __( 'There is no previous version.', 'multi-step-server-form-for-contact-form-7' ) );
			self::go( $back );
		}
		if ( 'apply' === $op ) {
			$text = self::uploaded_source();
			if ( null === $text ) {
				self::notice( 'error', __( 'The file was refused. Upload a .txt or .html file of up to 256 KB.', 'multi-step-server-form-for-contact-form-7' ) );
				self::go( $back );
			}
			if ( '' === $text ) {
				// The form field keeps the text as typed; Contact Form 7 sanitizes it when the form is saved.
				$text = isset( $_POST['source'] ) ? (string) wp_unslash( $_POST['source'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Form template markup; sanitized by wpcf7_sanitize_form() when it is written.
			}
			if ( '' === trim( $text ) ) {
				self::notice( 'error', __( 'Paste the text or choose a file first.', 'multi-step-server-form-for-contact-form-7' ) );
				self::go( $back );
			}
			if ( ! Chains::set_source( $form_id, $text ) ) {
				self::notice( 'error', __( 'The text is too large.', 'multi-step-server-form-for-contact-form-7' ) );
				self::go( $back );
			}
		}
		if ( 'same' === Chains::source_state( $form_id ) ) {
			self::notice( 'info', __( 'The form already has this content.', 'multi-step-server-form-for-contact-form-7' ) );
		} elseif ( Chains::apply_source( $form_id ) ) {
			self::notice( 'success', __( 'The form was updated. The previous version was backed up.', 'multi-step-server-form-for-contact-form-7' ) );
		} else {
			self::notice( 'error', __( 'The form could not be updated.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		self::go( $back );
	}
}
