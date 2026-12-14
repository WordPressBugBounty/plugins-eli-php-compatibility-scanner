<?php
/**
 * ScanSession Class for PHP Compatibility Checker
 *
 * Handles scan session management including creation, batch retrieval, and cleanup.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * ScanSession Class
 *
 * Manages PHP compatibility scan sessions, including file batching and cleanup.
 */
class ScanSession {

	/**
	 * Suffix of the option recording the file a Standard request is scanning.
	 *
	 * Shares the session's phpcompat_scan_ prefix, so cleanup_old_sessions()
	 * and the tests' LIKE 'phpcompat_scan_%' sweep both find it.
	 */
	const IN_FLIGHT_SUFFIX = '_inflight';

	/**
	 * Create a new scan session and store it server-side
	 *
	 * The mode and PHP version are fixed for the session's lifetime: the
	 * batch handler reads them from here, never from the stored options. The
	 * client saves its options without waiting, and the page may scan for a
	 * PHP version it was opened with and never saved.
	 *
	 * @param array  $files            Array of PHP files to scan.
	 * @param int    $batch_size       Number of files per batch.
	 * @param array  $exclude_patterns Patterns to exclude from scanning.
	 * @param string $mode             Scan mode id (ScanModes::LOCAL or ::STANDARD).
	 * @param string $php_version      Target PHP version; '' = the saved option.
	 * @return string Scan session ID.
	 */
	public function create_session( $files, $batch_size, $exclude_patterns = array(), $mode = ScanModes::LOCAL, $php_version = '' ) {
		$scan_id = 'phpcompat_scan_' . uniqid();

		$session_data = array(
			'files'            => $files,
			'batch_size'       => $batch_size,
			'exclude_patterns' => $exclude_patterns,
			'mode'             => ScanModes::sanitize( $mode ),
			'php_version'      => Targets::is_valid( $php_version ) ? $php_version : self::saved_php_version(),
			'created_at'       => time(),
			'total_files'      => count( $files ),
			'total_batches'    => ceil( count( $files ) / $batch_size ),
		);

		update_option( $scan_id, $session_data );

		$this->cleanup_old_sessions();

		return $scan_id;
	}

	/**
	 * Get batch files from a stored scan session
	 *
	 * @param string $scan_id      Scan session ID.
	 * @param int    $batch_number Batch number to retrieve.
	 * @return array Batch information including files and metadata.
	 */
	public function get_batch( $scan_id, $batch_number ) {
		$session_data = get_option( $scan_id );

		if ( ! $session_data || ! isset( $session_data['files'] ) ) {
			return array(
				'files'         => array(),
				'batch_number'  => $batch_number,
				'total_batches' => 0,
				'message'       => 'Scan session not found or expired.',
			);
		}

		$files         = $session_data['files'];
		$batch_size    = $session_data['batch_size'];
		$total_batches = $session_data['total_batches'];

		if ( $batch_number < 1 || $batch_number > $total_batches ) {
			return array(
				'files'         => array(),
				'batch_number'  => $batch_number,
				'total_batches' => $total_batches,
				'message'       => 'Invalid batch number.',
			);
		}

		$start_index = ( $batch_number - 1 ) * $batch_size;
		$batch_files = array_slice( $files, $start_index, $batch_size );

		return array(
			'files'         => $batch_files,
			'batch_number'  => $batch_number,
			'total_batches' => $total_batches,
			'is_last_batch' => ( $batch_number >= $total_batches ),
		);
	}

	/**
	 * Scan mode a session was created with
	 *
	 * @param string $scan_id Scan session ID.
	 * @return string Mode id; LOCAL for a missing session or one that predates modes.
	 */
	public function get_mode( $scan_id ) {
		$session_data = get_option( $scan_id );

		return is_array( $session_data ) && isset( $session_data['mode'] )
			? ScanModes::sanitize( $session_data['mode'] )
			: ScanModes::LOCAL;
	}

