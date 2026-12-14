<?php
/**
 * Http: no-store headers and CORS removal for answers and pages that may hold personal values.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Marks Contact Form 7 feedback answers, the draft endpoints and pages of chain visitors as not cacheable, and
 * removes the WordPress CORS headers from the draft endpoints.
 */
class Http {

	/**
	 * Adds no-store headers to Contact Form 7 feedback answers and to the draft endpoints.
	 *
	 * @param \WP_HTTP_Response $response Response.
	 * @param \WP_REST_Server   $server   Server (unused).
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_HTTP_Response
	 */
	public static function rest_headers( $response, $server, $request ) {
		unset( $server );
		$route = (string) $request->get_route();
		if ( false !== strpos( $route, '/contact-forms/' ) || 0 === strpos( $route, '/' . FCMS_REST_NS . '/' ) ) {
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
			$response->header( 'Pragma', 'no-cache' );
		}
		return $response;
	}

	/**
	 * Removes the CORS headers that WordPress adds, only for the REST namespaces of this plugin.
	 *
	 * WordPress mirrors every Origin with Access-Control-Allow-Credentials: true. For the draft endpoints this would
	 * let another origin read a personal draft with the visitor's cookie. Turned off by FCMS_STRIP_CORS = false.
	 *
	 * @param bool              $served  Whether the request was already served (returned unchanged).
	 * @param \WP_HTTP_Response $result  Result (unused).
	 * @param \WP_REST_Request  $request Request.
	 * @return bool
	 */
	public static function strip_cors( $served, $result, $request ) {
		unset( $result );
		if ( ! FCMS_STRIP_CORS || headers_sent() ) {
			return $served;
		}
		/**
		 * Filters the REST namespaces whose answers carry no CORS headers.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $namespaces Namespaces without a leading slash; default: FCMS_REST_NS only.
		 */
		$namespaces = (array) apply_filters( 'fcms_no_cors_namespaces', array( FCMS_REST_NS ) );
		$route      = (string) $request->get_route();
		foreach ( $namespaces as $ns ) {
			if ( 0 === strpos( $route, '/' . trim( (string) $ns, '/' ) . '/' ) ) {
				header_remove( 'Access-Control-Allow-Origin' );
				header_remove( 'Access-Control-Allow-Credentials' );
				header_remove( 'Access-Control-Allow-Methods' );
				break;
			}
		}
		return $served;
	}

	/**
	 * Marks the page as not cacheable when it shows a chain or when the visitor holds a chain cookie.
	 *
	 * A chain page depends on the visitor's saved answers (current step, refilled values, revision), so a page cache
	 * must never store it. The check reads only the stored definitions, the query and the cookie names, so pages that
	 * have nothing to do with a chain cost almost nothing.
	 *
	 * @return void
	 */
	public static function page_nocache(): void {
		$defs = Chains::all();
		if ( empty( $defs ) ) {
			return;
		}
		$hit = false;
		// The step parameter of each chain (FCMS_STEP_PARAM . '_' . chain id) and the shared one of older versions.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the names of the query parameters are checked.
		foreach ( array_keys( (array) $_GET ) as $key ) {
			if ( 0 === strpos( (string) $key, FCMS_STEP_PARAM ) ) {
				$hit = true;
				break;
			}
		}
		if ( ! $hit && is_singular() ) {
			$page = (int) get_queried_object_id();
			foreach ( $defs as $def ) {
				if ( $page > 0 && is_array( $def ) && (int) ( $def['page_id'] ?? 0 ) === $page ) {
					$hit = true;
					break;
				}
			}
		}
		if ( ! $hit ) {
			foreach ( array_keys( $_COOKIE ) as $name ) {
				$name = (string) $name;
				if ( 0 === strpos( $name, FCMS_PREFIX ) || 0 === strpos( $name, '__Host-' . FCMS_PREFIX ) ) {
					$hit = true;
					break;
				}
			}
		}
		if ( $hit ) {
			self::no_cache();
		}
	}

	/**
	 * Tells page caches and browsers not to store the current page.
	 *
	 * @return void
	 */
	public static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// Read by page cache plugins: a page with a chain is never cached.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared convention of page cache plugins.
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}
}
