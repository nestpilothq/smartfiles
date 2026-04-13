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

return [
    'version'              => SMARTFILES_VERSION,
    'root_directory'       => '',                    // relative to ABSPATH — empty = WP root
    'allowed_roles'        => [ 'administrator' ],
    'show_hidden_files'    => false,
    'show_sensitive_files'  => false,
    'max_upload_size'      => SMARTFILES_MAX_UPLOAD_BYTES,
    'allowed_extensions'   => SMARTFILES_EXT_SAFE,
    'enable_archive'       => true,
    'allow_zip_upload'     => true,
    'enable_search'        => true,
    'enable_audit_log'     => true,
    'audit_log_retention'  => 30,                  // days to keep log entries
    'thumbnail_size'       => 'thumbnail',
    'items_per_page'       => 50,
];
