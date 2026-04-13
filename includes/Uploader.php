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
 * Uploader class file.
 *
 * @package SmartFiles
 */

namespace SmartFiles;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles file uploads including chunked uploads.
 */
class Uploader {

	/**
	 * Handle a single file upload or a chunked upload chunk.
	 *
	 * For small files (< 2MB): standard single-pass upload.
	 * For large files: chunked upload with reassembly.
	 *
	 * @param \WP_REST_Request $request The REST request object.
	 * @return array File info array from FileSystem::get_file_info().
	 * @throws \Exception On any failure.
	 */
	public static function handle( \WP_REST_Request $request ): array {

		$destination = Security::sanitize_request_path( $request, 'destination' );

		if ( ! is_dir( $destination ) ) {
			throw new \Exception( 'Destination is not a directory', 400 );
		}
		if ( ! is_writable( $destination ) ) {
			throw new \Exception( 'Destination directory is not writable', 403 );
		}

		// Detect chunked upload via headers.
		$is_chunked   = $request->get_header( 'X-SF-Chunked' ) === 'true';
		$chunk_index  = (int) $request->get_header( 'X-SF-Chunk-Index' );
		$total_chunks = (int) $request->get_header( 'X-SF-Total-Chunks' );
		$file_id      = sanitize_key( $request->get_header( 'X-SF-File-Id' ) ); // Unique upload session id.

		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			throw new \Exception( 'No file received', 400 );
		}

		$uploaded = $files['file'];

