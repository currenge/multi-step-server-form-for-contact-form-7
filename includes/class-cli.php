<?php
/**
 * WP-CLI commands: wp multi-step-server-form ...
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Manages chains from the command line.
 */
class Cli {

	/**
	 * Lists the chains.
	 *
	 * ## EXAMPLES
	 *
	 *     wp multi-step-server-form list
	 *
	 * @subcommand list
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Named arguments.
	 * @return void
	 */
	public function list_( $args, $assoc ) {
		$rows = array();
		foreach ( Chains::all() as $def ) {
			if ( ! is_array( $def ) || ! isset( $def['id'] ) ) {
				continue;
			}
			$issues = Chains::health( (string) $def['id'] );
			$rows[] = array(
				'id'     => $def['id'],
				'title'  => $def['title'] ?? '',
				'forms'  => implode( ',', Chains::form_ids( $def ) ),
				'page'   => (int) ( $def['page_id'] ?? 0 ),
				'status' => array_filter( $issues, array( Admin::class, 'is_error' ) ) ? 'locked' : ( $issues ? 'warning' : 'active' ),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'title', 'forms', 'page', 'status' ) );
	}

	/**
	 * Creates a chain: new blank forms (--steps) or existing forms (--forms), and a page.
	 *
	 * ## OPTIONS
	 *
	 * --title=<title>
	 * : Chain name.
	 *
	 * [--steps=<number>]
	 * : Number of new blank forms (2 to 20, default 3). Ignored, with a warning, when --forms is given.
	 *
	 * [--forms=<ids>]
	 * : Existing form ids in order, separated by commas. The last one sends the email.
	 *
	 * [--page=<page>]
	 * : "new" for a new page, "none" for no page, or the id of an existing page.
	 * ---
	 * default: new
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp multi-step-server-form create --title="Order" --steps=3
	 *     wp multi-step-server-form create --title="Order" --forms=12,13,14 --page=none
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Named arguments.
	 * @return void
	 */
	public function create( $args, $assoc ) {
		$title = (string) ( $assoc['title'] ?? '' );
		$page  = (string) ( $assoc['page'] ?? 'new' );
		if ( 'new' === $page ) {
			$page_id = 0;
		} elseif ( 'none' === $page ) {
			$page_id = -1;
		} elseif ( ctype_digit( $page ) && 'page' === get_post_type( (int) $page ) ) {
			$page_id = (int) $page;
		} else {
			\WP_CLI::error( __( 'The page must be "new", "none" or the id of an existing page.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		$before = array();
		foreach ( Chains::all() as $def ) {
			if ( is_array( $def ) && isset( $def['id'] ) ) {
				$before[ (string) $def['id'] ] = (string) ( $def['title'] ?? '' );
			}
		}
		if ( isset( $assoc['forms'] ) ) {
			if ( isset( $assoc['steps'] ) ) {
				\WP_CLI::warning( __( '--steps is ignored when --forms is given: the chain has one step for each form in --forms.', 'multi-step-server-form-for-contact-form-7' ) );
			}
			$ids = array();
			foreach ( explode( ',', (string) $assoc['forms'] ) as $token ) {
				$token = trim( $token );
				if ( ! ctype_digit( $token ) || (int) $token <= 0 ) {
					\WP_CLI::error(
						sprintf(
							/* translators: %s: the value given on the command line. */
							__( '--forms must be form ids (whole numbers above 0) separated by commas. "%s" is not a form id.', 'multi-step-server-form-for-contact-form-7' ),
							$token
						)
					);
					return;
				}
				$ids[] = (int) $token;
			}
			$result = Chains::connect_forms( $title, $ids, $page_id );
		} else {
			$steps = trim( (string) ( $assoc['steps'] ?? '3' ) );
			if ( ! ctype_digit( $steps ) || (int) $steps < 2 || (int) $steps > 20 ) {
				\WP_CLI::error(
					sprintf(
						/* translators: %s: the value given on the command line. */
						__( '--steps must be a whole number from 2 to 20. "%s" is not.', 'multi-step-server-form-for-contact-form-7' ),
						$steps
					)
				);
				return;
			}
			$result = Chains::create_chain( $title, (int) $steps, $page_id );
		}
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
			return;
		}
		// The id is made from the name; when that id is taken, a number is added (order_2). Say so, because the
		// administrator may expect the first id in the shortcode or in other commands.
		$base = (string) preg_replace( '/_\d+$/', '', (string) $result['id'] );
		if ( in_array( (string) $result['title'], $before, true ) || ( $base !== $result['id'] && isset( $before[ $base ] ) ) ) {
			\WP_CLI::warning(
				sprintf(
					/* translators: 1: chain name, 2: id of the new chain. */
					__( 'A chain named like "%1$s" already exists, so the new chain got the id "%2$s". Use this id in the shortcode and in other commands.', 'multi-step-server-form-for-contact-form-7' ),
					$result['title'],
					$result['id']
				)
			);
		}
		\WP_CLI::success(
			sprintf(
				/* translators: 1: chain id, 2: form ids, 3: page id, 4: shortcode. */
				__( 'Chain "%1$s" created with forms %2$s, page %3$d. Shortcode: %4$s', 'multi-step-server-form-for-contact-form-7' ),
				$result['id'],
				implode( ',', Chains::form_ids( $result ) ),
				(int) $result['page_id'],
				Chains::shortcode( $result['id'] )
			)
		);
	}

	/**
	 * Applies the email settings of a chain again: email off on every step except the last one.
	 *
	 * ## OPTIONS
	 *
	 * <chain>
	 * : Chain id.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Named arguments.
	 * @return void
	 */
	public function apply( $args, $assoc ) {
		$chain_id = sanitize_key( (string) ( $args[0] ?? '' ) );
		if ( null === Chains::get( $chain_id ) ) {
			\WP_CLI::error( __( 'This chain does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		$changed = Chains::apply( $chain_id );
		\WP_CLI::success(
			sprintf(
				/* translators: %d: number of forms. */
				_n( '%d form changed.', '%d forms changed.', $changed, 'multi-step-server-form-for-contact-form-7' ),
				$changed
			)
		);
	}

	/**
	 * Disconnects a chain. Every form gets its email settings back; forms and page are kept.
	 *
	 * ## OPTIONS
	 *
	 * <chain>
	 * : Chain id.
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Named arguments.
	 * @return void
	 */
	public function disconnect( $args, $assoc ) {
		$chain_id = sanitize_key( (string) ( $args[0] ?? '' ) );
		if ( ! Chains::disconnect( $chain_id ) ) {
			\WP_CLI::error( __( 'This chain does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		\WP_CLI::success( __( 'The chain was disconnected.', 'multi-step-server-form-for-contact-form-7' ) );
	}

	/**
	 * Writes the text of a file into the Form tab of one step. The previous text is backed up.
	 *
	 * ## OPTIONS
	 *
	 * <chain>
	 * : Chain id.
	 *
	 * <step>
	 * : Step number, from 1.
	 *
	 * <file>
	 * : Path of a .txt or .html file.
	 *
	 * @subcommand import-form
	 *
	 * @param array $args  Positional arguments.
	 * @param array $assoc Named arguments.
	 * @return void
	 */
	public function import_form( $args, $assoc ) {
		$chain_id = sanitize_key( (string) ( $args[0] ?? '' ) );
		$step     = (int) ( $args[1] ?? 0 );
		$file     = (string) ( $args[2] ?? '' );
		$def      = Chains::get( $chain_id );
		if ( null === $def ) {
			\WP_CLI::error( __( 'This chain does not exist.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		$ids = Chains::form_ids( $def );
		if ( $step < 1 || $step > count( $ids ) ) {
			\WP_CLI::error(
				sprintf(
					/* translators: %d: number of steps. */
					__( 'The step must be between 1 and %d.', 'multi-step-server-form-for-contact-form-7' ),
					count( $ids )
				)
			);
			return;
		}
		$ext = strtolower( (string) pathinfo( $file, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'txt', 'html', 'htm' ), true ) || ! is_readable( $file ) || filesize( $file ) > Chains::MAX_SOURCE_BYTES ) {
			\WP_CLI::error( __( 'The file must be a readable .txt or .html file of up to 256 KB.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file named by the operator.
		$text    = (string) file_get_contents( $file );
		$form_id = $ids[ $step - 1 ];
		if ( ! Chains::set_source( $form_id, $text ) ) {
			\WP_CLI::error( __( 'The text is too large.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		if ( 'same' === Chains::source_state( $form_id ) ) {
			\WP_CLI::success( __( 'The form already has this content.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		if ( ! Chains::apply_source( $form_id ) ) {
			\WP_CLI::error( __( 'The form could not be updated.', 'multi-step-server-form-for-contact-form-7' ) );
			return;
		}
		\WP_CLI::success(
			sprintf(
				/* translators: %d: form id. */
				__( 'Form %d updated. The previous version was backed up.', 'multi-step-server-form-for-contact-form-7' ),
				$form_id
			)
		);
	}
}
