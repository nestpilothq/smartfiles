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
 * Admin — registers menus, enqueues assets, and renders the admin page.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles WordPress admin integration for SmartFiles.
 */
class Admin {

	/**
	 * Initialize the admin menu.
	 *
	 * @return void
	 */
	public static function init() {
		add_menu_page(
			__( 'Smart Files', 'smartfiles-manager' ),
			__( 'Smart Files', 'smartfiles-manager' ),
			SMARTFILES_CAP_SETTINGS,
			'smartfiles-manager',
			array( self::class, 'render_page' ),
			'dashicons-portfolio',
			65.1
		);

		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		add_action( 'admin_bar_menu', array( self::class, 'add_admin_bar_node' ), 100 );
	}

	/**
	 * Enqueue plugin assets on the SmartFiles admin page only.
	 *
	 * @param string $hook The current admin page hook suffix.
	 *
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( strpos( $hook, 'smartfiles' ) === false ) {
			return;
		}

		wp_enqueue_script(
			'smartfiles-app',
			SMARTFILES_URL . 'assets/js/smartfiles.min.js',
			array( 'react', 'react-dom' ),
			SMARTFILES_VERSION,
			true
		);

		wp_enqueue_style(
			'smartfiles-css',
			SMARTFILES_URL . 'assets/css/smartfiles.min.css',
			array(),
			SMARTFILES_VERSION
		);

		$current_user = wp_get_current_user();

		wp_localize_script(
			'smartfiles-app',
			'smartfilesData',
			array(
				'restUrl'      => esc_url_raw( rest_url( 'smartfiles/v1/' ) ),
				'nonce'        => wp_create_nonce( 'wp_rest' ),
				'currentUser'  => array(
					'id'    => $current_user->ID,
					'roles' => $current_user->roles,
				),
				'pluginUrl'    => SMARTFILES_URL,
				'version'      => SMARTFILES_VERSION,
				'aiEnabled'    => AIAssistant::is_enabled(),
				'archiveAvail' => Archiver::check_available() && (bool) get_option( 'smartfiles_enable_archive', true ),
				'maxUploadMb'  => round( SMARTFILES_MAX_UPLOAD_BYTES / 1048576 ),
				'debug'        => defined( 'WP_DEBUG' ) && WP_DEBUG, // @phpstan-ignore booleanAnd.rightAlwaysTrue
			)
		);
	}

	/**
	 * Add a SmartFiles node to the WordPress admin bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar instance.
	 *
	 * @return void
	 */
	public static function add_admin_bar_node( \WP_Admin_Bar $wp_admin_bar ): void {
		if ( ! current_user_can( SMARTFILES_CAP ) || ! is_admin() ) {
			return;
		}

		$wp_admin_bar->add_node(
			array(
				'id'    => 'smartfiles-bar',
				'title' => '📁 SmartFiles',
				'href'  => admin_url( 'admin.php?page=smartfiles-manager' ),
			)
		);
	}

	/**
	 * Render the main admin page.
	 *
	 * @return void
	 */
	public static function render_page() {
		include SMARTFILES_DIR . 'templates/admin-page.php';
	}
}