		// Basic upload error check.
		if ( UPLOAD_ERR_OK !== $uploaded['error'] ) {
			throw new \Exception( self::upload_error_message( $uploaded['error'] ), 400 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}

		// Validate filename and extension.
		$filename = Security::validate_filename( $uploaded['name'] );

		$ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		$is_admin = current_user_can( 'manage_options' );

		// Block archive uploads when the setting is disabled (non-admins always blocked, admins check setting).
		if ( in_array( $ext, SMARTFILES_EXT_ARCHIVES, true )
			&& ! get_option( 'smartfiles_allow_zip_upload', true )
			&& ! $is_admin
		) {
			throw new \Exception( 'Archive file uploads are disabled.', 403 );
		}

		// Validate MIME type — admins skip this check entirely since they
		// need to upload code files whose MIME types WP doesn't recognize.
		if ( ! $is_admin && ! Security::is_safe_mime( $uploaded['tmp_name'] ) ) {
			throw new \Exception( 'File content does not match its extension', 403 );
		}

		// Check file size against plugin limit.
		if ( $uploaded['size'] > SMARTFILES_MAX_UPLOAD_BYTES ) {
			throw new \Exception(
				'File exceeds maximum upload size of ' .
				size_format( SMARTFILES_MAX_UPLOAD_BYTES ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				413
			);
		}

		if ( $is_chunked ) {
			return self::handle_chunk(
				$uploaded,
				$filename,
				$destination,
				$chunk_index,
				$total_chunks,
				$file_id
			);
		}

		return self::move_uploaded_file( $uploaded['tmp_name'], $destination, $filename );
	}

	/**
	 * Handle a single chunk of a multi-part upload.
	 * Stores chunks in a temp directory, reassembles when all chunks arrive.
	 *
	 * @param array  $uploaded     The uploaded file data.
	 * @param string $filename     Validated filename.
	 * @param string $destination  Target directory path.
	 * @param int    $chunk_index  Current chunk index.
	 * @param int    $total_chunks Total number of chunks.
	 * @param string $file_id      Unique upload session identifier.
	 *
	 * @return array Progress array or file info on completion.
	 * @throws \Exception On failure.
	 */
	private static function handle_chunk(
		array $uploaded,
		string $filename,
		string $destination,
		int $chunk_index,
		int $total_chunks,
		string $file_id
	): array {

		if ( empty( $file_id ) ) {
			throw new \Exception( 'Missing file ID for chunked upload', 400 );
		}

		// Temp directory for this upload session — inside WP temp dir.
		$tmp_dir = get_temp_dir() . 'sf_chunks_' . $file_id . '/';

		if ( ! file_exists( $tmp_dir ) ) {
			wp_mkdir_p( $tmp_dir );
		}

		// Move this chunk into the temp dir.
		$chunk_path = $tmp_dir . 'chunk_' . $chunk_index;
		if ( ! move_uploaded_file( $uploaded['tmp_name'], $chunk_path ) ) {
			throw new \Exception( 'Failed to store upload chunk', 500 );
		}

		// Check if all chunks have arrived.
		$received = glob( $tmp_dir . 'chunk_*' );
		if ( count( $received ) < $total_chunks ) {
			// Not all chunks received yet — return progress.
			return array(
				'chunked'  => true,
				'received' => count( $received ),
				'total'    => $total_chunks,
				'complete' => false,
			);
		}

		// All chunks received — reassemble.
		$final_path = trailingslashit( $destination ) . $filename;

		// Handle filename collision.
		$final_path = self::unique_filename( $final_path );

		$out = fopen( $final_path, 'wb' );
		if ( ! $out ) {
			throw new \Exception( 'Failed to create output file', 500 );
		}

		for ( $i = 0; $i < $total_chunks; $i++ ) {
			$chunk = $tmp_dir . 'chunk_' . $i;
			if ( ! file_exists( $chunk ) ) {
				fclose( $out );
				throw new \Exception( "Missing chunk {$i} during reassembly", 500 ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			}
			$in = fopen( $chunk, 'rb' );
			stream_copy_to_stream( $in, $out );
			fclose( $in );
			unlink( $chunk );
		}

		fclose( $out );

		// Clean up temp directory.
		@rmdir( $tmp_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir

		Logger::log(
			'upload',
			$final_path,
			array(
				'chunked' => true,
				'chunks'  => $total_chunks,
			)
		);

		return FileSystem::get_file_info( $final_path );
	}

	/**
	 * Move a single uploaded file to destination.
	 *
	 * @param string $tmp_path    Temporary file path.
	 * @param string $destination Target directory path.
	 * @param string $filename    Validated filename.
	 *
	 * @return array File info array.
	 * @throws \Exception On failure.
	 */
	private static function move_uploaded_file(
		string $tmp_path,
		string $destination,
		string $filename
	): array {

		$final_path = trailingslashit( $destination ) . $filename;
		$final_path = self::unique_filename( $final_path );

		// Use PHP's move_uploaded_file for security.
		if ( ! \move_uploaded_file( $tmp_path, $final_path ) ) {
			throw new \Exception( 'Failed to move uploaded file', 500 );
		}

		// Set safe permissions — FS_CHMOD_FILE may not be defined in REST context.
		$perms = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;
		chmod( $final_path, $perms ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		Logger::log( 'upload', $final_path );

		return FileSystem::get_file_info( $final_path );
	}

	/**
	 * Generate a unique filename if destination already exists.
	 * e.g. file.jpg -> file (1).jpg -> file (2).jpg
	 *
	 * @param string $path Full file path.
	 *
	 * @return string Unique file path.
	 * @throws \Exception When too many collisions.
	 */
	private static function unique_filename( string $path ): string {
		if ( ! file_exists( $path ) ) {
			return $path;
		}

		$dir  = dirname( $path );
		$ext  = pathinfo( $path, PATHINFO_EXTENSION );
		$base = pathinfo( $path, PATHINFO_FILENAME );

		$i = 1;
		do {
			$new_path = trailingslashit( $dir ) . "{$base} ({$i}).{$ext}";
			++$i;
		} while ( file_exists( $new_path ) && $i < 100 );

		if ( $i >= 100 ) {
			throw new \Exception( 'Too many files with the same name', 409 );
		}

		return $new_path;
	}

	/**
	 * Translate PHP upload error codes to human-readable messages.
	 *
	 * @param int $code PHP upload error code.
	 *
	 * @return string Human-readable error message.
	 */
	private static function upload_error_message( int $code ): string {
		$messages = array(
			UPLOAD_ERR_INI_SIZE   => 'File exceeds server upload limit (upload_max_filesize)',
			UPLOAD_ERR_FORM_SIZE  => 'File exceeds form upload limit',
			UPLOAD_ERR_PARTIAL    => 'File was only partially uploaded',
			UPLOAD_ERR_NO_FILE    => 'No file was uploaded',
			UPLOAD_ERR_NO_TMP_DIR => 'Server temp directory is missing',
			UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
			UPLOAD_ERR_EXTENSION  => 'Upload blocked by server extension',
		);
		return $messages[ $code ] ?? 'Unknown upload error';
	}
}
