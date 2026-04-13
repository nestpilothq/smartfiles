<?php
/**
 * NestPilotHq SmartFiles – File Manager
 *
 * @package   SmartFiles
 * @author    NestPilotHq <hello@nestpilothq.com>
 * @copyright 2025 NestPilotHq
 * @license   GPL-2.0+
 * @link      https://github.com/nestpilothq/smartfiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Dismissible admin notice asking users to leave a review on WordPress.org.
 */
class ReviewNotice {

	const META_KEY       = 'smartfiles_review_dismissed';
	const OPTION_INSTALL = 'smartfiles_install_date';
	const DAYS_BEFORE    = 7;
	const REVIEW_URL     = 'https://wordpress.org/support/plugin/smartfiles/reviews/#new-post';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( self::class, 'render' ) );
		add_action( 'admin_init', array( self::class, 'dismiss' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Record install date on first activation.
	 *
	 * @return void
	 */
	public static function record_install_date(): void {
		if ( ! get_option( self::OPTION_INSTALL ) ) {
			update_option( self::OPTION_INSTALL, time() );
		}
	}

	/**
	 * Check whether the notice should be shown.
	 *
	 * @return bool
	 */
	public static function should_show(): bool {
		// Admins only.
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Only on the SmartFiles admin page.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page check, no state change.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'smartfiles-manager' !== $page ) {
			return false;
		}

		// Debug bypass: define SMARTFILES_FORCE_REVIEW_NOTICE in wp-config.php
		// to skip the dismissal + 7-day checks. Useful for QA / screenshots.
		if ( defined( 'SMARTFILES_FORCE_REVIEW_NOTICE' ) && SMARTFILES_FORCE_REVIEW_NOTICE ) {
			return true;
		}

		// Already dismissed by this user.
		if ( get_user_meta( get_current_user_id(), self::META_KEY, true ) ) {
			return false;
		}

		// Check install date — wait DAYS_BEFORE days.
		$install_date = (int) get_option( self::OPTION_INSTALL, 0 );
		if ( ! $install_date ) {
			return false;
		}
		$days_active = ( time() - $install_date ) / DAY_IN_SECONDS;
		if ( $days_active < self::DAYS_BEFORE ) {
			return false;
		}

		return true;
	}

	/**
	 * Render the admin notice.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! self::should_show() ) {
			return;
		}

		$dismiss_url = wp_nonce_url(
			add_query_arg( 'smartfiles_dismiss_review', '1' ),
			'smartfiles_dismiss_review'
		);
		$days = (int) floor(
			( time() - (int) get_option( self::OPTION_INSTALL, time() ) ) / DAY_IN_SECONDS
		);
		?>
		<style>
			.sf-review-notice {
				display: flex;
				align-items: stretch;
				border-left: 4px solid #2563EB !important;
				padding: 0 !important;
				overflow: hidden;
				margin: 15px 15px 15px 0 !important;
				border-radius: 8px;
				box-shadow: 0 1px 4px rgba(0,0,0,0.08);
			}
			.sf-review-notice .sf-rn-icon {
				background: #2563EB;
				padding: 18px 22px;
				display: flex;
				align-items: center;
				justify-content: center;
				flex-shrink: 0;
			}
			.sf-review-notice .sf-rn-body {
				padding: 14px 20px;
				flex: 1;
			}
			.sf-review-notice .sf-rn-title {
				margin: 0 0 5px;
				font-size: 14px;
				font-weight: 600;
			}
			.sf-review-notice .sf-rn-text {
				margin: 0;
				font-size: 13px;
				line-height: 1.6;
				opacity: 0.8;
			}
			.sf-review-notice .sf-rn-actions {
				margin-top: 12px;
				display: flex;
				gap: 10px;
				align-items: center;
				flex-wrap: wrap;
			}
			.sf-review-notice .sf-rn-btn-primary {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				background: #2563EB;
				color: #fff !important;
				padding: 7px 18px;
				border-radius: 6px;
				font-size: 13px;
				font-weight: 600;
				text-decoration: none !important;
				border: none;
				cursor: pointer;
				transition: background 0.15s;
			}
			.sf-review-notice .sf-rn-btn-primary:hover {
				background: #1d4ed8;
				color: #fff !important;
			}
			.sf-review-notice .sf-rn-btn-muted {
				display: inline-flex;
				align-items: center;
				color: inherit !important;
				opacity: 0.5;
				font-size: 12px;
				text-decoration: none !important;
				padding: 7px 10px;
				border-radius: 6px;
				transition: opacity 0.15s;
			}
			.sf-review-notice .sf-rn-btn-muted:hover {
				opacity: 0.8;
				text-decoration: none !important;
			}
			.sf-review-notice .sf-rn-stars {
				color: #FBBF24;
				letter-spacing: 1px;
			}
			.sf-review-notice .sf-rn-dismiss {
				padding: 12px 16px;
				display: flex;
				align-items: flex-start;
			}
			.sf-review-notice .sf-rn-dismiss a {
				opacity: 0.3;
				font-size: 18px;
				line-height: 1;
				text-decoration: none !important;
				color: inherit !important;
				padding: 4px;
				display: block;
				transition: opacity 0.15s;
			}
			.sf-review-notice .sf-rn-dismiss a:hover {
				opacity: 0.7;
			}

			#wpwrap.sf-dark {
			    .sf-review-notice {
					background: var(--sf-bg-primary);
                    border-color: var(--sf-border-primary);
                    box-shadow: var(--sf-shadow-sm);
				}
			}
		</style>

		<div class="notice sf-review-notice">

			<div class="sf-rn-icon">
				<svg width="26" height="26" viewBox="0 0 24 24" fill="none"
					stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
					<path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
					<line x1="12" y1="11" x2="12" y2="17"/>
					<polyline points="9 14 12 11 15 14"/>
				</svg>
			</div>

			<div class="sf-rn-body">
				<p class="sf-rn-title">
					<?php esc_html_e( 'Enjoying SmartFiles?', 'smartfiles-manager' ); ?>
				</p>
				<p class="sf-rn-text">
					<?php if ( $days >= 1 ) : ?>
						<?php printf(
							/* translators: %d: number of days active */
							esc_html__( 'You\'ve been using SmartFiles for %d days — thank you! If it\'s been helpful, a quick review makes a huge difference.', 'smartfiles-manager' ),
							$days
						); ?>
					<?php else : ?>
						<?php esc_html_e( 'Thanks for installing SmartFiles! If you find it helpful, a quick review makes a huge difference.', 'smartfiles-manager' ); ?>
					<?php endif; ?>
				</p>

				<div class="sf-rn-actions">
					<a href="<?php echo esc_url( self::REVIEW_URL ); ?>"
						target="_blank" rel="noopener noreferrer"
						class="sf-rn-btn-primary">
						<span class="sf-rn-stars">★★★★★</span>
						<?php esc_html_e( 'Leave a Review', 'smartfiles-manager' ); ?>
					</a>

					<a href="<?php echo esc_url( $dismiss_url ); ?>" class="sf-rn-btn-muted">
						<?php /* translators: checkmark indicates user already left a review */
						esc_html_e( 'Already did ✓', 'smartfiles-manager' ); ?>
					</a>

					<a href="<?php echo esc_url( $dismiss_url ); ?>" class="sf-rn-btn-muted">
						<?php esc_html_e( 'Maybe later', 'smartfiles-manager' ); ?>
					</a>
				</div>
			</div>

			<div class="sf-rn-dismiss">
				<a href="<?php echo esc_url( $dismiss_url ); ?>"
					title="<?php esc_attr_e( 'Dismiss', 'smartfiles-manager' ); ?>">
					&#x2715;
				</a>
			</div>

		</div>
		<?php
	}

	/**
	 * Handle dismiss action.
	 * Stores dismissal in user meta so it is per-user.
	 *
	 * @return void
	 */
	public static function dismiss(): void {
		if ( ! isset( $_GET['smartfiles_dismiss_review'] ) ) {
			return;
		}
		if ( ! isset( $_GET['_wpnonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ),
			'smartfiles_dismiss_review'
		) ) {
			return;
		}

		update_user_meta(
			get_current_user_id(),
			self::META_KEY,
			true
		);

		// Redirect back cleanly — remove our query args from the URL.
		wp_safe_redirect( remove_query_arg( array( 'smartfiles_dismiss_review', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Enqueue a tiny inline script to handle the X button via AJAX
	 * so the page does not reload when dismissing.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( ! self::should_show() ) {
			return;
		}

		wp_add_inline_script(
			'jquery',
			"jQuery(function($) {
				$(document).on('click', '.smartfiles-review-notice a[href*=\"smartfiles_dismiss_review\"]', function(e) {
					var href = $(this).attr('href');
					if (href && href.indexOf('smartfiles_dismiss_review') !== -1) {
						// Let the normal redirect handle it — no need for AJAX.
						// The redirect preserves current page context.
					}
				});
			});"
		);
	}
}
