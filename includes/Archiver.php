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
 * Archiver class file.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles ZIP archive creation and extraction.
 *
 * All methods are static and require the PHP zip extension (ZipArchive).
 *
 * @since 1.0.0
 */
class Archiver {

	/**
	 * Maximum number of files allowed inside an archive.
	 *
	 * @var int
	 */
	const MAX_FILES = 10000;

	/**
	 * Maximum total uncompressed size in bytes (500 MB).
	 *
	 * @var int
	 */
	const MAX_SIZE = 524288000;

	/**
	 * Compress files and directories into a ZIP archive.
	 *
	 * @param array  $paths           List of absolute file/directory paths to compress.
	 * @param string $destination_dir Directory where the archive will be created.
	 * @param string $archive_name    Optional archive filename. Auto-generated when empty.
	 *
	 * @return array File info array for the created archive via FileSystem::get_file_info().
	 *
	 * @throws \Exception When ZipArchive is unavailable, no valid paths remain,
	 *                    file/size limits are exceeded, or the archive cannot be created.
	 */
	public static function compress( array $paths, string $destination_dir, string $archive_name = '' ): array {
		self::require_zip_extension();

		$destination_dir = Security::validate_path( $destination_dir );

		if ( ! is_dir( $destination_dir ) || ! wp_is_writable( $destination_dir ) ) {
			throw new \Exception( 'Destination directory is not writable', 400 );
		}

		// Validate each path — skip invalid ones silently.
		$valid_paths = array();
		foreach ( $paths as $path ) {
			try {
				$validated = Security::validate_path( $path );
				if ( file_exists( $validated ) ) {
					$valid_paths[] = $validated;
				}
			} catch ( \Exception $e ) {
				error_log( 'SmartFiles Archiver: skipping invalid path — ' . $path . ' — ' . $e->getMessage() );
			}
		}

		if ( empty( $valid_paths ) ) {
			throw new \Exception( 'No valid paths to compress', 400 );
		}

		// Generate or sanitize archive name.
		if ( empty( $archive_name ) ) {
			$archive_name = 'archive_' . date( 'Y-m-d_His' ) . '.zip';
		}

		if ( '.zip' !== strtolower( substr( $archive_name, -4 ) ) ) {
			$archive_name .= '.zip';
		}

		$archive_name = sanitize_file_name( $archive_name );

		// Handle filename collision.
		$destination_path = trailingslashit( $destination_dir ) . $archive_name;
		$destination_path = self::unique_filepath( $destination_path );

		// Gather all files and calculate total size.
		$file_entries = array(); // [ absolute_path => relative_path_in_zip ]
		$total_size   = 0;

		foreach ( $valid_paths as $path ) {
			if ( is_file( $path ) ) {
				$file_entries[ $path ] = basename( $path );
				$total_size           += filesize( $path );
			} elseif ( is_dir( $path ) ) {
				$dir_name = basename( $path );
				$iterator = new \RecursiveIteratorIterator(
					new \RecursiveDirectoryIterator( $path, \RecursiveDirectoryIterator::SKIP_DOTS ),
					\RecursiveIteratorIterator::LEAVES_ONLY
				);

				foreach ( $iterator as $file ) {
					if ( $file->isFile() ) {
						$real                  = $file->getRealPath();
						$relative              = $dir_name . '/' . substr( $real, strlen( $path ) + 1 );
						$file_entries[ $real ] = $relative;
						$total_size           += $file->getSize();
					}
				}
			}
		}

		if ( count( $file_entries ) > self::MAX_FILES ) {
			throw new \Exception(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not rendered output.
				sprintf( 'Archive exceeds the maximum of %s files', number_format_i18n( self::MAX_FILES ) ),
				400
			);
		}

		if ( $total_size > self::MAX_SIZE ) {
			throw new \Exception( 'Total uncompressed size exceeds 500 MB limit', 400 );
		}

		// Create the archive.
		$zip    = new \ZipArchive();
		$result = $zip->open( $destination_path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE );

		if ( true !== $result ) {
			throw new \Exception( 'Failed to create ZIP archive', 500 );
		}

		foreach ( $file_entries as $absolute => $relative ) {
			$zip->addFile( $absolute, $relative );
		}

		$zip->close();

		// Verify the archive was written.
		if ( ! file_exists( $destination_path ) || 0 === filesize( $destination_path ) ) {
			throw new \Exception( 'ZIP archive was not created successfully', 500 );
		}

		Logger::log( 'compress', $destination_path, array( 'files' => count( $valid_paths ) ) );

		return FileSystem::get_file_info( $destination_path );
	}

