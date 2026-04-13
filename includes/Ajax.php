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
 * Ajax handler for SmartFiles REST API endpoints.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and handles all SmartFiles REST API routes.
 */
class Ajax {

	/**
	 * Return a standardised success response.
	 *
	 * @param mixed  $data    Response payload.
	 * @param string $message Human-readable success message.
	 * @param int    $status  HTTP status code.
	 *
	 * @return \WP_REST_Response
	 */
	private static function success( $data, string $message = '', int $status = 200 ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'success' => true,
				'data'    => $data,
				'message' => $message,
			),
			$status
		);
	}

	/**
	 * Convert an exception into a WP_Error via Security::rest_error().
	 *
	 * @param \Exception $e The caught exception.
	 *
	 * @return \WP_Error
	 */
	private static function error( \Exception $e ): \WP_Error {
		return Security::rest_error( $e );
	}

	/**
	 * Register all REST API routes under the smartfiles/v1 namespace.
	 *
	 * @return void
	 */
	// REST API nonce verification is handled automatically by WordPress
	// via the X-WP-Nonce header on all routes in this namespace.
	// Individual nonce checks are performed in Security::verify_nonce().
	public static function register(): void {
		$routes = array(
			array(
				'route'    => '/files',
				'method'   => 'GET',
				'callback' => 'get_files',
				'args'     => array(
					'path'        => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'show_hidden' => array(
						'required'          => false,
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			),
			array(
				'route'    => '/files/info',
				'method'   => 'GET',
				'callback' => 'get_file_info',
				'args'     => array(
					'path' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/files/directory',
				'method'   => 'POST',
				'callback' => 'create_directory',
				'args'     => array(
					'path' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'name' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_file_name',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/files/rename',
				'method'   => 'POST',
				'callback' => 'rename_item',
				'args'     => array(
					'path'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
					'new_name' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_file_name',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/files/copy',
				'method'   => 'POST',
				'callback' => 'copy_item',
				'args'     => array(
					'source'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
					'destination' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/files/move',
				'method'   => 'POST',
				'callback' => 'move_item',
				'args'     => array(
					'source'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
					'destination' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/files/delete',
				'method'   => 'DELETE',
				'callback' => 'delete_item',
				'args'     => array(
					'path'  => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
					'force' => array(
						'required'          => false,
						'type'              => 'boolean',
						'default'           => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
				),
			),
			array(
				'route'    => '/files/read',
				'method'   => 'GET',
				'callback' => 'read_file',
				'args'     => array(
					'path' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/files/write',
				'method'   => 'POST',
				'callback' => 'write_file',
				'args'     => array(
					'path'    => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
					'content' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => null,
						'validate_callback' => function ( $value ) {
							return is_string( $value );
						},
					),
				),
			),
			array(
				'route'    => '/upload',
				'method'   => 'POST',
				'callback' => 'handle_upload',
				'args'     => array(
					'destination' => array(
						'required'          => false,
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
			array(
				'route'    => '/download',
				'method'   => 'GET',
				'callback' => 'handle_download',
				'args'     => array(
					'path' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return ! empty( trim( $value ) );
						},
					),
				),
			),
			array(
				'route'    => '/settings',
				'method'   => 'GET',
				'callback' => 'get_settings',
				'args'     => array(),
			),
			array(
				'route'    => '/settings',
				'method'   => 'POST',
				'callback' => 'save_settings',
				'args'     => array(
					'theme'               => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'root_directory'      => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'show_hidden_files'   => array(
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'enable_archive'      => array(
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'enable_search'       => array(
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'enable_audit_log'    => array(
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
					),
					'audit_log_retention' => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
					'items_per_page'      => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
					),
				),
			),
			array(
				'route'    => '/search',
				'method'   => 'GET',
				'callback' => 'search_files',
				'args'     => array(
					'query'           => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => function ( $value ) {
							return is_string( $value ) && ! empty( trim( $value ) );
						},
					),
					'path'            => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'type'            => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
						'default'           => 'all',
					),
					'extension'       => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'modified_after'  => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'modified_before' => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'content_search'  => array(
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'default'           => false,
					),
				),
			),
			array(
				'route'    => '/permissions',
				'method'   => 'GET',
				'callback' => 'get_permissions',
				'args'     => array(),
			),
			array(
				'route'    => '/permissions',
				'method'   => 'POST',
				'callback' => 'save_permissions',
				'args'     => array(
					'permissions' => array(
						'required'          => true,
						'validate_callback' => function ( $value ) {
							return is_array( $value );
						},
					),
				),
			),
			array(
				'route'    => '/permissions/check',
				'method'   => 'GET',
				'callback' => 'check_user_permission',
				'args'     => array(
					'operation' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'path'      => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
			array(
				'route'    => '/archive/compress',
				'method'   => 'POST',
				'callback' => 'compress_files',
				'args'     => array(
					'paths'       => array(
						'required'          => true,
						'validate_callback' => function ( $v ) {
							return is_array( $v ) && count( $v ) > 0; },
					),
					'destination' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'name'        => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_file_name',
						'default'           => '',
					),
				),
			),
			array(
				'route'    => '/archive/extract',
				'method'   => 'POST',
				'callback' => 'extract_archive',
				'args'     => array(
					'path'        => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'destination' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			),
			array(
				'route'    => '/archive/check',
				'method'   => 'GET',
				'callback' => 'check_archive_support',
				'args'     => array(),
			),
			array(
				'route'    => '/ai/prompt',
				'method'   => 'POST',
				'callback' => 'ai_prompt',
				'args'     => array(
					'prompt'         => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'current_path'   => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
						'default'           => '',
					),
					'selected_count' => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
						'default'           => 0,
					),
					'total_items'    => array(
						'required'          => false,
						'sanitize_callback' => 'absint',
						'default'           => 0,
					),
					'file_list'      => array(
						'required'          => false,
						'validate_callback' => function ( $v ) {
							return is_array( $v ); },
						'default'           => array(),
					),
				),
			),
			array(
				'route'    => '/ai/status',
				'method'   => 'GET',
				'callback' => 'ai_status',
				'args'     => array(),
			),
			array(
				'route'    => '/analytics',
				'method'   => 'GET',
				'callback' => 'get_analytics',
				'args'     => array(
					'path'  => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'fresh' => array(
						'required'          => false,
						'sanitize_callback' => 'rest_sanitize_boolean',
						'default'           => false,
					),
				),
			),
			array(
				'route'    => '/logs',
				'method'   => 'GET',
				'callback' => 'get_logs',
				'args'     => array(
					'page'     => array(
						'required'          => false,
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'required'          => false,
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'action'   => array(
						'required'          => false,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			),
		);

		foreach ( $routes as $route ) {
			register_rest_route(
				SMARTFILES_REST_NAMESPACE,
				$route['route'],
				array(
					'methods'             => $route['method'],
					'callback'            => array( self::class, $route['callback'] ),
					'permission_callback' => array( Security::class, 'check_permission' ),
					'args'                => $route['args'] ?? array(),
				)
			);
		}

		add_filter( 'rest_pre_dispatch', array( self::class, 'rate_limit' ), 10, 3 );
	}

	/**
	 * List directory contents with breadcrumbs.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or path is invalid.
	 */
	public static function get_files( \WP_REST_Request $request ) {
		try {
			$path        = Security::sanitize_request_path( $request, 'path' );
			$show_hidden = (bool) $request->get_param( 'show_hidden' );

			if ( ! Permissions::can( 'read', $path ) ) {
				throw new \Exception( 'You do not have permission to access this location', 403 );
			}

			$result = FileSystem::list_directory( $path, $show_hidden );

			$root = Security::get_allowed_root();

			// Strip absolute paths from items.
			$items = array_map(
				function ( $item ) {
					unset( $item['path'] );
					return $item;
				},
				$result['items']
			);

			// Build relative path for current directory.
			$relative_path = ( $path === $root ) ? '' : ltrim( substr( $path, strlen( $root ) ), '/' );

			// Build breadcrumb trail.
			$breadcrumbs = array(
				array(
					'name'     => 'Home',
					'relative' => '',
				),
			);

			if ( ! empty( $relative_path ) ) {
				$segments    = explode( '/', $relative_path );
				$accumulated = '';
				foreach ( $segments as $segment ) {
					$accumulated   = '' === $accumulated ? $segment : $accumulated . '/' . $segment;
					$breadcrumbs[] = array(
						'name'     => $segment,
						'relative' => $accumulated,
					);
				}
			}

			return self::success(
				array(
					'items'        => $items,
					'total'        => $result['total'],
					'breadcrumbs'  => $breadcrumbs,
					'current_path' => $relative_path,
				)
			);
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Get file or directory metadata.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or path is invalid.
	 */
	public static function get_file_info( \WP_REST_Request $request ) {
		try {
			$path = Security::sanitize_request_path( $request, 'path' );

			if ( ! Permissions::can( 'read', $path ) ) {
				throw new \Exception( 'You do not have permission to access this location', 403 );
			}

			$info = FileSystem::get_file_info( $path );
			unset( $info['path'] );

			return self::success( $info );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Create a new directory.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or directory creation fails.
	 */
	public static function create_directory( \WP_REST_Request $request ) {
		try {
			$path = Security::sanitize_request_path( $request, 'path' );

			if ( ! Permissions::can( 'write', $path ) ) {
				throw new \Exception( 'You do not have permission to modify this location', 403 );
			}

			$name = sanitize_file_name( $request->get_param( 'name' ) );
			$info = FileSystem::create_directory( $path, $name );
			unset( $info['path'] );

			return self::success( $info, 'Directory created successfully', 201 );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Rename a file or directory.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or rename fails.
	 */
	public static function rename_item( \WP_REST_Request $request ) {
		try {
			$path = Security::sanitize_request_path( $request, 'path' );

			if ( ! Permissions::can( 'write', $path ) ) {
				throw new \Exception( 'You do not have permission to modify this location', 403 );
			}

			$new_name = sanitize_file_name( $request->get_param( 'new_name' ) );
			$info     = FileSystem::rename_item( $path, $new_name );
			unset( $info['path'] );

			return self::success( $info, 'Item renamed successfully' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Copy a file or directory.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or copy fails.
	 */
	public static function copy_item( \WP_REST_Request $request ) {
		try {
			$source      = Security::sanitize_request_path( $request, 'source' );
			$destination = Security::sanitize_request_path( $request, 'destination' );

			if ( ! Permissions::can( 'write', $destination ) ) {
				throw new \Exception( 'You do not have permission to modify this location', 403 );
			}

			$info = FileSystem::copy_item( $source, $destination );
			unset( $info['path'] );

			return self::success( $info, 'Item copied successfully', 201 );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Move a file or directory.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or move fails.
	 */
	public static function move_item( \WP_REST_Request $request ) {
		try {
			$source      = Security::sanitize_request_path( $request, 'source' );
			$destination = Security::sanitize_request_path( $request, 'destination' );

			if ( ! Permissions::can( 'write', $destination ) ) {
				throw new \Exception( 'You do not have permission to modify this location', 403 );
			}

			$info = FileSystem::move_item( $source, $destination );
			unset( $info['path'] );

			return self::success( $info, 'Item moved successfully' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Delete a file or directory.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or deletion fails.
	 */
	public static function delete_item( \WP_REST_Request $request ) {
		try {
			$path  = Security::sanitize_request_path( $request, 'path' );
			$force = (bool) $request->get_param( 'force' );

			if ( ! Permissions::can( 'delete', $path ) ) {
				throw new \Exception( 'You do not have permission to delete items here', 403 );
			}

			if ( $force && ! current_user_can( 'manage_options' ) ) {
				throw new \Exception( 'Insufficient permissions for force delete', 403 );
			}

			FileSystem::delete_item( $path, $force );

			return self::success( null, 'Item deleted successfully' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Read file content with metadata.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or file read fails.
	 */
	public static function read_file( \WP_REST_Request $request ) {
		try {
			$path = Security::sanitize_request_path( $request, 'path' );

			if ( ! Permissions::can( 'read', $path ) ) {
				throw new \Exception( 'You do not have permission to access this location', 403 );
			}

			$content = FileSystem::read_file_content( $path );
			$info    = FileSystem::get_file_info( $path );
			unset( $info['path'] );

			return self::success(
				array(
					'content'    => $content,
					'info'       => $info,
					'encoding'   => mb_detect_encoding( $content ) ? mb_detect_encoding( $content ) : 'UTF-8',
					'line_count' => substr_count( $content, "\n" ) + 1,
				)
			);
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Write content to a file.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or file write fails.
	 */
	public static function write_file( \WP_REST_Request $request ) {
		try {
			$path    = Security::sanitize_request_path( $request, 'path' );
			$content = $request->get_param( 'content' );

			if ( ! Permissions::can( 'write', $path ) ) {
				throw new \Exception( 'You do not have permission to modify this location', 403 );
			}

			if ( ! is_string( $content ) ) {
				throw new \Exception( 'Content must be a string', 400 );
			}

			// 2 MB limit.
			if ( strlen( $content ) > 2 * 1024 * 1024 ) {
				throw new \Exception( 'Content exceeds maximum size of 2MB', 413 );
			}

			$info = FileSystem::write_file_content( $path, $content );
			unset( $info['path'] );

			return self::success( $info, 'File saved successfully' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Search for files by name.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or search fails.
	 */
	public static function search_files( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			$query           = sanitize_text_field( $request->get_param( 'query' ) );
			$type            = sanitize_key( $request->get_param( 'type' ) ?? 'all' );
			$extension       = sanitize_text_field( $request->get_param( 'extension' ) ?? '' );
			$modified_after  = sanitize_text_field( $request->get_param( 'modified_after' ) ?? '' );
			$modified_before = sanitize_text_field( $request->get_param( 'modified_before' ) ?? '' );
			$content_search  = (bool) $request->get_param( 'content_search' );

			if ( strlen( $query ) < 2 ) {
				throw new \Exception( 'Search query must be at least 2 characters', 400 );
			}

			$raw_path    = $request->get_param( 'path' );
			$search_root = ! empty( $raw_path )
				? Security::sanitize_request_path( $request, 'path' )
				: Security::get_allowed_root();

			if ( ! Permissions::can( 'read', $search_root ) ) {
				throw new \Exception( 'No permission to search this location', 403 );
			}

			$root         = Security::get_allowed_root();
			$results      = array();
			$searched     = 0;
			$skipped_dirs = array( 'node_modules', 'vendor', '.git', '.svn', '__pycache__', '.idea' );

			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $search_root, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ( $iterator as $item ) {
				if ( count( $results ) >= 200 ) {
					break; }
				if ( $searched > 50000 ) {
					break; }

				$filename = $item->getFilename();

				// Skip hidden.
				if ( str_starts_with( $filename, '.' ) ) {
					continue; }

				// Skip blacklisted dirs.
				if ( $item->isDir() && in_array( $filename, $skipped_dirs, true ) ) {
					continue; }

				// Skip items inside blacklisted dirs.
				$pathname = $item->getPathname();
				if (
					false !== strpos( $pathname, '/node_modules/' ) ||
					false !== strpos( $pathname, '/vendor/' ) ||
					false !== strpos( $pathname, '/.git/' )
				) {
					continue; }

				++$searched;

				// Type filter.
				if ( 'file' === $type && $item->isDir() ) {
					continue; }
				if ( 'directory' === $type && ! $item->isDir() ) {
					continue; }

				// Extension filter.
				if ( $extension && $item->isFile() ) {
					if ( strtolower( $item->getExtension() ) !== strtolower( ltrim( $extension, '.' ) ) ) {
						continue; }
				}

				// Modified date filters.
				if ( $modified_after && $item->getMTime() < strtotime( $modified_after ) ) {
					continue; }
				if ( $modified_before && $item->getMTime() > strtotime( $modified_before ) ) {
					continue; }

				// Permission check.
				if ( ! Permissions::can( 'read', $pathname ) ) {
					continue; }

				$name_match    = false !== stripos( $filename, $query );
				$content_match = false;
				$excerpt       = '';

				// Content search — only for readable text files under 1MB.
				if ( $content_search && $item->isFile() && $item->getSize() < 1048576 ) {
					$ext             = strtolower( $item->getExtension() );
					$searchable_exts = array_merge( SMARTFILES_EXT_DOCS, SMARTFILES_EXT_CODE );
					if ( in_array( $ext, $searchable_exts, true ) ) {
						$content = @file_get_contents( $pathname ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local file.
						if ( $content && false !== stripos( $content, $query ) ) {
							$content_match = true;
							$pos           = stripos( $content, $query );
							$start         = max( 0, $pos - 60 );
							$excerpt       = '...' . substr( $content, $start, 150 ) . '...';
							$excerpt       = str_ireplace( $query, '__MATCH__' . $query . '__ENDMATCH__', $excerpt );
						}
					}
				}

				if ( ! $name_match && ! $content_match ) {
					continue; }

				$relative = ltrim( substr( $pathname, strlen( $root ) ), '/' );
				$is_file  = $item->isFile();

				$results[] = array(
					'name'           => $filename,
					'relative'       => $relative,
					'type'           => $item->isDir() ? 'directory' : 'file',
					'size'           => $is_file ? $item->getSize() : null,
					'size_human'     => $is_file ? size_format( $item->getSize() ) : null,
					'extension'      => $is_file ? strtolower( $item->getExtension() ) : null,
					'modified'       => $item->getMTime(),
					'modified_human' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item->getMTime() ),
					'match_type'     => $name_match ? ( $content_match ? 'both' : 'name' ) : 'content',
					'excerpt'        => $excerpt,
					'is_image'       => in_array( strtolower( $item->getExtension() ), SMARTFILES_EXT_IMAGES, true ),
				);
			}

			// Sort: exact name match → name match → content match → modified desc.
			usort(
				$results,
				function ( $a, $b ) use ( $query ) {
					$a_exact = strtolower( $query ) === strtolower( $a['name'] ) ? 2 : ( 'name' === $a['match_type'] ? 1 : 0 );
					$b_exact = strtolower( $query ) === strtolower( $b['name'] ) ? 2 : ( 'name' === $b['match_type'] ? 1 : 0 );
					if ( $a_exact !== $b_exact ) {
						return $b_exact - $a_exact; }
					return $b['modified'] - $a['modified'];
				}
			);

			return self::success(
				array(
					'results'   => $results,
					'total'     => count( $results ),
					'query'     => $query,
					'searched'  => $searched,
					'truncated' => count( $results ) >= 200 || $searched >= 50000,
				)
			);
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Handle file upload with support for chunked uploads.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or upload fails.
	 */
	public static function handle_upload( \WP_REST_Request $request ) {
		try {
			$destination = Security::sanitize_request_path( $request, 'destination' );

			if ( ! Permissions::can( 'upload', $destination ) ) {
				throw new \Exception( 'You do not have permission to upload here', 403 );
			}

			$result = Uploader::handle( $request );

			// Chunked in-progress — not yet complete.
			if ( isset( $result['complete'] ) && false === $result['complete'] ) {
				return self::success( $result, 'Chunk received', 202 );
			}

			return self::success( $result, 'File uploaded successfully', 201 );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Handle secure file download with streaming.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return void
	 */
	public static function handle_download( \WP_REST_Request $request ): void {
		try {
			// Must exit cleanly — can't return WP_REST_Response for file streams.
			if ( ! Security::check_permission() ) {
				wp_die( esc_html__( 'Forbidden', 'smartfiles-manager' ), '', array( 'response' => 403 ) );
			}

			$path = Security::sanitize_request_path( $request, 'path' );

			if ( ! Permissions::can( 'read', $path ) ) {
				wp_die( esc_html__( 'You do not have permission to access this file', 'smartfiles-manager' ), '', array( 'response' => 403 ) );
			}

			if ( ! is_file( $path ) ) {
				wp_die( esc_html__( 'File not found', 'smartfiles-manager' ), '', array( 'response' => 404 ) );
			}

			if ( ! is_readable( $path ) ) {
				wp_die( esc_html__( 'File not readable', 'smartfiles-manager' ), '', array( 'response' => 403 ) );
			}

			$filename  = basename( $path );
			$mime      = FileSystem::get_mime_type( $path );
			$file_size = filesize( $path );

			Logger::log( 'download', $path );

			// Clean any output buffers — critical on hosts with output buffering enabled.
			while ( ob_get_level() ) {
				ob_end_clean();
			}

			header( 'Content-Description: File Transfer' );
			header( 'Content-Type: ' . $mime );
			header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
			header( 'Content-Transfer-Encoding: binary' );
			header( 'Content-Length: ' . $file_size );
			header( 'Cache-Control: must-revalidate, post-check=0, pre-check=0' );
			header( 'Pragma: public' );
			header( 'Expires: 0' );

			// Stream file in chunks — handles large files without memory exhaustion.
			$handle = fopen( $path, 'rb' );
			if ( $handle ) {
				while ( ! feof( $handle ) ) {
					echo fread( $handle, 8192 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file streaming, 8KB chunks.
					flush();
				}
				fclose( $handle );
			}
		} catch ( \Exception $e ) {
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => $e->getCode() ? $e->getCode() : 500 ) );
		}

		exit;
	}

	/**
	 * Get all plugin settings.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied.
	 */
	public static function get_settings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by REST API callback signature.
		try {
			if ( ! current_user_can( SMARTFILES_CAP_SETTINGS ) ) {
				throw new \Exception( 'Settings access required', 403 );
			}

			$keys = array(
				'theme',
				'root_directory',
				'show_hidden_files',
				'show_sensitive_files',
				'max_upload_size',
				'enable_archive',
				'allow_zip_upload',
				'enable_search',
				'enable_audit_log',
				'audit_log_retention',
				'items_per_page',
			);

			$data = array();
			foreach ( $keys as $key ) {
				$data[ $key ] = get_option( 'smartfiles_' . $key );
			}

			// Include PHP upload limits for display.
			$data['php_upload_max'] = ini_get( 'upload_max_filesize' );
			$data['php_post_max']   = ini_get( 'post_max_size' );

			// AI settings — never return actual API key.
			$data['enable_ai']      = get_option( 'smartfiles_enable_ai', false );
			$data['ai_api_key_set'] = ! empty( get_option( 'smartfiles_ai_api_key' ) );

			return self::success( $data );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Save plugin settings.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied.
	 */
	public static function save_settings( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! current_user_can( SMARTFILES_CAP_SETTINGS ) ) {
				throw new \Exception( 'Insufficient permissions', 403 );
			}

			$allowed = array(
				'theme'                => 'sanitize_text_field',
				'root_directory'       => 'sanitize_text_field',
				'show_hidden_files'    => 'rest_sanitize_boolean',
				'show_sensitive_files' => 'rest_sanitize_boolean',
				'enable_archive'       => 'rest_sanitize_boolean',
				'allow_zip_upload'     => 'rest_sanitize_boolean',
				'enable_search'        => 'rest_sanitize_boolean',
				'enable_audit_log'     => 'rest_sanitize_boolean',
				'audit_log_retention'  => 'absint',
				'items_per_page'       => 'absint',
				'enable_ai'            => 'rest_sanitize_boolean',
				'ai_api_key'           => 'sanitize_text_field',
			);

			$updated = array();
			foreach ( $allowed as $key => $sanitizer ) {
				if ( $request->has_param( $key ) ) {
					$value = call_user_func( $sanitizer, $request->get_param( $key ) );
					update_option( 'smartfiles_' . $key, $value );
					$updated[ $key ] = $value;
				}
			}

			return self::success( $updated, 'Settings saved' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Get all role permissions and available roles.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied.
	 */
	public static function get_permissions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by REST API callback signature.
		try {
			if ( ! current_user_can( SMARTFILES_CAP_SETTINGS ) ) {
				throw new \Exception( 'Settings access required', 403 );
			}

			return self::success(
				array(
					'permissions' => Permissions::get_all(),
					'roles'       => Permissions::get_wp_roles(),
					'operations'  => array( 'read', 'write', 'delete', 'upload' ),
				)
			);
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Save role permissions.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or data is invalid.
	 */
	public static function save_permissions( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! current_user_can( SMARTFILES_CAP_SETTINGS ) ) {
				throw new \Exception( 'Settings access required', 403 );
			}

			$raw = $request->get_param( 'permissions' );
			if ( ! is_array( $raw ) ) {
				throw new \Exception( 'Invalid permissions data', 400 );
			}

			Permissions::save_all( $raw );

			return self::success( Permissions::get_all(), 'Permissions saved successfully' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Check whether the current user can perform a specific operation.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function check_user_permission( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			$operation = sanitize_key( $request->get_param( 'operation' ) );
			$raw_path  = $request->get_param( 'path' );
			$path      = ! empty( $raw_path ) ? Security::sanitize_request_path( $request, 'path' ) : '';
			$allowed   = Permissions::can( $operation, $path );

			return self::success(
				array(
					'allowed'   => $allowed,
					'operation' => $operation,
				)
			);
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Retrieve audit log entries.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied.
	 */
	public static function get_logs( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! current_user_can( SMARTFILES_CAP_SETTINGS ) ) {
				throw new \Exception( 'Settings access required', 403 );
			}

			$args = array(
				'page'     => $request->get_param( 'page' ),
				'per_page' => min( $request->get_param( 'per_page' ), 100 ),
				'action'   => $request->get_param( 'action' ),
			);

			$logs = Logger::get_logs( $args );

			return self::success(
				array(
					'logs' => $logs,
					'args' => $args,
				)
			);
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Compress files into a zip archive.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or compression fails.
	 */
	public static function compress_files( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! get_option( 'smartfiles_enable_archive', true ) ) {
				throw new \Exception( 'Archive feature is disabled. Enable it in Settings.', 403 );
			}

			$raw_paths   = $request->get_param( 'paths' );
			$destination = Security::sanitize_request_path( $request, 'destination' );
			$name        = sanitize_file_name( $request->get_param( 'name' ) ?? '' );

			if ( ! Permissions::can( 'write', $destination ) ) {
				throw new \Exception( 'No permission to create archives here', 403 );
			}

			$validated_paths = array();
			foreach ( $raw_paths as $p ) {
				try {
					$validated_paths[] = Security::validate_path( sanitize_text_field( $p ) );
				} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Invalid paths are intentionally skipped.
					continue;
				}
			}

			$result = Archiver::compress( $validated_paths, $destination, $name );

			return self::success( $result, 'Archive created successfully', 201 );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Extract a zip archive.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or extraction fails.
	 */
	public static function extract_archive( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! get_option( 'smartfiles_enable_archive', true ) ) {
				throw new \Exception( 'Archive feature is disabled. Enable it in Settings.', 403 );
			}

			$path        = Security::sanitize_request_path( $request, 'path' );
			$destination = Security::sanitize_request_path( $request, 'destination' );

			if ( ! Permissions::can( 'write', $destination ) ) {
				throw new \Exception( 'No permission to extract here', 403 );
			}

			$result = Archiver::extract( $path, $destination );

			return self::success( $result, 'Archive extracted successfully', 201 );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Check if ZipArchive is available on the server.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function check_archive_support( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by REST API callback signature.
		return self::success( array( 'available' => Archiver::check_available() ) );
	}

	/**
	 * Handle an AI assistant prompt.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied or AI is not enabled.
	 */
	public static function ai_prompt( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! Security::check_permission() ) {
				throw new \Exception( 'Permission denied', 403 );
			}

			if ( ! AIAssistant::is_enabled() ) {
				throw new \Exception( 'AI Assistant is not enabled. Configure your API key in Settings.', 403 );
			}

			$prompt = sanitize_textarea_field( $request->get_param( 'prompt' ) );

			$raw_file_list     = $request->get_param( 'file_list' ) ?? array();
			$file_list_summary = array_slice(
				array_map(
					function ( $f ) {
						return ( $f['type'] ?? 'file' ) . ': ' . ( $f['name'] ?? '' );
					},
					$raw_file_list
				),
				0,
				50
			);

			$context = array(
				'current_path'   => sanitize_text_field( $request->get_param( 'current_path' ) ),
				'total_items'    => absint( $request->get_param( 'total_items' ) ),
				'selected_count' => absint( $request->get_param( 'selected_count' ) ),
				'file_list'      => implode( ', ', $file_list_summary ),
			);

			$result = AIAssistant::handle_prompt( $prompt, $context );

			return self::success( $result, 'AI response received' );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Check if AI assistant is enabled.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function ai_status( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Required by REST API callback signature.
		return self::success( array( 'enabled' => AIAssistant::is_enabled() ) );
	}

	/**
	 * Get storage analytics data.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 * @throws \Exception If permission is denied.
	 */
	public static function get_analytics( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		try {
			if ( ! current_user_can( SMARTFILES_CAP_SETTINGS ) ) {
				throw new \Exception( 'Analytics requires settings access', 403 );
			}

			if ( $request->get_param( 'fresh' ) ) {
				Analytics::bust_cache();
			}

			$raw_path = $request->get_param( 'path' );
			$path     = ! empty( $raw_path ) ? Security::sanitize_request_path( $request, 'path' ) : '';

			$result = Analytics::get_storage_summary( $path );

			return self::success( $result );
		} catch ( \Exception $e ) {
			return self::error( $e );
		}
	}

	/**
	 * Rate-limit write operations (POST/DELETE) to 60 per minute per user.
	 *
	 * @param mixed            $result  Pre-dispatch result.
	 * @param \WP_REST_Server  $server  REST server instance.
	 * @param \WP_REST_Request $request The incoming request.
	 *
	 * @return mixed|\WP_Error Original result or rate-limit error.
	 */
	public static function rate_limit( $result, $server, \WP_REST_Request $request ) {
		// Only apply to smartfiles routes.
		if ( false === strpos( $request->get_route(), 'smartfiles' ) ) {
			return $result;
		}

		// Only apply to write operations.
		$method = $request->get_method();
		if ( 'POST' !== $method && 'DELETE' !== $method ) {
			return $result;
		}

		$key   = 'smartfiles_rl_' . get_current_user_id();
		$count = get_transient( $key );

		if ( false === $count ) {
			set_transient( $key, 1, 60 );
			return $result;
		}

		$count = (int) $count;

		if ( $count >= 60 ) {
			return new \WP_Error(
				'smartfiles_rate_limited',
				'Too many requests. Please wait before trying again.',
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, 60 );

		return $result;
	}
}
