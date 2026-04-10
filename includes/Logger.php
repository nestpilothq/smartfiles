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
 * Logger class file.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles audit logging of file manager actions.
 */
class Logger {

	/**
	 * Record an action in the audit log table.
	 *
	 * Stores only relative paths (never absolute server paths) and
	 * silently fails on DB errors to avoid leaking internal details.
	 *
	 * @param string $action    The action performed (e.g. 'upload', 'delete', 'rename').
	 * @param string $file_path The absolute file path involved in the action.
	 * @param array  $extra     Optional associative array of additional context data.
	 *
	 * @return void
	 */
	public static function log( string $action, string $file_path, array $extra = array() ): void {
		// Bust analytics cache for write operations.
		$write_actions = array( 'upload', 'delete', 'rename', 'move', 'copy', 'create_directory', 'extract', 'compress' );
		if ( in_array( $action, $write_actions, true ) ) {
			Analytics::bust_cache();
		}

		// Respect the audit log toggle — bail early if logging is disabled.
		if ( ! get_option( 'smartfiles_enable_audit_log', true ) ) {
			return;
		}

		global $wpdb;

		$user_id = get_current_user_id();

		// Determine client IP — check proxy header first, then fall back to REMOTE_ADDR.
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// X-Forwarded-For may contain a comma-separated list; take the first (client) IP.
			$forwarded = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip        = trim( $forwarded[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		// Validate that we have a real IP address, not a spoofed string.
		$ip = filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';

		// Strip the allowed root from the path — never store absolute server paths in the DB.
		$relative_path = ltrim( substr( $file_path, strlen( Security::get_allowed_root() ) ), '/' );

		$wpdb->insert(
			$wpdb->prefix . SMARTFILES_LOG_TABLE,
			array(
				'user_id'    => $user_id,
				'action'     => sanitize_text_field( $action ),
				'file_path'  => $relative_path,
				'extra'      => wp_json_encode( $extra ),
				'ip_address' => $ip,
				'created_at' => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		// Log DB errors internally but never expose them to the client.
		if ( $wpdb->last_error ) {
			error_log( 'SmartFiles Logger DB error: ' . $wpdb->last_error );
		}
	}

	/**
	 * Retrieve audit log entries with optional filtering and pagination.
	 *
	 * @param array $args {
	 *     Optional. Query arguments.
	 *
	 *     @type int    $per_page  Number of results per page. Default 50.
	 *     @type int    $page      Page number (1-based). Default 1.
	 *     @type string $action    Filter by action type.
	 *     @type int    $user_id   Filter by user ID.
	 *     @type string $date_from Filter entries on or after this date (Y-m-d).
	 *     @type string $date_to   Filter entries on or before this date (Y-m-d).
	 * }
	 *
	 * @return array Array of log row objects.
	 */
	public static function get_logs( array $args = array() ): array {
		global $wpdb;

		$defaults = array(
			'per_page'  => 50,
			'page'      => 1,
			'action'    => '',
			'user_id'   => 0,
			'date_from' => '',
			'date_to'   => '',
		);

		$args  = wp_parse_args( $args, $defaults );
		$table = $wpdb->prefix . SMARTFILES_LOG_TABLE;

		$where  = array();
		$values = array();

		if ( ! empty( $args['action'] ) ) {
			$where[]  = 'action = %s';
			$values[] = sanitize_text_field( $args['action'] );
		}

		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$values[] = absint( $args['user_id'] );
		}

		if ( ! empty( $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$values[] = sanitize_text_field( $args['date_from'] ) . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$values[] = sanitize_text_field( $args['date_to'] ) . ' 23:59:59';
		}

		$where_clause = '';
		if ( ! empty( $where ) ) {
			$where_clause = 'WHERE ' . implode( ' AND ', $where );
		}

		$per_page = absint( $args['per_page'] );
		$offset   = ( absint( $args['page'] ) - 1 ) * $per_page;

		$sql      = "SELECT * FROM {$table} {$where_clause} ORDER BY created_at DESC LIMIT %d OFFSET %d";
		$values[] = $per_page;
		$values[] = $offset;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- query is built with placeholders above
		return $wpdb->get_results( $wpdb->prepare( $sql, $values ) );
	}

	/**
	 * Delete audit log entries older than the configured retention period.
	 *
	 * Intended to run on a daily cron schedule (smartfiles_purge_logs).
	 *
	 * @return void
	 */
	public static function purge_old_logs(): void {
		global $wpdb;

		$days  = absint( get_option( 'smartfiles_audit_log_retention', 30 ) );
		$table = $wpdb->prefix . SMARTFILES_LOG_TABLE;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is safely built from $wpdb->prefix and a constant.
				$days
			)
		);
	}
}
