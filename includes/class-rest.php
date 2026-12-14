<?php
/**
 * Rest: the "start over" endpoint of the visitor.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Registers POST /fcms/v1/draft/clear?chain=<id>, the only route of the plugin. There is no route that reads a draft.
 *
 * The draft is found only by the cookie of the browser, so a visitor can delete only their own draft; no
 * draft identifier is ever taken from the request. The route is public by design (visitors are not logged in);
 * deleting needs a valid wp_rest nonce in the X-WP-Nonce header.
 */
class Rest {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public static function register(): void {
		$chain_arg = array(
			'chain' => array(
				'type'              => 'string',
				'required'          => true,
				'sanitize_callback' => 'sanitize_key',
			),
		);
		register_rest_route(
			FCMS_REST_NS,
			'/draft/clear',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( self::class, 'can_clear' ),
				'callback'            => array( self::class, 'clear_draft' ),
				'args'                => $chain_arg,
			)
		);
	}

	/**
	 * Permission check of the clear route: a valid wp_rest nonce in the X-WP-Nonce header.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return bool
	 */
	public static function can_clear( $req ): bool {
		$nonce = (string) $req->get_header( 'x_wp_nonce' );
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' );
	}

	/**
	 * Finds the chain named by the query parameter chain, only among valid chains.
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return Chain|null
	 */
	private static function chain_of( $req ): ?Chain {
		$chain = Registry::get()->chain( (string) $req->get_param( 'chain' ) );
		return ( $chain && $chain->is_valid() ) ? $chain : null;
	}

	/**
	 * Deletes the visitor's draft of one chain and clears its cookie ("start over").
	 *
	 * @param \WP_REST_Request $req Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function clear_draft( $req ) {
		$chain = self::chain_of( $req );
		if ( ! $chain ) {
			return rest_ensure_response(
				array(
					'deleted'   => false,
					'had_draft' => false,
				)
			);
		}
		$sid       = Session::sid( $chain );
		$had_draft = '' !== $sid;
		if ( $had_draft ) {
			TransientStore::delete( $chain, $sid, 'start_over' );
		}
		Session::clear( $chain );
		return rest_ensure_response(
			array(
				'deleted'   => true,
				'had_draft' => $had_draft,
			)
		);
	}
}
