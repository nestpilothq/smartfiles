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
 * FileSystem class file.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles all file system operations for the SmartFiles plugin.
 */
class FileSystem {

	/**
	 * List contents of a directory.
	 *
	 * @param string $path        Absolute path to the directory.
	 * @param bool   $show_hidden Whether to include hidden files (dotfiles).
	 *
	 * @return array Array with 'items' and 'total' keys.
	 *
	 * @throws \Exception On invalid path, non-directory, or unreadable directory.
	 */
	public static function list_directory( string $path, bool $show_hidden = false ): array {
		$path = Security::validate_path( $path );

		if ( ! is_dir( $path ) ) {
			throw new \Exception( 'Not a directory', 400 );
		}

		if ( ! is_readable( $path ) ) {
			throw new \Exception( 'Directory is not readable', 403 );
		}

		$show_sensitive = (bool) get_option( 'smartfiles_show_sensitive_files', false );

		$items    = array();
		$iterator = new \DirectoryIterator( $path );

		foreach ( $iterator as $item ) {
			if ( $item->isDot() ) {
				continue;
			}

			$filename  = $item->getFilename();
			$is_hidden = str_starts_with( $filename, '.' );

			if ( ! $show_hidden && $is_hidden ) {
				continue;
			}

			// Filter sensitive files/directories unless explicitly enabled.
			if ( ! $show_sensitive ) {
				$name_lower = strtolower( $filename );
				if ( in_array( $name_lower, array_map( 'strtolower', SMARTFILES_SENSITIVE_FILES ), true ) ) {
					continue;
				}
				if ( $item->isDir() && in_array( $name_lower, array_map( 'strtolower', SMARTFILES_SENSITIVE_DIRS ), true ) ) {
					continue;
				}
			}

			$entry = array(
				'name'           => $item->getFilename(),
				'path'           => $item->getPathname(),
				'relative'       => ltrim( substr( $item->getPathname(), strlen( Security::get_allowed_root() ) ), '/' ),
				'type'           => $item->isDir() ? 'directory' : 'file',
				'size'           => $item->isFile() ? $item->getSize() : null,
				'size_human'     => $item->isFile() ? self::format_size( $item->getSize() ) : null,
				'extension'      => $item->isFile() ? strtolower( $item->getExtension() ) : null,
				'mime'           => $item->isFile() ? self::get_mime_type( $item->getPathname() ) : null,
				'modified'       => $item->getMTime(),
				'modified_human' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item->getMTime() ),
				'is_hidden'      => $is_hidden,
				'readable'       => $item->isReadable(),
				'writable'       => $item->isWritable(),
				'is_image'       => in_array( strtolower( $item->getExtension() ), SMARTFILES_EXT_IMAGES, true ),
			);

			$items[] = $entry;
		}

