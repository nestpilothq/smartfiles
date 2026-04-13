<?php
/**
 * NestPilotHq SmartFiles – File Manager
 *
 * @package   SmartFiles
 * @author    NestPilotHq <hello@nestpilothq.com>
 * @copyright 2025 NestPilotHq
 * @license   GPL-2.0+
 * @link      https://nestpilothq.com/plugins/smartfiles
 */

/**
 * Security — path validation, nonce handling, and permission checks.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides security utilities for file operations and REST endpoints.
 */
class Security {

	/**
	 * Hardcoded whitelist of MIME types considered safe for file operations.
	 *
	 * @var string[]
	 */
	private static $safe_mimes = array(
		// Images.
		'image/jpeg',
		'image/png',
		'image/gif',
		'image/webp',
		'image/svg+xml',
		'image/bmp',
		'image/x-icon',
		'image/vnd.microsoft.icon',
		// Documents.
		'application/pdf',
		'application/msword',
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'application/vnd.ms-excel',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'application/vnd.ms-powerpoint',
		'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'application/rtf',
		// Text / code.
		'text/plain',
		'text/csv',
		'text/html',
		'text/css',
		'text/xml',
		'text/markdown',
		'text/x-markdown',
		'text/x-php',
		'text/x-python',
		'text/x-shellscript',
		'text/x-sql',
		'text/x-yaml',
		'text/yaml',
		'text/calendar',
		'application/json',
		'application/javascript',
		'application/x-javascript',
		'text/javascript',
		'application/xml',
		'application/x-httpd-php',
		'application/x-sh',
		'application/sql',
		'application/x-sql',
		// Archives.
		'application/zip',
		'application/x-zip-compressed',
		'application/gzip',
		'application/x-gzip',
		'application/x-tar',
		'application/x-rar-compressed',
		'application/x-7z-compressed',
		'application/x-bzip2',
		// Fonts.
		'font/woff',
		'font/woff2',
		'font/ttf',
		'font/otf',
		'application/font-woff',
		'application/x-font-woff',
		'application/x-font-ttf',
		// Media.
		'audio/mpeg',
		'audio/ogg',
		'audio/wav',
		'video/mp4',
		'video/webm',
		'video/ogg',
		// Other.
		'application/octet-stream',
	);

	/**
	 * Retrieve the absolute path to the allowed root directory for file operations.
	 *
	 * Uses the stored option for root_directory (relative to wp-content).
	 * Falls back to the default WP uploads directory if the configured path
	 * does not exist on disk.
	 *
	 * @return string Absolute path with no trailing slash.
	 */
	public static function get_allowed_root(): string {
		$configured = get_option( 'smartfiles_root_directory', '' );

		// Empty means the WordPress installation root (ABSPATH).
		if ( empty( trim( $configured ) ) ) {
			$resolved = realpath( ABSPATH );
		} elseif ( strpos( $configured, '/' ) === 0 || preg_match( '/^[A-Za-z]:/', $configured ) ) {
			// Absolute path (starts with / on Unix or drive letter on Windows).
			$resolved = realpath( $configured );
		} else {
			// Relative path — resolve from ABSPATH.
			$resolved = realpath( rtrim( ABSPATH, '/' ) . '/' . ltrim( $configured, '/' ) );
		}

		if ( false === $resolved ) {
			// Configured directory doesn't exist — fall back to ABSPATH.
			$resolved = realpath( ABSPATH );
		}

		return rtrim( $resolved, '/' );
	}

	/**
	 * Validate and resolve a raw file-system path against the allowed root.
	 *
	 * Sanitizes the input, blocks path-traversal attempts, resolves symlinks
	 * via realpath(), and confirms the result is within the allowed root.
	 *
	 * @param string $raw_path The untrusted path to validate.
	 *
	 * @return string The resolved absolute path guaranteed to be inside the allowed root.
	 *
	 * @throws \Exception With code 403 on traversal attempts or paths outside the root.
	 * @throws \Exception With code 404 when the path does not exist on disk.
	 */
	public static function validate_path( string $raw_path ): string {
		// Sanitize first — strips tags, encodes special chars.
		$path = sanitize_text_field( $raw_path );

		// Normalize directory separators to forward slashes.
		$path = str_replace( '\\', '/', $path );

		// Strip null bytes that could be used to truncate strings in C-based functions.
		$path = str_replace( "\0", '', $path );

		// Block explicit traversal patterns before even hitting the filesystem.
		if ( strpos( $path, '../' ) !== false || strpos( $path, '..\\' ) !== false ) {
			throw new \Exception( 'Path traversal detected', 403 );
		}

		// If the path is relative (not absolute), resolve it against the allowed root.
		if ( strpos( $path, '/' ) !== 0 && ! preg_match( '/^[A-Za-z]:/', $path ) ) {
			$path = self::get_allowed_root() . '/' . $path;
		}

		// Resolve symlinks and relative segments to a canonical path.
		$resolved = realpath( $path );
		if ( false === $resolved ) {
			throw new \Exception( 'Path does not exist', 404 );
		}

		// Confirm the resolved path lives within the allowed root.
		// Prevents symlink escapes and any traversal that slipped past the string check.
		$root = self::get_allowed_root();
		if ( strpos( $resolved, $root ) !== 0 ) {
			throw new \Exception( 'Path outside allowed directory', 403 );
		}

		return $resolved;
	}