	/**
	 * Target PHP version a session was created with
	 *
	 * @param string $scan_id Scan session ID.
	 * @return string The session's version; the saved option for a missing
	 *                session or one that predates the field.
	 */
	public function get_php_version( $scan_id ) {
		$session_data = get_option( $scan_id );

		return is_array( $session_data ) && isset( $session_data['php_version'] ) && Targets::is_valid( $session_data['php_version'] )
			? $session_data['php_version']
			: self::saved_php_version();
	}

	/**
	 * The user's saved target PHP version.
	 *
	 * @return string
	 */
	private static function saved_php_version() {
		return Targets::sanitize( get_option( 'phpcompat_checker_php_version', Targets::DEFAULT_TARGET ) );
	}

	/**
	 * Files from an offset to the end (Standard mode)
	 *
	 * Standard paces by time, so a request takes the whole remainder and stops
	 * when its budget runs out. The client carries the offset: a retried
	 * request re-scans rather than skips.
	 *
	 * @param string $scan_id Scan session ID.
	 * @param int    $offset  0-based index of the first file wanted.
	 * @return array files, offset, total_files, and message when nothing is returned.
	 */
	public function get_files_from( $scan_id, $offset ) {
		$session_data = get_option( $scan_id );
		$offset       = (int) $offset;

		if ( ! $session_data || ! isset( $session_data['files'] ) ) {
			return array(
				'files'       => array(),
				'offset'      => $offset,
				'total_files' => 0,
				'message'     => 'Scan session not found or expired.',
			);
		}

		$total_files = count( $session_data['files'] );

		if ( $offset < 0 || $offset >= $total_files ) {
			return array(
				'files'       => array(),
				'offset'      => $offset,
				'total_files' => $total_files,
				'message'     => 'Invalid offset.',
			);
		}

		return array(
			'files'       => array_slice( $session_data['files'], $offset ),
			'offset'      => $offset,
			'total_files' => $total_files,
		);
	}

	/**
	 * Record the file a Standard request is about to open
	 *
	 * An out-of-memory error is a fatal no catch sees. If the request dies,
	 * this record survives it and the retry skips the file instead of dying
	 * on it again. Stored as an array with created_at so
	 * cleanup_old_sessions() can expire it.
	 *
	 * @param string $scan_id Scan session ID.
	 * @param int    $index   0-based index of the file in the session.
	 */
	public function mark_in_flight( $scan_id, $index ) {
		update_option(
			$scan_id . self::IN_FLIGHT_SUFFIX,
			array(
				'index'      => (int) $index,
				'created_at' => time(),
			),
			false
		);
	}

	/**
	 * Read and clear the in-flight record
	 *
	 * @param string $scan_id Scan session ID.
	 * @return int|null Index of the file a previous request died on, or null.
	 */
	public function take_in_flight( $scan_id ) {
		$record = get_option( $scan_id . self::IN_FLIGHT_SUFFIX, null );
		$this->clear_in_flight( $scan_id );

		return is_array( $record ) && isset( $record['index'] ) ? (int) $record['index'] : null;
	}

	/**
	 * Clear the in-flight record after a request finished normally
	 *
	 * @param string $scan_id Scan session ID.
	 */
	public function clear_in_flight( $scan_id ) {
		delete_option( $scan_id . self::IN_FLIGHT_SUFFIX );
	}

	/**
	 * Delete a scan session
	 *
	 * @param string $scan_id Scan session ID to delete.
	 */
	public function delete_session( $scan_id ) {
		delete_option( $scan_id );
		$this->clear_in_flight( $scan_id );
	}

	/**
	 * Clean up old scan sessions (older than 1 hour)
	 */
	private function cleanup_old_sessions() {
		global $wpdb;

		$cutoff_time = time() - 3600;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lists scan sessions by option-name prefix; no core API reads options by prefix, and the result must not be cached.
		$options = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
				'phpcompat_scan_%'
			)
		);

		foreach ( $options as $option ) {
			$data = maybe_unserialize( $option->option_value );
			if ( is_array( $data ) && isset( $data['created_at'] ) && $data['created_at'] < $cutoff_time ) {
				delete_option( $option->option_name );
			}
		}
	}
}
