<?php
/**
 * File check: compares the plugin files with the checksums.json manifest written when the release zip is built.
 *
 * @package FormChainMultistep
 */

namespace FormChainMultistep;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the manifest and compares the MD5 hash of every listed file. Only files inside the plugin folder are read,
 * and no path comes from user input.
 */
final class Integrity {

	/**
	 * Name of the manifest file in the plugin folder.
	 */
	const MANIFEST = 'checksums.json';

	/**
	 * Extensions of files that are reported when they are in the plugin folder but not in the manifest.
	 */
	const CODE_EXTENSIONS = array( 'php', 'js', 'css' );

	/**
	 * Most entries listed for one kind of result, so that a broken folder cannot make the screen huge.
	 */
	const MAX_LISTED = 200;

	/**
	 * Compares the plugin files with the manifest.
	 *
	 * @return array {
	 *     @type string   $status  'ok', 'changed', 'missing' (no manifest) or 'invalid' (manifest not valid).
	 *     @type string   $version Version written in the manifest.
	 *     @type int      $count   Number of files in the manifest.
	 *     @type string[] $changed Files whose content differs.
	 *     @type string[] $missing Files that are listed but not found.
	 *     @type string[] $extra   PHP, JS and CSS files found but not listed.
	 * }
	 */
	public static function check(): array {
		$result  = array(
			'status'  => 'missing',
			'version' => '',
			'count'   => 0,
			'changed' => array(),
			'missing' => array(),
			'extra'   => array(),
		);
		$root    = self::root();
		$version = '';
		if ( ! is_file( $root . self::MANIFEST ) ) {
			return $result;
		}
		$files = self::manifest_files( $root, $version );
		if ( null === $files ) {
			$result['status'] = 'invalid';
			return $result;
		}
		$result['version'] = $version;
		$result['count']   = count( $files );
		foreach ( $files as $rel => $hash ) {
			$path = $root . $rel;
			if ( ! is_file( $path ) || is_link( $path ) ) {
				$result['missing'][] = $rel;
			} elseif ( md5_file( $path ) !== $hash ) {
				$result['changed'][] = $rel;
			}
		}
		$result['extra']  = self::extra_files( $root, $files );
		$result['status'] = ( $result['changed'] || $result['missing'] || $result['extra'] ) ? 'changed' : 'ok';
		foreach ( array( 'changed', 'missing', 'extra' ) as $key ) {
			$result[ $key ] = array_slice( $result[ $key ], 0, self::MAX_LISTED );
		}
		return $result;
	}

	/**
	 * Returns the plugin folder with forward slashes and one trailing slash.
	 *
	 * @return string
	 */
	private static function root(): string {
		return trailingslashit( wp_normalize_path( FCMS_DIR ) );
	}

	/**
	 * Reads and validates the manifest.
	 *
	 * @param string $root    Plugin folder.
	 * @param string $version Receives the version written in the manifest.
	 * @return array|null Hashes by relative path, or null when the manifest is missing or not valid.
	 */
	private static function manifest_files( string $root, &$version ): ?array {
		$version = '';
		$path    = $root . self::MANIFEST;
		if ( ! is_readable( $path ) || filesize( $path ) > 1048576 ) {
			return null;
		}
		$data = wp_json_file_decode( $path, array( 'associative' => true ) );
		if ( ! is_array( $data ) || ! isset( $data['files'] ) || ! is_array( $data['files'] ) || ! $data['files'] ) {
			return null;
		}
		$version = isset( $data['version'] ) && is_string( $data['version'] ) ? $data['version'] : '';
		$files   = array();
		foreach ( $data['files'] as $rel => $hash ) {
			if ( ! is_string( $rel ) || ! is_string( $hash ) || ! self::is_safe_path( $rel ) || ! preg_match( '/^[a-f0-9]{32}$/', $hash ) ) {
				return null;
			}
			$files[ $rel ] = $hash;
		}
		return $files;
	}

	/**
	 * Tells whether a manifest path is a plain relative path inside the plugin folder.
	 *
	 * @param string $rel Relative path.
	 * @return bool
	 */
	private static function is_safe_path( string $rel ): bool {
		if ( '' === $rel || self::MANIFEST === $rel || ! preg_match( '#^[A-Za-z0-9_][A-Za-z0-9_./-]*$#', $rel ) ) {
			return false;
		}
		foreach ( explode( '/', $rel ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Lists the PHP, JS and CSS files of the plugin folder that are not in the manifest. Links are not followed.
	 *
	 * @param string $root  Plugin folder.
	 * @param array  $files Hashes by relative path.
	 * @return string[] Relative paths, sorted.
	 */
	private static function extra_files( string $root, array $files ): array {
		$extra = array();
		try {
			$items = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO )
			);
			foreach ( $items as $item ) {
				if ( ! $item->isFile() || $item->isLink() ) {
					continue;
				}
				if ( ! in_array( strtolower( (string) $item->getExtension() ), self::CODE_EXTENSIONS, true ) ) {
					continue;
				}
				$rel = substr( wp_normalize_path( $item->getPathname() ), strlen( $root ) );
				if ( ! isset( $files[ $rel ] ) ) {
					$extra[] = $rel;
				}
				if ( count( $extra ) > self::MAX_LISTED ) {
					break;
				}
			}
		} catch ( \Exception $e ) {
			unset( $e );
		}
		sort( $extra, SORT_STRING );
		return $extra;
	}
}