	/**
	 * Validate and sanitize a filename, ensuring its extension is allowed.
	 *
	 * Strips directory components, runs WP sanitization, then checks the
	 * extension against both the blocked and safe lists.
	 *
	 * @param string $filename The raw filename to validate.
	 *
	 * @return string The sanitized filename.
	 *
	 * @throws \Exception With code 403 if the extension is blocked or not in the safe list.
	 */
	public static function validate_filename( string $filename ): string {
		// Strip any directory components — only the basename matters.
		$filename = basename( $filename );

		// WordPress sanitization: removes special chars, whitespace normalization.
		$filename = sanitize_file_name( $filename );

		// Administrators can upload any file type — a file manager must not
		// restrict the admin who has full server access anyway.
		if ( current_user_can( 'manage_options' ) ) {
			return $filename;
		}

		$ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

		// Blocked extensions are always rejected for non-admin users.
		if ( in_array( $ext, SMARTFILES_EXT_BLOCKED, true ) ) {
			throw new \Exception( 'File type not permitted', 403 );
		}

		// Only extensions in the safe list are allowed for non-admin users.
		if ( ! in_array( $ext, SMARTFILES_EXT_SAFE, true ) ) {
			throw new \Exception( 'File type not allowed', 403 );
		}

		return $filename;
	}

	/**
	 * Check whether the current user has access to SmartFiles.
	 *
	 * Used as the permission_callback for REST routes — WP REST API
	 * passes a \WP_REST_Request as the first argument, so we accept
	 * but ignore it.
	 *
	 * @return bool True if the current user has permission.
	 */
	public static function check_permission(): bool {
		// Admins always pass.
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		// Check custom capability.
		if ( ! current_user_can( SMARTFILES_CAP ) ) {
			return false;
		}

		// Check role permissions are configured.
		$perms = Permissions::get_for_current_user();

		return ! empty( $perms['operations'] );
	}

	/**
	 * Verify a nonce value for a given action.
	 *
	 * Prefixes the action with the plugin nonce prefix automatically.
	 * Throws on failure so callers can catch and convert to a WP_Error.
	 *
	 * @param string $nonce  The nonce value from the request.
	 * @param string $action The action name (without prefix).
	 *
	 * @return void
	 *
	 * @throws \Exception With code 403 if the nonce is invalid or expired.
	 */
	public static function verify_nonce( string $nonce, string $action ): void {
		$result = wp_verify_nonce( $nonce, SMARTFILES_NONCE_PREFIX . $action );

		// wp_verify_nonce returns false or 0 on failure, 1 or 2 on success.
		if ( ! $result ) {
			throw new \Exception( 'Invalid or expired nonce', 403 );
		}
	}

	/**
	 * Create a nonce for a given action with the plugin prefix.
	 *
	 * @param string $action The action name (without prefix).
	 *
	 * @return string The generated nonce string.
	 */
	public static function create_nonce( string $action ): string {
		return wp_create_nonce( SMARTFILES_NONCE_PREFIX . $action );
	}

	/**
	 * Extract, decode, and validate a path parameter from a REST request.
	 *
	 * Convenience method that combines URL-decoding with full path validation,
	 * so REST route callbacks don't need to repeat this logic.
	 *
	 * @param \WP_REST_Request $request The incoming REST request.
	 * @param string           $param   The parameter name to read. Defaults to 'path'.
	 *
	 * @return string The validated absolute path.
	 *
	 * @throws \Exception With code 400 if the parameter is missing.
	 * @throws \Exception Propagated from validate_path() on invalid paths.
	 */
	public static function sanitize_request_path( \WP_REST_Request $request, string $param = 'path' ): string {
		$raw = $request->get_param( $param );

		// Empty or missing path means the allowed root directory.
		if ( null === $raw || '' === $raw || '' === trim( $raw ) ) {
			return self::get_allowed_root();
		}

		// Decode percent-encoded characters (e.g. %20 → space) before validation.
		$decoded = rawurldecode( $raw );

		return self::validate_path( $decoded );
	}

	/**
	 * Convert an exception into a WP_Error suitable for REST responses.
	 *
	 * Maps exception codes to semantic WP error codes. This is the single
	 * error-response factory — all REST routes should use this instead of
	 * constructing WP_Error directly.
	 *
	 * @param \Exception $e The caught exception.
	 *
	 * @return \WP_Error A WP_Error with the appropriate code and HTTP status.
	 */
	public static function rest_error( \Exception $e ): \WP_Error {
		$status = $e->getCode() ? $e->getCode() : 500;

		$map = array(
			400 => 'smartfiles_bad_request',
			403 => 'smartfiles_forbidden',
			404 => 'smartfiles_not_found',
		);

		$code = isset( $map[ $status ] ) ? $map[ $status ] : 'smartfiles_error';

		return new \WP_Error( $code, $e->getMessage(), array( 'status' => $status ) );
	}

	/**
	 * Check whether a file's detected MIME type is in the safe whitelist.
	 *
	 * Uses WordPress's wp_check_filetype_and_ext() for detection, then
	 * cross-references against a hardcoded list of known-safe MIME types.
	 *
	 * @param string $filepath Absolute path to the file on disk.
	 *
	 * @return bool True if the MIME type is whitelisted, false otherwise.
	 */
	public static function is_safe_mime( string $filepath ): bool {
		$check = wp_check_filetype_and_ext( $filepath, basename( $filepath ) );

		// If WP couldn't determine the extension or type, treat as unsafe.
		if ( empty( $check['ext'] ) || false === $check['type'] ) {
			return false;
		}

		return in_array( $check['type'], self::$safe_mimes, true );
	}
}
