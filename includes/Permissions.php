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
 * Permissions management for SmartFiles.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles role-based permission checks and storage for file operations.
 */
class Permissions {

	/**
	 * Register the custom manage_files capability for administrators.
	 *
	 * Hooked on 'init' to ensure admins always have access.
	 *
	 * @return void
	 */
	public static function register_capability(): void {
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( SMARTFILES_CAP ) ) {
			$admin->add_cap( SMARTFILES_CAP );
		}
	}

	/**
	 * Retrieve all role permission entries.
	 *
	 * @return array Array of permission entries, one per configured role.
	 */
	public static function get_all(): array {
		$perms = get_option( 'smartfiles_role_permissions', array() );

		if ( ! empty( $perms ) ) {
			return $perms;
		}

		// Return default admin entry when nothing is stored.
		return array(
			array(
				'role'          => 'administrator',
				'paths'         => array( '' ),
				'operations'    => array( 'read', 'write', 'delete', 'upload' ),
				'show_hidden'   => true,
				'max_upload_mb' => 50,
			),
		);
	}

	/**
	 * Get permission entry for a specific role.
	 *
	 * @param string $role The WordPress role slug.
	 *
	 * @return array Permission entry for the role, or zero-access default if not found.
	 */
	public static function get_for_role( string $role ): array {
		$all = self::get_all();

		foreach ( $all as $entry ) {
			if ( $entry['role'] === $role ) {
				return $entry;
			}
		}

		return array(
			'role'          => $role,
			'paths'         => array(),
			'operations'    => array(),
			'show_hidden'   => false,
			'max_upload_mb' => 0,
		);
	}

	/**
	 * Get merged permissions for the currently logged-in user.
	 *
	 * Administrators with manage_options always receive full access.
	 * Users with multiple roles get the union of all role permissions.
	 *
	 * @return array Merged permission entry for the current user.
	 */
	public static function get_for_current_user(): array {
		$user = wp_get_current_user();

		if ( ! $user->exists() ) {
			return array(
				'role'          => 'none',
				'paths'         => array(),
				'operations'    => array(),
				'show_hidden'   => false,
				'max_upload_mb' => 0,
			);
		}

		// Admins always get full access.
		if ( $user->has_cap( 'manage_options' ) ) {
			return array(
				'role'          => 'administrator',
				'paths'         => array( '' ),
				'operations'    => array( 'read', 'write', 'delete', 'upload' ),
				'show_hidden'   => true,
				'max_upload_mb' => 50,
			);
		}

		$roles = $user->roles;
		if ( empty( $roles ) ) {
			return array(
				'role'          => 'none',
				'paths'         => array(),
				'operations'    => array(),
				'show_hidden'   => false,
				'max_upload_mb' => 0,
			);
		}

		// Merge permissions across all user roles.
		$merged_paths      = array();
		$merged_operations = array();
		$show_hidden       = false;
		$max_upload_mb     = 0;

		foreach ( $roles as $role_slug ) {
			$perms             = self::get_for_role( $role_slug );
			$merged_paths      = array_merge( $merged_paths, $perms['paths'] );
			$merged_operations = array_merge( $merged_operations, $perms['operations'] );
			if ( $perms['show_hidden'] ) {
				$show_hidden = true;
			}
			if ( $perms['max_upload_mb'] > $max_upload_mb ) {
				$max_upload_mb = $perms['max_upload_mb'];
			}
		}

		return array(
			'role'          => implode( ',', $roles ),
			'paths'         => array_values( array_unique( $merged_paths ) ),
			'operations'    => array_values( array_unique( $merged_operations ) ),
			'show_hidden'   => $show_hidden,
			'max_upload_mb' => $max_upload_mb,
		);
	}

	/**
	 * Check whether the current user can perform an operation, optionally at a specific path.
	 *
	 * @param string $operation The operation to check (read, write, delete, upload).
	 * @param string $path      Optional absolute path to check against allowed paths.
	 *
	 * @return bool True if the user has permission.
	 */
	public static function can( string $operation, string $path = '' ): bool {
		$perms = self::get_for_current_user();

		if ( ! in_array( $operation, $perms['operations'], true ) ) {
			return false;
		}

		if ( ! empty( $path ) ) {
			$root = Security::get_allowed_root();

			// If path is the root itself, allow.
			if ( rtrim( $path, '/' ) === rtrim( $root, '/' ) ) {
				return true;
			}

			// Convert absolute path to relative.
			$relative = ltrim( substr( $path, strlen( $root ) ), '/' );

			// Empty string in paths means full access.
			if ( in_array( '', $perms['paths'], true ) ) {
				return true;
			}

			// Check if relative path starts with any allowed path.
			$allowed = false;
			foreach ( $perms['paths'] as $allowed_path ) {
				if ( $relative === $allowed_path || strpos( $relative, $allowed_path . '/' ) === 0 ) {
					$allowed = true;
					break;
				}
			}

			if ( ! $allowed ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Save all role permissions to the database.
	 *
	 * Validates and sanitizes all entries. Always ensures administrator
	 * has full permissions to prevent lockout.
	 *
	 * @param array $permissions Array of permission entries to save.
	 *
	 * @return bool True on success.
	 */
	public static function save_all( array $permissions ): bool {
		$valid_operations = array( 'read', 'write', 'delete', 'upload' );
		$sanitized        = array();

		foreach ( $permissions as $entry ) {
			if ( ! isset( $entry['role'], $entry['paths'], $entry['operations'] ) ) {
				continue;
			}

			$sanitized[] = array(
				'role'          => sanitize_key( $entry['role'] ),
				'paths'         => array_values(
					array_unique(
						array_map( 'sanitize_text_field', (array) $entry['paths'] )
					)
				),
				'operations'    => array_values(
					array_intersect( (array) $entry['operations'], $valid_operations )
				),
				'show_hidden'   => (bool) ( $entry['show_hidden'] ?? false ),
				'max_upload_mb' => min( absint( $entry['max_upload_mb'] ?? 10 ), 50 ),
			);
		}

		// Ensure administrator always has full permissions.
		$has_admin = false;
		foreach ( $sanitized as $i => $entry ) {
			if ( 'administrator' === $entry['role'] ) {
				$sanitized[ $i ] = array(
					'role'          => 'administrator',
					'paths'         => array( '' ),
					'operations'    => $valid_operations,
					'show_hidden'   => true,
					'max_upload_mb' => 50,
				);
				$has_admin       = true;
				break;
			}
		}

		if ( ! $has_admin ) {
			$sanitized[] = array(
				'role'          => 'administrator',
				'paths'         => array( '' ),
				'operations'    => $valid_operations,
				'show_hidden'   => true,
				'max_upload_mb' => 50,
			);
		}

		// Grant/revoke SMARTFILES_CAP based on configured roles.
		$configured_roles = array_column( $sanitized, 'role' );
		$all_roles        = wp_roles()->get_names();

		foreach ( array_keys( $all_roles ) as $role_slug ) {
			$role = get_role( $role_slug );
			if ( ! $role ) {
				continue;
			}

			if ( in_array( $role_slug, $configured_roles, true ) ) {
				$role_perms = null;
				foreach ( $sanitized as $entry ) {
					if ( $role_slug === $entry['role'] ) {
						$role_perms = $entry;
						break;
					}
				}
				if ( $role_perms && ! empty( $role_perms['operations'] ) ) {
					$role->add_cap( SMARTFILES_CAP );
				} else {
					$role->remove_cap( SMARTFILES_CAP );
				}
			} elseif ( 'administrator' !== $role_slug ) {
				$role->remove_cap( SMARTFILES_CAP );
			}
		}

		return update_option( 'smartfiles_role_permissions', $sanitized );
	}

	/**
	 * Get all WordPress roles except administrator.
	 *
	 * @return array Array of role entries with 'slug' and 'name' keys.
	 */
	public static function get_wp_roles(): array {
		$names  = wp_roles()->get_names();
		$result = array();

		foreach ( $names as $slug => $name ) {
			if ( 'administrator' === $slug ) {
				continue;
			}
			$result[] = array(
				'slug' => $slug,
				'name' => translate_user_role( $name ),
			);
		}

		return $result;
	}
}
