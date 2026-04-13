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
 * Analytics — storage summary and statistics.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides storage analytics for the managed file root.
 */
class Analytics {

	/**
	 * Maximum number of files to scan before bailing out.
	 *
	 * @var int
	 */
	private const FILE_CAP = 100000;

	/**
	 * Transient key used to cache the analytics result.
	 *
	 * @var string
	 */
	private const CACHE_KEY = 'smartfiles_analytics';

	/**
	 * Cache lifetime in seconds (5 minutes).
	 *
	 * @var int
	 */
	private const CACHE_TTL = 300;

	/**
	 * Directories to skip during recursive scan.
	 *
	 * @var string[]
	 */
	private const SKIP_DIRS = array( '.git', 'vendor', 'node_modules', '.svn' );

	/**
	 * Generate a full storage summary for the managed root directory.
	 *
	 * Results are cached via a WordPress transient for 5 minutes.
	 *
	 * @param string $root Optional absolute path to scan. Defaults to the allowed root.
	 *
	 * @return array{
	 *     total_size: int,
	 *     total_size_human: string,
	 *     total_files: int,
	 *     total_dirs: int,
	 *     disk_free: int,
	 *     disk_free_human: string,
	 *     disk_total: int,
	 *     disk_total_human: string,
	 *     disk_used_percent: float,
	 *     managed_percent: float,
	 *     by_extension: array,
	 *     categories: array,
	 *     largest_files: array,
	 *     newest_files: array,
	 *     timed_out: bool,
	 *     scanned_at: string
	 * }
	 *
	 * @throws \Exception With code 403 if the user lacks read permission.
	 */
	public static function get_storage_summary( string $root = '' ): array {
		if ( '' === $root ) {
			$root = Security::get_allowed_root();
		}

		Security::validate_path( $root );

		if ( ! Permissions::can( 'read', $root ) ) {
			throw new \Exception( 'Permission denied', 403 );
		}

		$cached = get_transient( self::CACHE_KEY );
		if ( $cached ) {
			return $cached;
		}

		$total_size  = 0;
		$total_files = 0;
		$total_dirs  = 0;
		$timed_out   = false;

		$by_extension  = array();
		$largest_files = array();
		$newest_files  = array();

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $root, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $item ) {
			// Enforce file cap.
			if ( ( $total_files + $total_dirs ) >= self::FILE_CAP ) {
				$timed_out = true;
				break;
			}

			$pathname = $item->getPathname();

			// Skip excluded directories.
			foreach ( self::SKIP_DIRS as $skip ) {
				if ( false !== strpos( $pathname, DIRECTORY_SEPARATOR . $skip . DIRECTORY_SEPARATOR )
					|| ( false !== strpos( $pathname, DIRECTORY_SEPARATOR . $skip ) && substr( $pathname, -strlen( $skip ) ) === $skip )
				) {
					continue 2;
				}
			}

			if ( $item->isDir() ) {
				++$total_dirs;
				continue;
			}

			if ( ! $item->isFile() ) {
				continue;
			}

			++$total_files;

			$size  = $item->getSize();
			$mtime = $item->getMTime();
			$ext   = strtolower( pathinfo( $pathname, PATHINFO_EXTENSION ) );

			$total_size += $size;

			// Group by extension.
			if ( '' !== $ext ) {
				if ( ! isset( $by_extension[ $ext ] ) ) {
					$by_extension[ $ext ] = array(
						'count' => 0,
						'size'  => 0,
					);
				}
				++$by_extension[ $ext ]['count'];
				$by_extension[ $ext ]['size'] += $size;
			}

			$relative = ltrim( substr( $pathname, strlen( $root ) ), DIRECTORY_SEPARATOR );

			$entry = array(
				'name'       => $item->getFilename(),
				'relative'   => $relative,
				'size'       => $size,
				'size_human' => size_format( $size ),
				'extension'  => $ext,
				'modified'   => $mtime,
			);

			// Track top 10 largest files.
			$largest_files[] = $entry;
			usort(
				$largest_files,
				function ( $a, $b ) {
					return $b['size'] <=> $a['size'];
				}
			);
			$largest_files = array_slice( $largest_files, 0, 10 );

			// Track top 10 newest files.
			$newest_files[] = $entry;
			usort(
				$newest_files,
				function ( $a, $b ) {
					return $b['modified'] <=> $a['modified'];
				}
			);
			$newest_files = array_slice( $newest_files, 0, 10 );
		}

		// Build category summary.
		$category_map = array(
			'Images'    => SMARTFILES_EXT_IMAGES,
			'Documents' => SMARTFILES_EXT_DOCS,
			'Code'      => SMARTFILES_EXT_CODE,
			'Archives'  => SMARTFILES_EXT_ARCHIVES,
		);

		$categories  = array();
		$categorized = array();

		foreach ( $category_map as $label => $extensions ) {
			$categories[ $label ] = array(
				'size'  => 0,
				'count' => 0,
			);
			foreach ( $extensions as $ext ) {
				if ( isset( $by_extension[ $ext ] ) ) {
					$categories[ $label ]['size']  += $by_extension[ $ext ]['size'];
					$categories[ $label ]['count'] += $by_extension[ $ext ]['count'];
					$categorized[]                  = $ext;
				}
			}
		}

		// "Other" category — everything not in the known groups.
		$categories['Other'] = array(
			'size'  => 0,
			'count' => 0,
		);
		foreach ( $by_extension as $ext => $data ) {
			if ( ! in_array( $ext, $categorized, true ) ) {
				$categories['Other']['size']  += $data['size'];
				$categories['Other']['count'] += $data['count'];
			}
		}

		// Disk information.
		$allowed_root = Security::get_allowed_root();
		$disk_free    = @disk_free_space( $allowed_root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$disk_free    = ! empty( $disk_free ) ? $disk_free : 0;
		$disk_total   = @disk_total_space( $allowed_root ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$disk_total   = ! empty( $disk_total ) ? $disk_total : 0;

		$disk_used_percent = $disk_total > 0
			? round( ( ( $disk_total - $disk_free ) / $disk_total ) * 100, 2 )
			: 0.0;

		$managed_percent = $disk_total > 0
			? round( ( $total_size / $disk_total ) * 100, 2 )
			: 0.0;

		$result = array(
			'total_size'        => $total_size,
			'total_size_human'  => size_format( $total_size ),
			'total_files'       => $total_files,
			'total_dirs'        => $total_dirs,
			'disk_free'         => $disk_free,
			'disk_free_human'   => size_format( $disk_free ),
			'disk_total'        => $disk_total,
			'disk_total_human'  => size_format( $disk_total ),
			'disk_used_percent' => $disk_used_percent,
			'managed_percent'   => $managed_percent,
			'by_extension'      => $by_extension,
			'categories'        => $categories,
			'largest_files'     => $largest_files,
			'newest_files'      => $newest_files,
			'timed_out'         => $timed_out,
			'scanned_at'        => current_time( 'mysql' ),
		);

		set_transient( self::CACHE_KEY, $result, self::CACHE_TTL );

		return $result;
	}

	/**
	 * Clear the cached analytics data.
	 *
	 * @return void
	 */
	public static function bust_cache(): void {
		delete_transient( self::CACHE_KEY );
	}
}
