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

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin version & identity — SMARTFILES_VERSION is defined in the main plugin file,
// so we guard here to avoid redeclaration on activation.
if ( ! defined( 'SMARTFILES_VERSION' ) ) {
    define( 'SMARTFILES_VERSION', '1.0.0' );
}
define( 'SMARTFILES_DB_VERSION',         '1.0.0' );
define( 'SMARTFILES_OPTION_PREFIX',      'smartfiles_' );
define( 'SMARTFILES_NONCE_PREFIX',       'smartfiles_' );
define( 'SMARTFILES_REST_NAMESPACE',     'smartfiles/v1' );
define( 'SMARTFILES_LOG_TABLE',          'smartfiles_log' );

// Upload limits
define( 'SMARTFILES_MAX_UPLOAD_BYTES',   52428800 ); // 50 MB
define( 'SMARTFILES_CHUNK_SIZE',         2097152  ); // 2 MB per chunk

// Allowed file extensions — grouped for clarity
define( 'SMARTFILES_EXT_IMAGES',   [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico' ] );
define( 'SMARTFILES_EXT_DOCS',     [ 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'md', 'rtf', 'csv' ] );
define( 'SMARTFILES_EXT_CODE',     [ 'json', 'xml', 'html', 'css', 'js', 'ts', 'php', 'py', 'sh', 'yaml', 'yml', 'env' ] );
define( 'SMARTFILES_EXT_ARCHIVES', [ 'zip', 'tar', 'gz', 'rar' ] );
define( 'SMARTFILES_EXT_ALL', array_merge(
    SMARTFILES_EXT_IMAGES,
    SMARTFILES_EXT_DOCS,
    SMARTFILES_EXT_CODE,
    SMARTFILES_EXT_ARCHIVES
) );

// Dangerous extensions — always blocked regardless of settings
define( 'SMARTFILES_EXT_BLOCKED', [
    'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'phar',
    'exe', 'bat', 'cmd', 'sh', 'pl', 'py', 'rb', 'cgi',
    'htaccess', 'htpasswd',
] );

// Re-filter ALL list to ensure blocked extensions are never in the allowed set
define( 'SMARTFILES_EXT_SAFE', array_values( array_diff( SMARTFILES_EXT_ALL, SMARTFILES_EXT_BLOCKED ) ) );

// Sensitive files — hidden by default unless "Show sensitive files" is enabled
define( 'SMARTFILES_SENSITIVE_FILES', [
    '.htaccess',
    '.htpasswd',
    'wp-config.php',
    'wp-config-sample.php',
    '.env',
    '.env.local',
    '.env.production',
    '.env.staging',
    'php.ini',
    '.user.ini',
    'error_log',
    'debug.log',
    '.git',
    '.gitignore',
    '.svn',
    'license.txt',
    'readme.html',
    'xmlrpc.php',
] );

// Sensitive directories — entire directories hidden by default
define( 'SMARTFILES_SENSITIVE_DIRS', [
    '.git',
    '.svn',
    '.well-known',
] );

// Capability
define( 'SMARTFILES_CAP',          'manage_files' );    // custom capability
define( 'SMARTFILES_CAP_SETTINGS', 'manage_options' );  // settings page
