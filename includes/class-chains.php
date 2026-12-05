<?php
/**
 * Chains: the service used by the admin screens and the WP-CLI command to create, connect, sync and disconnect
 * chains, forms and pages.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and updates chain definitions, Contact Form 7 forms and the chain page.
 *
 * Callers must check the capability and the nonce before calling a method that writes.
 */
class Chains {

	/**
	 * First line of the block that the plugin adds to the Additional Settings of an interim form. Contact Form 7
	 * ignores lines that start with "#", so the block can be found and removed exactly.
	 */
	const BLOCK_BEGIN = '# multi-step-server-form:begin';

	/**
	 * Last line of the block that the plugin adds to the Additional Settings of an interim form.
	 */
	const BLOCK_END = '# multi-step-server-form:end';

	/**
	 * First line of the block as written by older versions; still found and removed.
	 */
	const LEGACY_BEGIN = '# formchain:begin';

	/**
	 * Last line of the block as written by older versions.
	 */
	const LEGACY_END = '# formchain:end';

	/**
	 * Post meta: id of the chain that a form belongs to.
	 */
	const META_CHAIN = '_fcms_chain';

	/**
	 * Post meta: mail settings of a form before the plugin turned its mail off.
	 */
	const META_BACKUP_MAIL = '_fcms_backup_mail';

	/**
	 * Post meta: second mail settings of a form before the plugin turned its mail off.
	 */
	const META_BACKUP_MAIL_2 = '_fcms_backup_mail_2';

	/**
	 * Post meta: the source text of the Form tab, pasted or uploaded in the admin screen.
	 */
	const META_SOURCE = '_fcms_source';

	/**
	 * Post meta: earlier versions of the Form tab, newest last.
	 */
	const META_FORM_BACKUPS = '_fcms_form_backups';

	/**
	 * Number of Form tab versions kept per form.
	 */
	const MAX_FORM_BACKUPS = 5;

	/**
	 * Largest accepted source text, in bytes.
	 */
	const MAX_SOURCE_BYTES = 262144;

	/**
	 * Name of the mail-tag that prints every answer of every step with its label.
	 */
	const ALL_STEPS_TAG = 'fcms_all_steps';

	/**
	 * Field types that hold no answer of the visitor for the email: buttons, files (never saved between steps),
	 * consent boxes and anti-spam fields.
	 */
	const NOT_AN_ANSWER = array( 'submit', 'file', 'acceptance', 'quiz', 'captchac', 'captchar' );

	/**
	 * Tells whether Contact Form 7 is loaded.
	 *
	 * @return bool
	 */
	public static function cf7_ready(): bool {
		return class_exists( '\WPCF7_ContactForm' ) && function_exists( 'wpcf7_save_contact_form' );
	}

	/**
	 * Returns every chain definition.
	 *
	 * @return array List of definitions.
	 */
	public static function all(): array {
		return Registry::definitions();
	}

	/**
	 * Returns one chain definition.
	 *
	 * @param string $id Chain id.
	 * @return array|null
	 */
	public static function get( string $id ): ?array {
		foreach ( self::all() as $def ) {
			if ( is_array( $def ) && isset( $def['id'] ) && (string) $def['id'] === $id ) {
				return $def;
			}
		}
		return null;
	}

	/**
	 * Stores one chain definition (insert or replace by id) and refreshes the registry.
	 *
	 * @param array $def Definition with id, title, page_id and steps.
	 * @return void
	 */
	public static function put( array $def ): void {
		$defs  = self::all();
		$found = false;
		foreach ( $defs as $i => $old ) {
			if ( is_array( $old ) && isset( $old['id'] ) && (string) $old['id'] === (string) $def['id'] ) {
				$defs[ $i ] = $def;
				$found      = true;
			}
		}
		if ( ! $found ) {
			$defs[] = $def;
		}
		update_option( FCMS_OPTION_CHAINS, array_values( $defs ), true );
		Registry::flush();
	}

	/**
	 * Removes one chain definition and refreshes the registry. Forms and pages are not touched here.
	 *
	 * @param string $id Chain id.
	 * @return void
	 */
	public static function remove( string $id ): void {
		$defs = array();
		foreach ( self::all() as $def ) {
			if ( ! ( is_array( $def ) && isset( $def['id'] ) && (string) $def['id'] === $id ) ) {
				$defs[] = $def;
			}
		}
		update_option( FCMS_OPTION_CHAINS, $defs, true );
		Registry::flush();
	}