		usort(
			$items,
			function ( $a, $b ) {
				if ( $a['type'] !== $b['type'] ) {
					return 'directory' === $a['type'] ? -1 : 1;
				}
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return array(
			'items' => $items,
			'total' => count( $items ),
		);
	}

	/**
	 * Get detailed information about a file or directory.
	 *
	 * @param string $path Absolute path to the item.
	 *
	 * @return array Metadata array.
	 *
	 * @throws \Exception On invalid path or non-existent item.
	 */
	public static function get_file_info( string $path ): array {
		$path = Security::validate_path( $path );

		if ( ! file_exists( $path ) ) {
			throw new \Exception( 'File not found', 404 );
		}

		$is_file = is_file( $path );
		$ext     = $is_file ? strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) : null;
		$size    = $is_file ? filesize( $path ) : self::directory_size( $path );

		return array(
			'name'           => basename( $path ),
			'relative'       => ltrim( substr( $path, strlen( Security::get_allowed_root() ) ), '/' ),
			'type'           => is_dir( $path ) ? 'directory' : 'file',
			'size'           => $size,
			'size_human'     => self::format_size( $size ),
			'extension'      => $ext,
			'mime'           => $is_file ? self::get_mime_type( $path ) : null,
			'modified'       => filemtime( $path ),
			'modified_human' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), filemtime( $path ) ),
			'created'        => filectime( $path ),
			'permissions'    => substr( sprintf( '%o', fileperms( $path ) ), -4 ),
			'readable'       => is_readable( $path ),
			'writable'       => is_writable( $path ),
			'is_image'       => in_array( $ext, SMARTFILES_EXT_IMAGES, true ),
			'thumbnail'      => self::get_thumbnail_url( $path ),
		);
	}

	/**
	 * Create a new directory inside a parent directory.
	 *
	 * @param string $parent_path Absolute path to the parent directory.
	 * @param string $dir_name    Name for the new directory.
	 *
	 * @return array File info array of the created directory.
	 *
	 * @throws \Exception On invalid input, reserved names, or creation failure.
	 */
	public static function create_directory( string $parent_path, string $dir_name ): array {
		$parent_path = Security::validate_path( $parent_path );

		$dir_name = wp_basename( $dir_name );
		$dir_name = sanitize_file_name( $dir_name );

		if ( empty( $dir_name ) || strpos( $dir_name, '/' ) !== false || strpos( $dir_name, '\\' ) !== false ) {
			throw new \Exception( 'Invalid directory name', 400 );
		}

		$reserved = array( '.', '..', '.git', '.svn', 'node_modules', 'vendor' );
		if ( in_array( $dir_name, $reserved, true ) ) {
			throw new \Exception( 'Reserved directory name', 400 );
		}

		$full_path = trailingslashit( $parent_path ) . $dir_name;

		$root = Security::get_allowed_root();
		if ( strpos( $full_path, $root ) !== 0 ) {
			throw new \Exception( 'Path outside allowed directory', 403 );
		}

		if ( file_exists( $full_path ) ) {
			throw new \Exception( 'Directory already exists', 409 );
		}

		if ( ! wp_mkdir_p( $full_path ) ) {
			throw new \Exception( 'Failed to create directory', 500 );
		}

		// Prevent directory listing.
		file_put_contents( $full_path . '/index.php', '<?php // Silence is golden.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Simple index file creation.

		Logger::log( 'create_directory', $full_path );

		return self::get_file_info( $full_path );
	}

	/**
	 * Rename a file or directory.
	 *
	 * @param string $path     Absolute path to the item.
	 * @param string $new_name New name for the item.
	 *
	 * @return array File info array of the renamed item.
	 *
	 * @throws \Exception On invalid input, name conflicts, or rename failure.
	 */
	public static function rename_item( string $path, string $new_name ): array {
		$path = Security::validate_path( $path );

		$new_name = sanitize_file_name( $new_name );

		if ( empty( $new_name ) ) {
			throw new \Exception( 'Invalid name', 400 );
		}

		if ( is_file( $path ) ) {
			Security::validate_filename( $new_name );
		}

		$new_path = dirname( $path ) . '/' . $new_name;

		$root = Security::get_allowed_root();
		if ( strpos( $new_path, $root ) !== 0 ) {
			throw new \Exception( 'Path outside allowed directory', 403 );
		}

		if ( file_exists( $new_path ) ) {
			throw new \Exception( 'An item with that name already exists', 409 );
		}

		if ( ! rename( $path, $new_path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Direct file rename required for file manager.
			throw new \Exception( 'Rename failed', 500 );
		}

		Logger::log( 'rename', $path, array( 'new_name' => $new_name ) );

		return self::get_file_info( $new_path );
	}

	/**
	 * Copy a file or directory to a destination directory.
	 *
	 * @param string $source          Absolute path to the source item.
	 * @param string $destination_dir Absolute path to the destination directory.
	 *
	 * @return array File info array of the copied item.
	 *
	 * @throws \Exception On invalid paths, too many copies, or copy failure.
	 */
	public static function copy_item( string $source, string $destination_dir ): array {
		$source          = Security::validate_path( $source );
		$destination_dir = Security::validate_path( $destination_dir );

		if ( ! is_dir( $destination_dir ) ) {
			throw new \Exception( 'Destination is not a directory', 400 );
		}

		$basename  = basename( $source );
		$dest_path = trailingslashit( $destination_dir ) . $basename;

		if ( file_exists( $dest_path ) ) {
			$dest_path = self::generate_copy_name( $destination_dir, $basename, is_dir( $source ) );
		}

		if ( is_file( $source ) ) {
			if ( ! copy( $source, $dest_path ) ) {
				throw new \Exception( 'Copy failed', 500 );
			}
		} else {
			self::recursive_copy( $source, $dest_path );
		}

		Logger::log( 'copy', $source, array( 'destination' => $dest_path ) );

		return self::get_file_info( $dest_path );
	}

	/**
	 * Move a file or directory to a destination directory.
	 *
	 * @param string $source          Absolute path to the source item.
	 * @param string $destination_dir Absolute path to the destination directory.
	 *
	 * @return array File info array of the moved item.
	 *
	 * @throws \Exception On invalid paths, name conflicts, or move failure.
	 */
	public static function move_item( string $source, string $destination_dir ): array {
		$source          = Security::validate_path( $source );
		$destination_dir = Security::validate_path( $destination_dir );

		if ( ! file_exists( $source ) ) {
			throw new \Exception( 'Source not found', 404 );
		}

		if ( ! is_dir( $destination_dir ) ) {
			throw new \Exception( 'Destination is not a directory', 400 );
		}

		$dest_path = trailingslashit( $destination_dir ) . basename( $source );

		if ( file_exists( $dest_path ) ) {
			throw new \Exception( 'Destination already has an item with that name', 409 );
		}

		$moved = rename( $source, $dest_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Direct file rename required for file manager.

		if ( ! $moved ) {
			// Cross-partition fallback: copy then delete.
			if ( is_file( $source ) ) {
				if ( ! copy( $source, $dest_path ) ) {
					throw new \Exception( 'Move failed', 500 );
				}
				wp_delete_file( $source );
			} else {
				self::recursive_copy( $source, $dest_path );
				self::recursive_delete( $source );
			}
		}

		Logger::log( 'move', $source, array( 'destination' => $dest_path ) );

		return self::get_file_info( $dest_path );
	}

	/**
	 * Delete a file or directory.
	 *
	 * @param string $path  Absolute path to the item.
	 * @param bool   $force Whether to recursively delete non-empty directories.
	 *
	 * @return bool True on success.
	 *
	 * @throws \Exception On invalid path, non-empty directories without force, or delete failure.
	 */
	public static function delete_item( string $path, bool $force = false ): bool {
		$path = Security::validate_path( $path );

		if ( ! file_exists( $path ) ) {
			throw new \Exception( 'Item not found', 404 );
		}

		if ( is_dir( $path ) ) {
			if ( ! $force ) {
				$contents = scandir( $path );
				if ( false !== $contents && count( $contents ) > 2 ) {
					throw new \Exception( 'Directory is not empty. Use force delete to remove recursively.', 409 );
				}
				if ( ! rmdir( $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Empty directory removal in file manager.
					throw new \Exception( 'Delete failed', 500 );
				}
			} else {
				self::recursive_delete( $path );
			}
		} else {
			wp_delete_file( $path );
			if ( file_exists( $path ) ) { // @phpstan-ignore if.alwaysTrue
				throw new \Exception( 'Delete failed', 500 );
			}
		}

		Logger::log( 'delete', $path, array( 'force' => $force ) );

		return true;
	}

	/**
	 * Read the content of a text-based file.
	 *
	 * @param string $path Absolute path to the file.
	 *
	 * @return string Raw file content.
	 *
	 * @throws \Exception On invalid path, non-file, binary files, or files too large.
	 */
	public static function read_file_content( string $path ): string {
		$path = Security::validate_path( $path );

		if ( ! is_file( $path ) ) {
			throw new \Exception( 'Not a file', 400 );
		}

		if ( ! is_readable( $path ) ) {
			throw new \Exception( 'File is not readable', 403 );
		}

		$ext     = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$allowed = array_merge( SMARTFILES_EXT_DOCS, SMARTFILES_EXT_CODE );

		if ( ! in_array( $ext, $allowed, true ) ) {
			throw new \Exception( 'File type cannot be previewed', 403 );
		}

		if ( filesize( $path ) > 1048576 ) {
			throw new \Exception( 'File too large to preview (max 1MB)', 413 );
		}

		$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local file for preview.

		if ( false === $content ) {
			throw new \Exception( 'Failed to read file', 500 );
		}

		return $content;
	}

	/**
	 * Write content to a text-based file.
	 *
	 * @param string $path    Absolute path to the file.
	 * @param string $content Content to write.
	 *
	 * @return array File info array of the written file.
	 *
	 * @throws \Exception On invalid path, non-editable file type, or write failure.
	 */
	public static function write_file_content( string $path, string $content ): array {
		$path = Security::validate_path( $path );

		$ext     = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$allowed = array_merge( SMARTFILES_EXT_CODE, SMARTFILES_EXT_DOCS );

		if ( ! in_array( $ext, $allowed, true ) ) {
			throw new \Exception( 'File type is not editable', 403 );
		}

		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		if ( ! $wp_filesystem->put_contents( $path, $content, FS_CHMOD_FILE ) ) {
			throw new \Exception( 'Failed to write file', 500 );
		}

		Logger::log( 'edit', $path );

		return self::get_file_info( $path );
	}

	/**
	 * Convert bytes to a human-readable size string.
	 *
	 * @param int $bytes Size in bytes.
	 *
	 * @return string Formatted size string (e.g. "1.50 KB").
	 */
	private static function format_size( int $bytes ): string {
		if ( $bytes <= 0 ) {
			return '0 B';
		}

		$units       = array( 'B', 'KB', 'MB', 'GB', 'TB' );
		$i           = 0;
		$size        = (float) $bytes;
		$units_count = count( $units );

		while ( $size >= 1024 && $i < $units_count - 1 ) {
			$size /= 1024;
			++$i;
		}

		if ( 0 === $i ) {
			return $bytes . ' B';
		}

		return number_format( $size, 2 ) . ' ' . $units[ $i ];
	}

	/**
	 * Get the MIME type of a file.
	 *
	 * @param string $path Absolute path to the file.
	 *
	 * @return string MIME type string.
	 */
	public static function get_mime_type( string $path ): string {
		$check = wp_check_filetype( basename( $path ) );

		if ( ! empty( $check['type'] ) ) {
			return $check['type'];
		}

		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$mime = finfo_file( $finfo, $path );
				finfo_close( $finfo );
				if ( $mime ) {
					return $mime;
				}
			}
		}

		return 'application/octet-stream';
	}

	/**
	 * Get a thumbnail URL for an image file.
	 *
	 * @param string $path Absolute path to the file.
	 *
	 * @return string|null Thumbnail URL or null if not an image.
	 */
	private static function get_thumbnail_url( string $path ): ?string {
		$ext = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		if ( ! in_array( $ext, SMARTFILES_EXT_IMAGES, true ) ) {
			return null;
		}

		$upload_dir = wp_upload_dir();
		$basedir    = $upload_dir['basedir'];

		// Only generate URLs for files within the uploads directory.
		if ( strpos( $path, $basedir ) !== 0 ) {
			return null;
		}

		global $wpdb;

		$file_url = str_replace( $basedir, $upload_dir['baseurl'], $path );

		// Check if this file is a registered WP attachment.
		$attachment_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE guid = %s AND post_type = 'attachment' LIMIT 1",
				$file_url
			)
		);

		if ( $attachment_id ) {
			$thumb = wp_get_attachment_image_url( (int) $attachment_id, 'thumbnail' );
			if ( $thumb ) {
				return $thumb;
			}
		}

		return $file_url;
	}

	/**
	 * Calculate the total size of a directory recursively.
	 *
	 * @param string $path Absolute path to the directory.
	 *
	 * @return int Total size in bytes.
	 */
	private static function directory_size( string $path ): int {
		$total = 0;
		$count = 0;
		$cap   = 10000;

		try {
			$iterator = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $path, \RecursiveDirectoryIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ( $iterator as $item ) {
				if ( $item->isFile() ) {
					$total += $item->getSize();
					++$count;

					if ( $count >= $cap ) {
						error_log( 'SmartFiles: directory_size capped at ' . $cap . ' files for path: ' . $path );
						break;
					}
				}
			}
		} catch ( \Exception $e ) {
			error_log( 'SmartFiles: directory_size error: ' . $e->getMessage() );
		}

		return $total;
	}

	/**
	 * Generate a unique copy name with (copy), (copy 2), etc. suffix.
	 *
	 * @param string $dir        Destination directory path.
	 * @param string $basename   Original item name.
	 * @param bool   $is_dir     Whether the source is a directory.
	 *
	 * @return string Full path with the unique copy name.
	 *
	 * @throws \Exception When too many copies exist (over 99).
	 */
	private static function generate_copy_name( string $dir, string $basename, bool $is_dir ): string {
		$dir = trailingslashit( $dir );

		if ( $is_dir ) {
			$candidate = $dir . $basename . ' (copy)';
			if ( ! file_exists( $candidate ) ) {
				return $candidate;
			}
			for ( $i = 2; $i <= 99; $i++ ) {
				$candidate = $dir . $basename . ' (copy ' . $i . ')';
				if ( ! file_exists( $candidate ) ) {
					return $candidate;
				}
			}
		} else {
			$ext  = pathinfo( $basename, PATHINFO_EXTENSION );
			$name = pathinfo( $basename, PATHINFO_FILENAME );

			$suffix    = $ext ? '.' . $ext : '';
			$candidate = $dir . $name . ' (copy)' . $suffix;
			if ( ! file_exists( $candidate ) ) {
				return $candidate;
			}
			for ( $i = 2; $i <= 99; $i++ ) {
				$candidate = $dir . $name . ' (copy ' . $i . ')' . $suffix;
				if ( ! file_exists( $candidate ) ) {
					return $candidate;
				}
			}
		}

		throw new \Exception( 'Too many copies', 409 );
	}

	/**
	 * Recursively copy a directory.
	 *
	 * @param string $source      Source directory path.
	 * @param string $destination Destination directory path.
	 *
	 * @return void
	 *
	 * @throws \Exception On copy failure.
	 */
	private static function recursive_copy( string $source, string $destination ): void {
		if ( ! wp_mkdir_p( $destination ) ) {
			throw new \Exception( 'Failed to create directory during copy', 500 );
		}

		$iterator = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $source, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::SELF_FIRST
		);

		foreach ( $iterator as $item ) {
			$relative  = substr( $item->getPathname(), strlen( $source ) );
			$dest_item = $destination . $relative;

			if ( $item->isDir() ) {
				if ( ! wp_mkdir_p( $dest_item ) ) {
					throw new \Exception( 'Failed to create subdirectory during copy', 500 );
				}
			} elseif ( ! copy( $item->getPathname(), $dest_item ) ) {
					throw new \Exception( 'Failed to copy file', 500 );
			}
		}
	}

	/**
	 * Recursively delete a directory using WP_Filesystem.
	 *
	 * @param string $path Absolute path to the directory.
	 *
	 * @return void
	 *
	 * @throws \Exception On delete failure.
	 */
	private static function recursive_delete( string $path ): void {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		WP_Filesystem();

		if ( ! $wp_filesystem->rmdir( $path, true ) ) {
			throw new \Exception( 'Delete failed', 500 );
		}
	}
}
