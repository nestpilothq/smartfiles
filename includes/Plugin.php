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
 * Main Plugin bootstrap file.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Main Plugin class responsible for bootstrapping the SmartFiles plugin.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Plugin constructor.
	 */
	private function __construct() {
		require_once SMARTFILES_DIR . 'config/constants.php';
		$this->maybe_grant_caps();
		$this->init_hooks();
	}

	/**
	 * Grant the custom capability to allowed roles if not yet done.
	 *
	 * Handles existing installs that activated before the cap was added.
	 *
	 * @return void
	 */
	private function maybe_grant_caps(): void {
		if ( get_option( 'smartfiles_caps_installed' ) ) {
			return;
		}

		$allowed_roles = get_option( SMARTFILES_OPTION_PREFIX . 'allowed_roles', array( 'administrator' ) );
		foreach ( $allowed_roles as $role_slug ) {
			$role = get_role( $role_slug );
			if ( $role ) {
				$role->add_cap( SMARTFILES_CAP );
			}
		}

		update_option( 'smartfiles_caps_installed', '1' );
	}

	/**
	 * Initialize WordPress hooks.
	 *
	 * @return void
	 */
	private function init_hooks() {
		// Load text domain for translations.
		add_action( 'init', array( self::class, 'load_textdomain' ) );

		add_action( 'init', array( Permissions::class, 'register_capability' ) );
		add_action( 'admin_menu', array( Admin::class, 'init' ) );
		add_action( 'rest_api_init', array( Ajax::class, 'register' ) );

		// Dismissible review request notice.
		// Also record install date here so existing installs (upgraded without
		// a fresh activation) start the 7-day clock from first load.
		ReviewNotice::record_install_date();
		ReviewNotice::init();

		// Schedule daily log purge if not already registered.
		if ( ! wp_next_scheduled( 'smartfiles_purge_logs' ) ) {
			wp_schedule_event( time(), 'daily', 'smartfiles_purge_logs' );
		}
		add_action( 'smartfiles_purge_logs', array( Logger::class, 'purge_old_logs' ) );

		// Settings link on plugins page.
		add_filter( 'plugin_action_links_' . SMARTFILES_BASENAME, array( self::class, 'plugin_action_links' ) );

		// Body class for SmartFiles admin page.
		add_filter( 'admin_body_class', array( self::class, 'admin_body_class' ) );

		// Cache busting on plugin update.
		add_action( 'upgrader_process_complete', array( self::class, 'on_plugin_update' ), 10, 2 );
	}

	/**
	 * Load plugin text domain for translations.
	 *
	 * @return void
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain(
			'smartfiles-manager',
			false,
			dirname( SMARTFILES_BASENAME ) . '/languages/'
		);
	}

	/**
	 * Add Settings link on the plugins page.
	 *
	 * @param array $links Plugin action links.
	 *
	 * @return array Modified links.
	 */
	public static function plugin_action_links( array $links ): array {
		$settings_url  = admin_url( 'admin.php?page=smartfiles-manager' );
		$settings_link = '<a href="' . esc_url( $settings_url ) . '">Settings</a>';
		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Add body class to the SmartFiles admin page.
	 *
	 * @param string $classes Current body classes.
	 *
	 * @return string Modified classes.
	 */
	public static function admin_body_class( string $classes ): string {
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, 'smartfiles' ) ) {
			$classes .= ' smartfiles-admin-page';
		}

		return $classes;
	}

	/**
	 * Bust caches when the plugin is updated.
	 *
	 * @param object $upgrader Upgrader instance.
	 * @param array  $options  Update options.
	 *
	 * @return void
	 */
	public static function on_plugin_update( $upgrader, array $options ): void {
		if (
			isset( $options['action'], $options['type'] ) &&
			'update' === $options['action'] &&
			'plugin' === $options['type'] &&
			in_array( SMARTFILES_BASENAME, $options['plugins'] ?? array(), true )
		) {
			Analytics::bust_cache();
			delete_option( 'smartfiles_db_version' );
		}
	}

	/**
	 * Plugin activation callback.
	 *
	 * @return void
	 */
	public static function activate() {
		global $wp_version;

		// Record install date on first activation for the review notice.
		ReviewNotice::record_install_date();

		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( SMARTFILES_BASENAME );
			wp_die(
				esc_html__( 'SmartFiles requires PHP 7.4 or higher.', 'smartfiles-manager' ),
				'Plugin Activation Error',
				array( 'back_link' => true )
			);
		}

		if ( version_compare( $wp_version, '5.8', '<' ) ) {
			deactivate_plugins( SMARTFILES_BASENAME );
			wp_die(
				esc_html__( 'SmartFiles requires WordPress 5.8 or higher.', 'smartfiles-manager' ),
				'Plugin Activation Error',
				array( 'back_link' => true )
			);
		}

		// Load constants if not yet defined (e.g. during direct activation).
		if ( ! defined( 'SMARTFILES_DB_VERSION' ) ) {
			require_once SMARTFILES_DIR . 'config/constants.php';
		}

		// Seed default options — add_option() is safe on re-activation
		// because it will not overwrite existing values.
		$defaults = include SMARTFILES_DIR . 'config/defaults.php';
		foreach ( $defaults as $key => $value ) {
			add_option( SMARTFILES_OPTION_PREFIX . $key, $value );
		}

		// Create / update the audit log table via dbDelta.
		global $wpdb;
		$table_name      = $wpdb->prefix . SMARTFILES_LOG_TABLE;
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
            id          BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id     BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            action      VARCHAR(50)  NOT NULL,
            file_path   TEXT         NOT NULL,
            extra       LONGTEXT     DEFAULT NULL,
            ip_address  VARCHAR(45)  DEFAULT NULL,
            created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_id  (user_id),
            KEY action   (action),
            KEY created_at (created_at)
        ) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );

		// Grant the custom manage_files capability to allowed roles.
		$allowed_roles = get_option( SMARTFILES_OPTION_PREFIX . 'allowed_roles', $defaults['allowed_roles'] ?? array( 'administrator' ) );
		foreach ( $allowed_roles as $role_slug ) {
			$role = get_role( $role_slug );
			if ( $role ) {
				$role->add_cap( SMARTFILES_CAP );
			}
		}

		update_option( 'smartfiles_db_version', SMARTFILES_DB_VERSION );
	}

	/**
	 * Plugin deactivation callback.
	 *
	 * @return void
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Plugin uninstall callback.
	 *
	 * @return void
	 */
	public static function uninstall() {
		global $wpdb;

		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				'smartfiles_%'
			)
		);
	}
}