	/**
	 * Makes a new unique chain id from a title.
	 *
	 * @param string $title Title typed by the user.
	 * @return string Id that matches ^[a-z][a-z0-9_]{0,31}$.
	 */
	public static function make_id( string $title ): string {
		$base = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '_', remove_accents( $title ) ) );
		$base = trim( $base, '_' );
		if ( '' === $base || ! preg_match( '/^[a-z]/', $base ) ) {
			$base = 'chain' . ( '' !== $base ? '_' . $base : '' );
		}
		$base = substr( $base, 0, 28 );
		$id   = $base;
		$n    = 2;
		while ( null !== self::get( $id ) ) {
			$id = substr( $base, 0, 28 ) . '_' . $n;
			++$n;
		}
		return $id;
	}

	/**
	 * Builds the steps list of a definition from form ids, in order (keys S1, S2 ...).
	 *
	 * @param int[] $form_ids Form ids in chain order.
	 * @return array
	 */
	public static function steps_from_forms( array $form_ids ): array {
		$steps = array();
		$n     = 0;
		foreach ( $form_ids as $form_id ) {
			++$n;
			$steps[] = array(
				'form' => (int) $form_id,
				'key'  => 'S' . $n,
			);
		}
		return $steps;
	}

	/**
	 * Returns the form ids of a definition, in order.
	 *
	 * @param array $def Definition.
	 * @return int[]
	 */
	public static function form_ids( array $def ): array {
		$ids = array();
		foreach ( (array) ( $def['steps'] ?? array() ) as $step ) {
			$ids[] = (int) ( ( (array) $step )['form'] ?? 0 );
		}
		return $ids;
	}

	/**
	 * Returns every Contact Form 7 form as id => title, sorted by title.
	 *
	 * @return array<int,string>
	 */
	public static function forms_list(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $post ) {
			$out[ (int) $post->ID ] = '' !== $post->post_title ? $post->post_title : '#' . $post->ID;
		}
		return $out;
	}

	/**
	 * Returns the id of the chain that already uses a form, other than the given chain, or ''.
	 *
	 * @param int    $form_id Form id.
	 * @param string $except  Chain id to ignore.
	 * @return string
	 */
	public static function chain_using_form( int $form_id, string $except = '' ): string {
		foreach ( self::all() as $def ) {
			if ( ! is_array( $def ) || ! isset( $def['id'] ) || (string) $def['id'] === $except ) {
				continue;
			}
			if ( in_array( $form_id, self::form_ids( $def ), true ) ) {
				return (string) $def['id'];
			}
		}
		return '';
	}

	/**
	 * Creates a new Contact Form 7 form.
	 *
	 * The final step keeps the default template of Contact Form 7, whose Mail tab already uses its fields. An interim
	 * step gets a one-field starter form with a field name of its own, so that two steps never share a field name.
	 *
	 * @param string $title Form title.
	 * @param int    $step  Step number of an interim step, or 0 for the default template.
	 * @return int New form id, or 0 on failure.
	 */
	public static function create_form( string $title, int $step = 0 ): int {
		if ( ! self::cf7_ready() ) {
			return 0;
		}
		$args = array(
			'id'     => -1,
			'title'  => $title,
			// Visitors see the form, so its texts follow the language in effect (the site language when created
			// through Language::with_site_locale()), not the plugin interface language of the administrator.
			'locale' => get_locale(),
		);
		if ( $step > 0 ) {
			$args['form'] = sprintf(
				"<label> %1\$s\n    [text* step-%2\$d-answer] </label>\n\n[submit \"%3\$s\"]",
				/* translators: %d: step number. */
				sprintf( __( 'Step %d answer', 'multi-step-server-form-for-contact-form-7' ), $step ),
				$step,
				__( 'Next', 'multi-step-server-form-for-contact-form-7' )
			);
		}
		$form = wpcf7_save_contact_form( $args );
		return $form ? (int) $form->id() : 0;
	}

	/**
	 * Returns the shortcode of a chain.
	 *
	 * @param string $chain_id Chain id.
	 * @return string
	 */
	public static function shortcode( string $chain_id ): string {
		return '[' . FCMS_SHORTCODE . ' id="' . $chain_id . '"]';
	}

	/**
	 * Creates a published page that holds only the chain shortcode.
	 *
	 * @param string $title    Page title.
	 * @param string $chain_id Chain id.
	 * @return int New page id, or 0 on failure.
	 */
	public static function create_page( string $title, string $chain_id ): int {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_content' => '<!-- wp:shortcode -->' . self::shortcode( $chain_id ) . '<!-- /wp:shortcode -->',
			),
			true
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Tells whether a page holds the shortcode of a chain.
	 *
	 * @param int    $page_id  Page id.
	 * @param string $chain_id Chain id.
	 * @return bool
	 */
	public static function page_has_shortcode( int $page_id, string $chain_id ): bool {
		$post = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! $post ) {
			return false;
		}
		$pattern = '/' . get_shortcode_regex( array( FCMS_SHORTCODE, FCMS_SHORTCODE_LEGACY ) ) . '/';
		if ( ! preg_match_all( $pattern, (string) $post->post_content, $found, PREG_SET_ORDER ) ) {
			return false;
		}
		foreach ( $found as $m ) {
			$atts = shortcode_parse_atts( $m[3] );
			if ( is_array( $atts ) && isset( $atts['id'] ) && (string) $atts['id'] === $chain_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds the chain shortcode at the end of a page.
	 *
	 * @param int    $page_id  Page id.
	 * @param string $chain_id Chain id.
	 * @return bool True when the page was updated.
	 */
	public static function add_shortcode_to_page( int $page_id, string $chain_id ): bool {
		$post = $page_id > 0 ? get_post( $page_id ) : null;
		if ( ! $post || self::page_has_shortcode( $page_id, $chain_id ) ) {
			return false;
		}
		$content = rtrim( (string) $post->post_content ) . "\n\n<!-- wp:shortcode -->" . self::shortcode( $chain_id ) . '<!-- /wp:shortcode -->';
		$result  = wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => $content,
			),
			true
		);
		return ! is_wp_error( $result ) && $result;
	}

	/**
	 * Returns a Contact Form 7 form object without changing the "current form" of Contact Form 7.
	 *
	 * @param int $form_id Form id.
	 * @return \WPCF7_ContactForm|null
	 */
	public static function load_form( int $form_id ) {
		if ( ! self::cf7_ready() || 'wpcf7_contact_form' !== get_post_type( $form_id ) ) {
			return null;
		}
		$saved = \WPCF7_ContactForm::get_current();
		$form  = \WPCF7_ContactForm::get_instance( $form_id );
		\WPCF7_ContactForm::get_instance( $saved );
		return $form;
	}

	/**
	 * Returns the Additional Settings text without the block of this plugin.
	 *
	 * @param string $text Additional Settings text.
	 * @return string
	 */
	public static function strip_block( string $text ): string {
		$text  = str_replace( "\r\n", "\n", $text );
		foreach ( array( array( self::BLOCK_BEGIN, self::BLOCK_END ), array( self::LEGACY_BEGIN, self::LEGACY_END ) ) as $pair ) {
			$regex = '/\n?' . preg_quote( $pair[0], '/' ) . '.*?' . preg_quote( $pair[1], '/' ) . '\n?/s';
			$text  = (string) preg_replace( $regex, "\n", $text );
		}
		return trim( $text );
	}

	/**
	 * Returns the Additional Settings text with the block of this plugin at the end.
	 *
	 * @param string $text Additional Settings text.
	 * @return string
	 */
	public static function add_block( string $text ): string {
		$base  = self::strip_block( $text );
		$block = self::BLOCK_BEGIN . "\nskip_mail: on\n" . self::BLOCK_END;
		return '' === $base ? $block : $base . "\n" . $block;
	}

	/**
	 * Tells whether a form has the mail-off block of this plugin.
	 *
	 * @param int $form_id Form id.
	 * @return bool
	 */
	public static function mail_is_off( int $form_id ): bool {
		$text = (string) get_post_meta( $form_id, '_additional_settings', true );
		return false !== strpos( $text, self::BLOCK_BEGIN ) || false !== strpos( $text, self::LEGACY_BEGIN );
	}

	/**
	 * Turns the mail of an interim form off by adding "skip_mail: on" inside the block of this plugin in Additional
	 * Settings. The Mail and Mail (2) tabs are left as they are, so edits made in Contact Form 7 are never lost.
	 * Does nothing when the block is already there.
	 *
	 * @param int    $form_id  Form id.
	 * @param string $chain_id Chain id (kept for the callers; the chain itself is stored in the chain definition).
	 * @return bool True when the form was changed.
	 */
	public static function make_interim( int $form_id, string $chain_id ): bool {
		unset( $chain_id );
		$form = self::load_form( $form_id );
		if ( ! $form ) {
			return false;
		}
		$addl     = (string) $form->prop( 'additional_settings' );
		$new_addl = self::add_block( $addl );
		if ( $new_addl === self::normalize( $addl ) ) {
			return false;
		}
		wpcf7_save_contact_form(
			array(
				'id'                  => $form_id,
				'additional_settings' => $new_addl,
			)
		);
		return true;
	}

	/**
	 * Gives the final form (or a form that leaves a chain) its mail back: removes the block of this plugin, and puts
	 * back the mail settings that versions before 1.0.0 backed up, if any. Does nothing when there is nothing to do.
	 *
	 * @param int    $form_id  Form id.
	 * @param string $chain_id Chain id, or '' when the form leaves every chain.
	 * @return bool True when the form was changed.
	 */
	public static function make_final( int $form_id, string $chain_id ): bool {
		$form = self::load_form( $form_id );
		if ( ! $form ) {
			return false;
		}
		unset( $chain_id );
		delete_post_meta( $form_id, self::META_CHAIN );
		$addl     = (string) $form->prop( 'additional_settings' );
		$new_addl = self::strip_block( $addl );
		$mail     = json_decode( (string) get_post_meta( $form_id, self::META_BACKUP_MAIL, true ), true );
		$mail_2   = json_decode( (string) get_post_meta( $form_id, self::META_BACKUP_MAIL_2, true ), true );
		$data     = array( 'id' => $form_id );
		$changed  = false;
		if ( is_array( $mail ) ) {
			$data['mail'] = $mail;
			$changed      = true;
		}
		if ( is_array( $mail_2 ) ) {
			$data['mail_2'] = $mail_2;
			$changed        = true;
		}
		if ( $new_addl !== self::normalize( $addl ) ) {
			$data['additional_settings'] = $new_addl;
			$changed                     = true;
		}
		if ( ! $changed ) {
			return false;
		}
		wpcf7_save_contact_form( $data );
		delete_post_meta( $form_id, self::META_BACKUP_MAIL );
		delete_post_meta( $form_id, self::META_BACKUP_MAIL_2 );
		return true;
	}

	/**
	 * Applies a chain to its forms: interim forms get their mail turned off, the final form keeps (or gets back) its
	 * mail, and forms that left the chain get their mail back. Running it again changes nothing.
	 *
	 * @param string $chain_id    Chain id.
	 * @param int[]  $old_form_ids Form ids of the chain before this change.
	 * @return int Number of forms changed.
	 */
	public static function apply( string $chain_id, array $old_form_ids = array() ): int {
		$def = self::get( $chain_id );
		if ( null === $def || ! self::cf7_ready() ) {
			return 0;
		}
		$ids     = self::form_ids( $def );
		$last    = count( $ids ) - 1;
		$changed = 0;
		foreach ( $ids as $i => $form_id ) {
			$did      = ( $i === $last ) ? self::make_final( $form_id, $chain_id ) : self::make_interim( $form_id, $chain_id );
			$changed += $did ? 1 : 0;
		}
		foreach ( array_diff( $old_form_ids, $ids ) as $form_id ) {
			$changed += self::make_final( (int) $form_id, '' ) ? 1 : 0;
		}
		return $changed;
	}

	/**
	 * Disconnects a chain: every form gets its mail back, and the chain definition is removed. Forms and the page
	 * are kept.
	 *
	 * @param string $chain_id Chain id.
	 * @return bool True when the chain existed.
	 */
	public static function disconnect( string $chain_id ): bool {
		$def = self::get( $chain_id );
		if ( null === $def ) {
			return false;
		}
		foreach ( self::form_ids( $def ) as $form_id ) {
			self::make_final( $form_id, '' );
		}
		self::remove( $chain_id );
		return true;
	}

	/**
	 * Creates a whole chain: one new form per step, the definition, the mail settings, and optionally a new page.
	 *
	 * @param string $title   Chain title.
	 * @param int    $count   Number of steps (2 to 20).
	 * @param int    $page_id Existing page id, 0 to create a new page, or -1 for no page.
	 * @return array|\WP_Error The new definition, or an error.
	 */
	public static function create_chain( string $title, int $count, int $page_id = 0 ) {
		if ( ! self::cf7_ready() ) {
			return new \WP_Error( 'fcms_no_cf7', __( 'Contact Form 7 is not active.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		$count = max( 2, min( 20, $count ) );
		$ids   = Language::with_site_locale(
			static function () use ( &$title, $count ) {
				$title = '' !== trim( $title ) ? trim( $title ) : __( 'Multi-step form', 'multi-step-server-form-for-contact-form-7' );
				$ids   = array();
				for ( $n = 1; $n <= $count; $n++ ) {
					/* translators: 1: chain title, 2: step number. */
					$form_id = self::create_form( sprintf( __( '%1$s – Step %2$d', 'multi-step-server-form-for-contact-form-7' ), $title, $n ), $n < $count ? $n : 0 );
					if ( $form_id <= 0 ) {
						foreach ( $ids as $done ) {
							wp_delete_post( $done, true );
						}
						return null;
					}
					$ids[] = $form_id;
				}
				self::add_step_tags_to_mail( $ids[ $count - 1 ], $count - 1 );
				return $ids;
			}
		);
		if ( null === $ids ) {
			return new \WP_Error( 'fcms_form_failed', __( 'A form could not be created. Nothing was changed.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		return self::connect_forms( $title, $ids, $page_id );
	}

	/**
	 * Adds one line per earlier step to the Mail body of a final form that the plugin has just created, so that the
	 * email shows the answers of the blank interim forms ([step-1-answer], [step-2-answer], ...) out of the box.
	 *
	 * @param int $form_id Final form id.
	 * @param int $interim Number of interim steps before it.
	 * @return void
	 */
	private static function add_step_tags_to_mail( int $form_id, int $interim ): void {
		$form = self::load_form( $form_id );
		if ( ! $form || $interim < 1 ) {
			return;
		}
		$mail = (array) $form->prop( 'mail' );
		$body = (string) ( $mail['body'] ?? '' );
		$add  = '';
		for ( $n = 1; $n <= $interim; $n++ ) {
			/* translators: %d: step number. */
			$add .= sprintf( __( 'Step %d answer', 'multi-step-server-form-for-contact-form-7' ), $n ) . ': [step-' . $n . '-answer]' . "\n";
		}
		// The lines go above the signature line ("-- ") of the default template, or at the end.
		$cut          = strpos( $body, "\n-- \n" );
		$mail['body'] = false === $cut ? rtrim( $body ) . "\n\n" . $add : substr( $body, 0, $cut ) . "\n" . $add . substr( $body, $cut );
		wpcf7_save_contact_form(
			array(
				'id'   => $form_id,
				'mail' => $mail,
			)
		);
	}

	/**
	 * Builds a chain from existing forms, applies the mail settings, and optionally creates or links the page.
	 *
	 * @param string $title   Chain title.
	 * @param int[]  $ids     Form ids in chain order.
	 * @param int    $page_id Existing page id, 0 to create a new page, or -1 for no page.
	 * @return array|\WP_Error The new definition, or an error.
	 */
	public static function connect_forms( string $title, array $ids, int $page_id = 0 ) {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( count( $ids ) < 2 ) {
			return new \WP_Error( 'fcms_few_steps', __( 'A chain needs at least two forms.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		if ( $page_id > 0 && 'page' !== get_post_type( $page_id ) ) {
			return new \WP_Error( 'fcms_no_page', __( 'The chosen page does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		foreach ( $ids as $form_id ) {
			// A form in the trash, a draft or a private form counts as missing, as in the health check.
			if ( 'wpcf7_contact_form' !== get_post_type( $form_id ) || 'publish' !== get_post_status( $form_id ) ) {
				/* translators: %d: form id. */
				return new \WP_Error( 'fcms_no_form', sprintf( __( 'Form %d does not exist.', 'multi-step-server-form-for-contact-form-7' ), $form_id ) );
			}
			$other = self::chain_using_form( $form_id );
			if ( '' !== $other ) {
				/* translators: 1: form id, 2: chain id. */
				return new \WP_Error( 'fcms_form_used', sprintf( __( 'Form %1$d is already used in the chain "%2$s".', 'multi-step-server-form-for-contact-form-7' ), $form_id, $other ) );
			}
		}
		$id = self::make_id( $title );
		if ( 0 === $page_id ) {
			$page_id = self::create_page( $title, $id );
		} elseif ( $page_id > 0 ) {
			self::add_shortcode_to_page( $page_id, $id );
		}
		$def = array(
			'id'      => $id,
			'title'   => $title,
			'page_id' => max( 0, $page_id ),
			'steps'   => self::steps_from_forms( $ids ),
		);
		self::put( $def );
		self::apply( $id );
		return $def;
	}

	/**
	 * Updates a chain: title, forms and their order, and page; then applies the mail settings.
	 *
	 * @param string $chain_id Chain id.
	 * @param string $title    New title.
	 * @param int[]  $ids      Form ids in chain order.
	 * @param int    $page_id  Page id (0 for none).
	 * @return array|\WP_Error The updated definition, or an error.
	 */
	public static function update_chain( string $chain_id, string $title, array $ids, int $page_id ) {
		$def = self::get( $chain_id );
		if ( null === $def ) {
			return new \WP_Error( 'fcms_no_chain', __( 'This chain does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( count( $ids ) < 2 ) {
			return new \WP_Error( 'fcms_few_steps', __( 'A chain needs at least two forms.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		if ( $page_id > 0 && 'page' !== get_post_type( $page_id ) ) {
			return new \WP_Error( 'fcms_no_page', __( 'The chosen page does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
		}
		foreach ( $ids as $form_id ) {
			// A form in the trash, a draft or a private form counts as missing, as in the health check.
			if ( 'wpcf7_contact_form' !== get_post_type( $form_id ) || 'publish' !== get_post_status( $form_id ) ) {
				/* translators: %d: form id. */
				return new \WP_Error( 'fcms_no_form', sprintf( __( 'Form %d does not exist.', 'multi-step-server-form-for-contact-form-7' ), $form_id ) );
			}
			$other = self::chain_using_form( $form_id, $chain_id );
			if ( '' !== $other ) {
				/* translators: 1: form id, 2: chain id. */
				return new \WP_Error( 'fcms_form_used', sprintf( __( 'Form %1$d is already used in the chain "%2$s".', 'multi-step-server-form-for-contact-form-7' ), $form_id, $other ) );
			}
		}
		$old              = self::form_ids( $def );
		$def['title']     = '' !== trim( $title ) ? trim( $title ) : (string) ( $def['title'] ?? $chain_id );
		$def['page_id']   = max( 0, $page_id );
		$def['steps']     = self::steps_from_forms( $ids );
		self::put( $def );
		self::apply( $chain_id, $old );
		return $def;
	}

	/**
	 * Returns the field names of a form (tags with a name, without submit), without changing the current form of
	 * Contact Form 7.
	 *
	 * @param int $form_id Form id.
	 * @return string[]
	 */
	public static function field_names( int $form_id ): array {
		if ( ! class_exists( '\WPCF7_FormTagsManager' ) ) {
			return array();
		}
		$text  = (string) get_post_meta( $form_id, '_form', true );
		$names = array();
		foreach ( \WPCF7_FormTagsManager::get_instance()->scan( $text ) as $tag ) {
			if ( '' !== (string) $tag->name && 'submit' !== (string) $tag->basetype ) {
				$names[] = (string) $tag->name;
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Returns the answer fields of a form with their labels, in form order, without changing the current form of
	 * Contact Form 7. The label is the text of the <label> element around the field, or the field name.
	 *
	 * @param int $form_id Form id.
	 * @return array<string, string> Label by field name.
	 */
	public static function answer_fields( int $form_id ): array {
		if ( ! class_exists( '\WPCF7_FormTagsManager' ) ) {
			return array();
		}
		$text   = str_replace( "\r\n", "\n", (string) get_post_meta( $form_id, '_form', true ) );
		$labels = array();
		if ( preg_match_all( '/<label\b[^>]*>(.*?)<\/label>/is', $text, $found ) ) {
			foreach ( $found[1] as $inner ) {
				if ( ! preg_match( '/\[[a-z_]+\*?\s+([A-Za-z][-A-Za-z0-9_:.]*)/', $inner, $tag ) ) {
					continue;
				}
				$label = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) preg_replace( '/\[[^\]]*\]/', ' ', $inner ) ) ) );
				if ( '' !== $label && ! isset( $labels[ $tag[1] ] ) ) {
					$labels[ $tag[1] ] = rtrim( $label, ': ' );
				}
			}
		}
		$fields = array();
		foreach ( \WPCF7_FormTagsManager::get_instance()->scan( $text ) as $tag ) {
			$name = (string) $tag->name;
			if ( '' === $name || in_array( (string) $tag->basetype, self::NOT_AN_ANSWER, true ) || isset( $fields[ $name ] ) ) {
				continue;
			}
			$fields[ $name ] = $labels[ $name ] ?? $name;
		}
		return $fields;
	}

	/**
	 * Returns the answer fields of the earlier steps that the email of the final form does not show, by mail
	 * component ("mail", and "mail_2" when Mail (2) is active). A component that holds [fcms_all_steps] shows them all.
	 *
	 * @param string $chain_id Chain id.
	 * @return array<string, array<string, string>> Label by field name, by component; empty when nothing is missing.
	 */
	public static function missing_mail_fields( string $chain_id ): array {
		$def = self::get( $chain_id );
		if ( null === $def ) {
			return array();
		}
		$form_ids = self::form_ids( $def );
		$final    = (int) end( $form_ids );
		if ( count( $form_ids ) < 2 || 'wpcf7_contact_form' !== get_post_type( $final ) ) {
			return array();
		}
		$own     = self::answer_fields( $final );
		$earlier = array();
		foreach ( array_slice( $form_ids, 0, -1 ) as $form_id ) {
			$earlier += self::answer_fields( (int) $form_id );
		}
		$earlier = array_diff_key( $earlier, $own );
		$missing = array();
		foreach ( array( 'mail', 'mail_2' ) as $component ) {
			$mail = (array) get_post_meta( $final, '_' . $component, true );
			if ( 'mail_2' === $component && empty( $mail['active'] ) ) {
				continue;
			}
			$body = (string) ( $mail['body'] ?? '' );
			if ( preg_match( '/\[\s*' . self::ALL_STEPS_TAG . '\s*\]/', $body ) ) {
				continue;
			}
			foreach ( $earlier as $name => $label ) {
				if ( ! preg_match( '/\[\s*(?:_raw_)?' . preg_quote( $name, '/' ) . '\s*\]/', $body ) ) {
					$missing[ $component ][ $name ] = $label;
				}
			}
		}
		return $missing;
	}

	/**
	 * Adds one line "Label: [field]" for each missing field of an earlier step to the email of the final form
	 * (Mail, and Mail (2) when it is active), above the signature line ("-- ") of the default template or at the end.
	 *
	 * @param string $chain_id Chain id.
	 * @return int Number of lines added.
	 */
	public static function add_missing_to_mail( string $chain_id ): int {
		$missing = self::missing_mail_fields( $chain_id );
		if ( ! $missing ) {
			return 0;
		}
		$form_ids = self::form_ids( (array) self::get( $chain_id ) );
		$final    = (int) end( $form_ids );
		$save     = array( 'id' => $final );
		$added    = 0;
		foreach ( $missing as $component => $fields ) {
			$mail = (array) get_post_meta( $final, '_' . $component, true );
			$body = str_replace( "\r\n", "\n", (string) ( $mail['body'] ?? '' ) );
			$add  = '';
			foreach ( $fields as $name => $label ) {
				$add .= $label . ': [' . $name . ']' . "\n";
				++$added;
			}
			$cut                = strpos( $body, "\n-- \n" );
			$mail['body']       = false === $cut ? ( '' === trim( $body ) ? $add : rtrim( $body ) . "\n\n" . $add ) : substr( $body, 0, $cut ) . "\n" . $add . substr( $body, $cut );
			$save[ $component ] = $mail;
		}
		if ( ! self::cf7_ready() || ! function_exists( 'wpcf7_save_contact_form' ) ) {
			return 0;
		}
		wpcf7_save_contact_form( $save );
		return $added;
	}

	/**
	 * Tells whether a form has a file field.
	 *
	 * @param int $form_id Form id.
	 * @return bool
	 */
	public static function has_file_field( int $form_id ): bool {
		if ( ! class_exists( '\WPCF7_FormTagsManager' ) ) {
			return false;
		}
		$text = (string) get_post_meta( $form_id, '_form', true );
		foreach ( \WPCF7_FormTagsManager::get_instance()->scan( $text ) as $tag ) {
			if ( 'file' === (string) $tag->basetype ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the field signature of a form: the first 16 hex characters of a sha256 over the form id and the sorted
	 * "basetype:name" lines of its required fields (tags with "*"; file fields excluded, as their files are never
	 * saved). Optional fields and choice values do not count, so adding or editing an optional field, or the labels
	 * or options of a field, keeps the steps already saved; adding, renaming or removing a required field does not.
	 *
	 * @param int $form_id Form id.
	 * @return string 16 hex characters.
	 */
	public static function fingerprint( int $form_id ): string {
		return self::scan_fields( $form_id )['h'];
	}

	/**
	 * Returns the names of the required fields of a form (tags with "*" and consent boxes that are not optional),
	 * without file fields, whose files are never part of a saved step.
	 *
	 * @param int $form_id Form id.
	 * @return string[]
	 */
	public static function required_names( int $form_id ): array {
		return self::scan_fields( $form_id )['required'];
	}

	/**
	 * Scans the fields of a form once per request for fingerprint() and required_names().
	 *
	 * @param int $form_id Form id.
	 * @return array array( 'h' => string, 'required' => string[] ).
	 */
	private static function scan_fields( int $form_id ): array {
		static $cache = array();
		if ( isset( $cache[ $form_id ] ) ) {
			return $cache[ $form_id ];
		}
		$lines    = array();
		$required = array();
		if ( class_exists( '\WPCF7_FormTagsManager' ) ) {
			$text = (string) get_post_meta( $form_id, '_form', true );
			foreach ( \WPCF7_FormTagsManager::get_instance()->scan( $text ) as $tag ) {
				$name = (string) $tag->name;
				$base = (string) $tag->basetype;
				if ( '' === $name || 'submit' === $base ) {
					continue;
				}
				// A consent box (acceptance) has no "*" but must be ticked unless it is marked optional, so it counts as
				// required: adding one to a saved step asks the visitor for that step again.
				$consent = 'acceptance' === $base && ! $tag->has_option( 'optional' );
				if ( ( $tag->is_required() || $consent ) && 'file' !== $base ) {
					$lines[]    = $base . ':' . $name;
					$required[] = $name;
				}
			}
		}
		$lines = array_values( array_unique( $lines ) );
		sort( $lines, SORT_STRING );
		$cache[ $form_id ] = array(
			'h'        => substr( hash( 'sha256', $form_id . "\n" . implode( "\n", $lines ) ), 0, 16 ),
			'required' => array_values( array_unique( $required ) ),
		);
		return $cache[ $form_id ];
	}

	/**
	 * Normalizes a text for comparison: line endings and surrounding white space do not count.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( string $text ): string {
		return trim( str_replace( "\r\n", "\n", $text ) );
	}

	/**
	 * Stores the source text of the Form tab of a form.
	 *
	 * @param int    $form_id Form id.
	 * @param string $text    Source text.
	 * @return bool False when the text is too large or the form does not exist.
	 */
	public static function set_source( int $form_id, string $text ): bool {
		if ( 'wpcf7_contact_form' !== get_post_type( $form_id ) || strlen( $text ) > self::MAX_SOURCE_BYTES ) {
			return false;
		}
		// A user who may not publish unfiltered HTML stores the text already filtered, the way Contact Form 7 would
		// save it for them. Otherwise a user with more rights could later apply it unfiltered.
		if ( ! current_user_can( 'unfiltered_html' ) && function_exists( 'wpcf7_kses' ) ) {
			$text = wpcf7_kses( $text, 'form' );
		}
		update_post_meta( $form_id, self::META_SOURCE, wp_slash( self::normalize( $text ) ) );
		return true;
	}

	/**
	 * Returns the sync state of a form: same, differs, no_source or no_form.
	 *
	 * @param int $form_id Form id.
	 * @return string
	 */
	public static function source_state( int $form_id ): string {
		if ( 'wpcf7_contact_form' !== get_post_type( $form_id ) ) {
			return 'no_form';
		}
		$source = (string) get_post_meta( $form_id, self::META_SOURCE, true );
		if ( '' === $source ) {
			return 'no_source';
		}
		$current = (string) get_post_meta( $form_id, '_form', true );
		return self::normalize( $source ) === self::normalize( $current ) ? 'same' : 'differs';
	}

	/**
	 * Writes the source text into the Form tab of a form, keeping the previous text as a backup. Only the Form tab
	 * is written; Mail, Mail (2), Messages and Additional Settings are not touched.
	 *
	 * @param int $form_id Form id.
	 * @return bool True when the form was updated.
	 */
	public static function apply_source( int $form_id ): bool {
		if ( 'differs' !== self::source_state( $form_id ) || ! self::cf7_ready() ) {
			return false;
		}
		self::push_backup( $form_id, (string) get_post_meta( $form_id, '_form', true ) );
		$form = wpcf7_save_contact_form(
			array(
				'id'   => $form_id,
				'form' => (string) get_post_meta( $form_id, self::META_SOURCE, true ),
			)
		);
		return (bool) $form;
	}

	/**
	 * Adds one version to the backups of the Form tab of a form.
	 *
	 * @param int    $form_id Form id.
	 * @param string $text    Form text.
	 * @return void
	 */
	private static function push_backup( int $form_id, string $text ): void {
		$list   = self::backups( $form_id );
		$list[] = array(
			'time' => time(),
			'form' => $text,
		);
		$list   = array_slice( $list, -1 * self::MAX_FORM_BACKUPS );
		update_post_meta( $form_id, self::META_FORM_BACKUPS, wp_slash( wp_json_encode( $list ) ) );
	}

	/**
	 * Returns the backups of the Form tab of a form, oldest first.
	 *
	 * @param int $form_id Form id.
	 * @return array List of array( 'time' => int, 'form' => string ).
	 */
	public static function backups( int $form_id ): array {
		$list = json_decode( (string) get_post_meta( $form_id, self::META_FORM_BACKUPS, true ), true );
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/**
	 * Puts the newest backup back into the Form tab of a form and removes it from the backups.
	 *
	 * @param int $form_id Form id.
	 * @return bool True when a backup was restored.
	 */
	public static function restore_backup( int $form_id ): bool {
		$list = self::backups( $form_id );
		if ( ! $list || ! self::cf7_ready() ) {
			return false;
		}
		$last = array_pop( $list );
		update_post_meta( $form_id, self::META_FORM_BACKUPS, wp_slash( wp_json_encode( $list ) ) );
		return (bool) wpcf7_save_contact_form(
			array(
				'id'   => $form_id,
				'form' => (string) ( $last['form'] ?? '' ),
			)
		);
	}

	/**
	 * Returns the problems of a chain, for the health check.
	 *
	 * @param string $chain_id Chain id.
	 * @return array List of array( 'level' => 'error'|'warning', 'code' => string, 'message' => string ).
	 */
	public static function health( string $chain_id ): array {
		$def    = self::get( $chain_id );
		$issues = array();
		if ( null === $def ) {
			return $issues;
		}
		$chain = Registry::get()->chain( $chain_id );
		if ( $chain ) {
			foreach ( $chain->errors() as $code ) {
				$issues[] = array(
					'level'   => 'error',
					'code'    => $code,
					'message' => self::error_text( $code ),
				);
			}
		}
		$page_id = (int) ( $def['page_id'] ?? 0 );
		if ( $page_id <= 0 || ! get_post( $page_id ) ) {
			$issues[] = array(
				'level'   => 'warning',
				'code'    => 'no_page',
				'message' => __( 'No page is linked to this chain. Choose a page or create one.', 'multi-step-server-form-for-contact-form-7' ),
			);
		} else {
			if ( 'publish' !== get_post_status( $page_id ) ) {
				$issues[] = array(
					'level'   => 'warning',
					'code'    => 'page_not_published',
					'message' => __( 'The page of this chain is not published.', 'multi-step-server-form-for-contact-form-7' ),
				);
			}
			if ( ! self::page_has_shortcode( $page_id, $chain_id ) ) {
				$issues[] = array(
					'level'   => 'warning',
					'code'    => 'page_without_shortcode',
					'message' => __( 'The page does not contain the shortcode of this chain.', 'multi-step-server-form-for-contact-form-7' ),
				);
			}
		}
		$form_ids = self::form_ids( $def );
		$last     = count( $form_ids ) - 1;
		foreach ( $form_ids as $n => $form_id ) {
			if ( $n < $last && 'wpcf7_contact_form' === get_post_type( (int) $form_id ) && ! self::mail_is_off( (int) $form_id ) ) {
				$issues[] = array(
					'level'   => 'warning',
					'code'    => 'mail_on',
					/* translators: %d: step number. */
					'message' => sprintf( __( 'The email of step %d is not turned off in Contact Form 7. The plugin still stops it while it is active. Click "Save changes" to turn it off again.', 'multi-step-server-form-for-contact-form-7' ), $n + 1 ),
				);
			}
		}
		foreach ( $form_ids as $n => $form_id ) {
			if ( $n < $last && self::has_file_field( (int) $form_id ) ) {
				$issues[] = array(
					'level'   => 'warning',
					'code'    => 'file_interim',
					/* translators: %d: step number. */
					'message' => sprintf( __( 'Step %d has a file field. Files are not kept between steps, so the email would not include the file. Put file fields in the last step only.', 'multi-step-server-form-for-contact-form-7' ), $n + 1 ),
				);
			}
		}
		$missing = self::missing_mail_fields( $chain_id );
		foreach ( $missing as $component => $fields ) {
			$tags = array();
			foreach ( array_keys( $fields ) as $name ) {
				$tags[] = '[' . $name . ']';
			}
			$issues[] = array(
				'level'   => 'warning',
				'code'    => 'mail_missing_fields',
				'message' => sprintf(
					/* translators: 1: "Mail" or "Mail (2)", 2: list of mail-tags. */
					__( 'The %1$s tab of the last form does not show these answers of earlier steps: %2$s. Click "Add the missing fields to the email", or put [fcms_all_steps] in the message body.', 'multi-step-server-form-for-contact-form-7' ),
					'mail_2' === $component ? __( 'Mail (2)', 'multi-step-server-form-for-contact-form-7' ) : __( 'Mail', 'multi-step-server-form-for-contact-form-7' ),
					implode( ' ', $tags )
				),
				'fields'  => array_keys( $fields ),
			);
		}
		$seen = array();
		foreach ( $form_ids as $n => $form_id ) {
			foreach ( self::field_names( $form_id ) as $name ) {
				$seen[ $name ][] = $n + 1;
			}
		}
		foreach ( $seen as $name => $steps ) {
			$steps = array_values( array_unique( $steps ) );
			if ( count( $steps ) > 1 ) {
				$issues[] = array(
					'level'   => 'warning',
					'code'    => 'duplicate_field',
					/* translators: 1: field name, 2: list of step numbers. */
					'message' => sprintf( __( 'The field "%1$s" appears in steps %2$s. The final email can keep only one value for this field. Use a different name in each step.', 'multi-step-server-form-for-contact-form-7' ), $name, implode( ', ', $steps ) ),
				);
			}
		}
		return $issues;
	}

	/**
	 * Returns the administrator text of a chain validity error code.
	 *
	 * @param string $code Error code, optionally with ":detail".
	 * @return string
	 */
	public static function error_text( string $code ): string {
		$parts  = explode( ':', $code, 2 );
		$detail = $parts[1] ?? '';
		switch ( $parts[0] ) {
			case 'bad_chain_id':
				return __( 'The chain id is not valid.', 'multi-step-server-form-for-contact-form-7' );
			case 'bad_cookie':
				return __( 'The cookie name of the chain is not valid. Use only letters, digits and underscores, up to 64 characters.', 'multi-step-server-form-for-contact-form-7' );
			case 'bad_step_key':
				/* translators: %s: step key. */
				return sprintf( __( 'The step key "%s" is not valid.', 'multi-step-server-form-for-contact-form-7' ), $detail );
			case 'duplicate_step_key':
				/* translators: %s: step key. */
				return sprintf( __( 'The step key "%s" is used twice.', 'multi-step-server-form-for-contact-form-7' ), $detail );
			case 'duplicate_step_number':
				/* translators: %s: step number. */
				return sprintf( __( 'The step number %s is used twice.', 'multi-step-server-form-for-contact-form-7' ), $detail );
			case 'missing_form':
				/* translators: %s: form id. */
				return sprintf( __( 'Form %s does not exist or is in the trash. Restore the form, or choose another form for this step.', 'multi-step-server-form-for-contact-form-7' ), $detail );
			case 'fewer_than_two_steps':
				return __( 'A chain needs at least two forms.', 'multi-step-server-form-for-contact-form-7' );
			case 'more_than_one_final':
			case 'final_not_last':
				return __( 'Only the last step can be the final step.', 'multi-step-server-form-for-contact-form-7' );
			case 'form_in_two_chains':
				/* translators: %s: form id. */
				return sprintf( __( 'Form %s is used in more than one chain.', 'multi-step-server-form-for-contact-form-7' ), $detail );
			case 'duplicate_chain_id':
				return __( 'Two chains have the same id.', 'multi-step-server-form-for-contact-form-7' );
			default:
				return $code;
		}
	}
}