	/**
	 * Extract a ZIP archive into a directory.
	 *
	 * A subdirectory named after the archive (without .zip) is created inside
	 * $destination_dir. All entries are scanned for security issues before any
	 * extraction takes place.
	 *
	 * @param string $zip_path        Absolute path to the ZIP file.
	 * @param string $destination_dir Directory where the archive contents will be placed.
	 *
	 * @return array File info array for the extraction directory via FileSystem::get_file_info().
	 *
	 * @throws \Exception When ZipArchive is unavailable, paths are invalid,
	 *                    security checks fail, or extraction fails.
	 */
	public static function extract( string $zip_path, string $destination_dir ): array {
		self::require_zip_extension();

		$zip_path        = Security::validate_path( $zip_path );
		$destination_dir = Security::validate_path( $destination_dir );

		if ( ! is_file( $zip_path ) || '.zip' !== strtolower( substr( $zip_path, -4 ) ) ) {
			throw new \Exception( 'Invalid ZIP file path', 400 );
		}

		if ( ! is_dir( $destination_dir ) || ! wp_is_writable( $destination_dir ) ) {
			throw new \Exception( 'Destination directory is not writable', 400 );
		}

		$zip    = new \ZipArchive();
		$result = $zip->open( $zip_path );

		if ( true !== $result ) {
			throw new \Exception( 'Failed to open ZIP archive', 500 );
		}

		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$entry_count = $zip->numFiles;

		if ( 0 === $entry_count ) {
			$zip->close();
			throw new \Exception( 'ZIP archive is empty', 400 );
		}

		if ( $entry_count > self::MAX_FILES ) {
			$zip->close();
			throw new \Exception(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message, not rendered output.
				sprintf( 'Archive exceeds the maximum of %s entries', number_format_i18n( self::MAX_FILES ) ),
				400
			);
		}

		// Security scan all entries BEFORE extraction.
		$total_size = 0;

		for ( $i = 0; $i < $entry_count; $i++ ) {
			$stat = $zip->statIndex( $i );
			$name = $stat['name'];

			// Block path traversal.
			if ( false !== strpos( $name, '..' ) ) {
				$zip->close();
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new \Exception( 'Archive contains path traversal entry: ' . $name, 403 );
			}

			// Block absolute paths.
			if ( '/' === $name[0] || preg_match( '/^[A-Za-z]:/', $name ) ) {
				$zip->close();
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new \Exception( 'Archive contains absolute path entry: ' . $name, 403 );
			}

			// Block dangerous file extensions for non-admin users.
			// Admins can extract archives containing any file type.
			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! current_user_can( 'manage_options' )
				&& ! empty( $ext )
				&& defined( 'SMARTFILES_EXT_BLOCKED' )
				&& in_array( $ext, SMARTFILES_EXT_BLOCKED, true )
			) {
				$zip->close();
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new \Exception( 'Archive contains a blocked file type: ' . $ext, 403 );
			}

			$total_size += $stat['size'];
		}

		if ( $total_size > self::MAX_SIZE ) {
			$zip->close();
			throw new \Exception( 'Total uncompressed size exceeds 500 MB limit', 400 );
		}

		// Build extraction path.
		$dir_name        = pathinfo( basename( $zip_path ), PATHINFO_FILENAME );
		$extraction_path = trailingslashit( $destination_dir ) . $dir_name . '/';
		$extraction_path = self::unique_dirpath( $extraction_path );

		wp_mkdir_p( $extraction_path );

		$zip->extractTo( $extraction_path );
		$zip->close();

		// Place index.php in extracted root (silence is golden).
		$index_file = trailingslashit( $extraction_path ) . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}

		Logger::log(
			'extract',
			$extraction_path,
			array(
				'source' => $zip_path,
				'files'  => $entry_count,
			)
		);

		return FileSystem::get_file_info( $extraction_path );
	}

	/**
	 * Check whether the ZipArchive class is available.
	 *
	 * @return bool True when the zip PHP extension is loaded.
	 */
	public static function check_available(): bool {
		return class_exists( 'ZipArchive' );
	}

	/**
	 * Throw if ZipArchive is not available.
	 *
	 * @throws \Exception When the zip PHP extension is not loaded.
	 *
	 * @return void
	 */
	private static function require_zip_extension(): void {
		if ( ! self::check_available() ) {
			throw new \Exception( 'ZipArchive is not available on this server. Please enable the zip PHP extension.', 500 );
		}
	}

	/**
	 * Generate a unique file path by appending (1), (2), etc. when a collision exists.
	 *
	 * @param string $filepath The desired file path.
	 *
	 * @return string A file path that does not yet exist on disk.
	 */
	private static function unique_filepath( string $filepath ): string {
		if ( ! file_exists( $filepath ) ) {
			return $filepath;
		}

		$dir       = dirname( $filepath );
		$ext       = pathinfo( $filepath, PATHINFO_EXTENSION );
		$base_name = pathinfo( $filepath, PATHINFO_FILENAME );
		$counter   = 1;

		do {
			$candidate = trailingslashit( $dir ) . $base_name . ' (' . $counter . ').' . $ext;
			++$counter;
		} while ( file_exists( $candidate ) );

		return $candidate;
	}

	/**
	 * Generate a unique directory path by appending _(1), _(2), etc. when a collision exists.
	 *
	 * @param string $dirpath The desired directory path (with trailing slash).
	 *
	 * @return string A directory path that does not yet exist on disk.
	 */
	private static function unique_dirpath( string $dirpath ): string {
		$dirpath = untrailingslashit( $dirpath );

		if ( ! file_exists( $dirpath ) ) {
			return trailingslashit( $dirpath );
		}

		$counter = 1;

		do {
			$candidate = $dirpath . '_(' . $counter . ')';
			++$counter;
		} while ( file_exists( $candidate ) );

		return trailingslashit( $candidate );
	}
}
