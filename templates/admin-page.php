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

if ( ! defined( 'ABSPATH' ) ) exit;

$saved_theme = get_option( 'smartfiles_theme', 'system' );
$safe_theme  = in_array( $saved_theme, [ 'light', 'dark', 'system' ], true )
               ? $saved_theme : 'system';
?>
<div id="smartfiles-wrap">
  <div id="smartfiles-root"></div>
</div>
<!-- Theme class is applied to #smartfiles-wrap by the script below -->

<style>
  /* Let SmartFiles fill the content area beside the WP sidebar */
  #wpbody-content { padding-bottom: 0 !important; }
  /* Hide native WP admin notices on the SmartFiles page so the React app
     gets a clean canvas — but keep our own review notice visible. */
  #wpbody-content > .notice:not(.sf-review-notice),
  #wpbody-content > .update-nag,
  #wpbody-content > .updated:not(.sf-review-notice),
  #wpbody-content > .error { display: none !important; }
  #wpfooter { display: none !important; }
  .smartfiles-admin-page {

  }

  #smartfiles-wrap {
    position: relative;
    margin: -10px -20px 0 -20px;
    padding: 30px 15px;
    width: calc(100% + 40px);
    background: #f9fafb;
  }
  #smartfiles-root {
    width: 100%;
    height: calc(100vh - 32px);
    overflow: hidden;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto,
                 Oxygen, Ubuntu, Cantarell, sans-serif;
  }
  @media screen and (max-width: 782px) {
    #smartfiles-root { height: calc(100vh - 46px); }
  }
  #smartfiles-root, #smartfiles-root *, #smartfiles-root *::before, #smartfiles-root *::after {
    box-sizing: border-box;
  }
  #smartfiles-root .sf-shell {
    height: 100%;
    display: flex;
    flex-direction: column;
  }
</style>

<?php
// Output is inside a <script> tag — wp_json_encode handles escaping for JSON context.
// This is the correct escaping method for inline JS data per WP coding standards.
?>
<script>
  (function() {
    var saved = <?php echo wp_json_encode( $safe_theme ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode is safe for JSON in script context. ?>;
    var wrap  = document.getElementById('smartfiles-wrap');
    var root  = document.getElementById('smartfiles-root');
    var wpwrap  = document.getElementById('wpwrap');
    if (!wrap || !root ||!wpwrap) return;

    function applyTheme(theme) {
      if (theme === 'dark') {
        wrap.classList.add('sf-dark');
        root.classList.add('sf-dark');
        wpwrap.classList.add('sf-dark');
      } else if (theme === 'light') {
        wrap.classList.remove('sf-dark');
        root.classList.remove('sf-dark');
        wpwrap.classList.remove('sf-dark');
      } else {
        var prefersDark = window.matchMedia &&
                          window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (prefersDark) {
          wrap.classList.add('sf-dark');
          root.classList.add('sf-dark');
          wpwrap.classList.add('sf-dark');
        } else {
          wrap.classList.remove('sf-dark');
          root.classList.remove('sf-dark');
          wpwrap.classList.remove('sf-dark');
        }
      }
    }

    applyTheme(saved);

    if (saved === 'system' && window.matchMedia) {
      window.matchMedia('(prefers-color-scheme: dark)')
        .addEventListener('change', function() { applyTheme('system'); });
    }

    window.__sfApplyTheme = applyTheme;
    window.__sfInitialTheme = saved;
  })();
</script>
