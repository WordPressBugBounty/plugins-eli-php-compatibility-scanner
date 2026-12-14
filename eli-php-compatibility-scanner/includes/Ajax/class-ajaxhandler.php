<?php
/**
 * AjaxHandler Class for PHP Compatibility Checker
 *
 * Handles all AJAX requests for the PHP compatibility checker, including
 * scan operations, target management, and progress tracking.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Ajax;

use EH\PHPCompatibilityChecker\Core\FileManager;
use EH\PHPCompatibilityChecker\Core\Scanner;
use EH\PHPCompatibilityChecker\Core\ScanModes;
use EH\PHPCompatibilityChecker\Core\ScanSession;
use EH\PHPCompatibilityChecker\Core\Targets;

/**
 * AjaxHandler Class
 *
 * Manages AJAX operations for PHP compatibility scanning.
 */
class AjaxHandler {

	/**
	 * Initialize all AJAX hooks
	 */
	public function init() {
		add_action( 'wp_ajax_phpcompat_checker_scan', array( $this, 'handle_scan' ) );
		add_action( 'wp_ajax_phpcompat_checker_targets', array( $this, 'handle_targets' ) );
		add_action( 'wp_ajax_phpcompat_checker_preflight', array( $this, 'handle_preflight' ) );
		add_action( 'wp_ajax_phpcompat_checker_batch_scan', array( $this, 'handle_batch_scan' ) );
		add_action( 'wp_ajax_phpcompat_checker_progress', array( $this, 'handle_progress' ) );
		add_action( 'wp_ajax_phpcompat_checker_process_batch', array( $this, 'handle_process_batch' ) );
		add_action( 'wp_ajax_phpcompat_checker_load_options', array( $this, 'handle_load_options' ) );
		add_action( 'wp_ajax_phpcompat_checker_save_options', array( $this, 'handle_save_options' ) );
		add_action( 'wp_ajax_phpcompat_checker_stop_scan', array( $this, 'handle_stop_scan' ) );
	}

	/**
	 * Verify user permissions and nonce for all AJAX requests
	 */
	private function verify_ajax_request() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized', 'eli-php-compatibility-scanner' ) ), 403 );
		}

		check_ajax_referer( 'phpcompat_checker_ajax', 'nonce' );
	}

	/**
	 * Set execution limits for resource-intensive operations
	 */
	private function extend_limits() {

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
	}

	/**
	 * Handle single scan request
	 */
	public function handle_scan() {
		$this->verify_ajax_request();
		$this->extend_limits();

		$scanner = new Scanner();

		try {
			$scan_path = $this->get_scan_path_from_request();
			if ( ! $scan_path ) {
				wp_send_json_error( array( 'message' => 'Invalid scan target specified.' ) );
			}

			$result = $scanner->run( $scan_path );
			wp_send_json_success( array( 'output' => $result ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'output' => 'Exception: ' . $e->getMessage() ) );
		}
	}

	/**
	 * Handle targets listing request
	 */
	public function handle_targets() {
		$this->verify_ajax_request();

		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();

		$plugin_targets = array();
		foreach ( $plugins as $file => $data ) {
			if ( $this->is_excluded_target( $file ) ) {
				continue;
			}
			$plugin_targets[] = array(
				'type'   => 'plugin',
				'slug'   => $file,
				'name'   => isset( $data['Name'] ) ? $data['Name'] : $file,
				'active' => is_plugin_active( $file ),
			);
		}

		$active_stylesheet = get_stylesheet();
		$themes            = wp_get_themes();
		$theme_targets     = array();
		foreach ( $themes as $stylesheet => $theme ) {
			$theme_targets[] = array(
				'type'   => 'theme',
				'slug'   => $stylesheet,
				'name'   => $theme->get( 'Name' ) ? $theme->get( 'Name' ) : $stylesheet,
				'active' => ( $stylesheet === $active_stylesheet ),
			);
		}

		wp_send_json_success(
			array(
				'plugins' => $plugin_targets,
				'themes'  => $theme_targets,
			)
		);
	}

	/**
	 * Plugin files this scanner must never offer as a scan target.
	 *
	 * Scanning ourselves means scanning vendor/ (PHP_CodeSniffer +
	 * PHPCompatibility fixtures, deliberately full of old syntax), which is
	 * slow and reports nothing useful.
	 *
	 * Matched two ways, because neither alone is enough: the FOLDER catches
	 * this build whatever its directory was renamed to, and the main file NAME
	 * catches it when the folder differs. A sibling edition installed
	 * alongside lives in its own folder under its own name, so it adds itself
	 * through the filter below rather than being hardcoded here.
	 *
	 * @param string $file Plugin file, "dir/main.php" as get_plugins() keys it.
	 * @return bool
	 */
	private function is_excluded_target( $file ) {
		$self_dir  = basename( dirname( dirname( __DIR__ ) ) );
		$self_file = defined( 'PHPCOMPAT_CHECKER_PLUGIN_FILE' )
			? plugin_basename( PHPCOMPAT_CHECKER_PLUGIN_FILE )
			: '';

		if ( dirname( $file ) === $self_dir || ( '' !== $self_file && $file === $self_file ) ) {
			return true;
		}

		/**
		 * Filter the plugin files excluded from the scan-target list.
		 *
		 * @param string[] $excluded Plugin files, "dir/main.php" each.
		 */
		$excluded = (array) apply_filters( 'phpcompat_checker_excluded_targets', array() );

		return in_array( $file, $excluded, true ) || in_array( basename( $file ), $excluded, true );
	}

	/**
	 * Handle preflight system check
	 */
	public function handle_preflight() {
		$this->verify_ajax_request();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by verify_ajax_request().
		$force = isset( $_POST['force'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['force'] ) );

		$scanner = new Scanner();
		$status  = $scanner->get_system_requirements( $force );

		if ( $status['ready'] ) {
			wp_send_json_success( $status );
		}
		wp_send_json_error( $status );
	}

	/**
	 * Handle batch scan request
	 */
	public function handle_batch_scan() {
		$this->verify_ajax_request();
		$this->extend_limits();

		$scanner = new Scanner();

		try {
			$scan_path = $this->get_scan_path_from_request();
			if ( ! $scan_path ) {
				wp_send_json_error( array( 'message' => 'Invalid scan target specified.' ) );
			}

			$result = $scanner->scan_in_batches( $scan_path );
			wp_send_json_success( $result );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'Exception: ' . $e->getMessage() ) );
		}
	}

	/**
	 * Handle scan progress request
	 */
	public function handle_progress() {
		$this->verify_ajax_request();

		$scanner = new Scanner();

		try {
			$scan_path = $this->get_scan_path_from_request();
			if ( ! $scan_path ) {
				wp_send_json_error( array( 'message' => 'Invalid scan target specified.' ) );
			}

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked by verify_ajax_request().
			$batch_size       = (int) ( wp_unslash( $_POST['batch_size'] ?? 50 ) );
			$skip_vendor      = isset( $_POST['skip_vendor'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['skip_vendor'] ) );
			$exclude_patterns = $skip_vendor ? FileManager::THIRD_PARTY_PATTERNS : array();

			$scan_mode = ScanModes::sanitize( sanitize_text_field( wp_unslash( $_POST['scan_mode'] ?? ScanModes::LOCAL ) ) );
			if ( ScanModes::LOCAL === $scan_mode && ! ScanModes::exec_enabled() ) {
				wp_send_json_error( array( 'message' => __( 'Not available: exec() is disabled on this server.', 'eli-php-compatibility-scanner' ) ) );
			}

			$php_version = isset( $_POST['php_version'] )
				? Targets::sanitize( sanitize_text_field( wp_unslash( $_POST['php_version'] ) ) )
				: Targets::sanitize( get_option( 'phpcompat_checker_php_version', Targets::DEFAULT_TARGET ) );

			$result = $scanner->get_scan_progress( $scan_path, $batch_size, $exclude_patterns, $scan_mode, $php_version );

			if ( ! empty( $result['scan_id'] ) ) {
				/**
				 * Fires when a scan session for one plugin or theme is created.
				 *
				 * @param string $scan_id Session id (also the option name of the session).
				 * @param array  $context {
				 *     @type string   $type             'plugin' or 'theme'.
				 *     @type string   $slug             Plugin basename or theme directory.
				 *     @type string   $path             Absolute directory being scanned.
				 *     @type string   $mode             Scan mode id.
				 *     @type string   $php_version      Target PHP version.
				 *     @type int      $total_files      Files in the session.
				 *     @type string[] $exclude_patterns Path patterns left out of the scan.
				 * }
				 */
				do_action(
					'phpcompat_checker_scan_session_created',
					$result['scan_id'],
					array(
						'type'             => sanitize_text_field( wp_unslash( $_POST['type'] ) ),
						'slug'             => sanitize_text_field( wp_unslash( $_POST['slug'] ) ),
						'path'             => $scan_path,
						'mode'             => $scan_mode,
						'php_version'      => ( new ScanSession() )->get_php_version( $result['scan_id'] ),
						'total_files'      => isset( $result['total_files'] ) ? (int) $result['total_files'] : 0,
						'exclude_patterns' => $exclude_patterns,
					)
				);
			}
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			wp_send_json_success( $result );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'Exception: ' . $e->getMessage() ) );
		}
	}

	/**
	 * Handle process batch request
	 */
	public function handle_process_batch() {
		$this->verify_ajax_request();
		$this->extend_limits();

		$scanner = new Scanner();

		try {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked by verify_ajax_request().
			if ( empty( $_POST['scan_id'] ) || empty( $_POST['batch_number'] ) ) {
				wp_send_json_error( array( 'message' => 'Invalid scan ID or batch number.' ) );
			}

			$scan_id      = sanitize_text_field( wp_unslash( $_POST['scan_id'] ) );
			$batch_number = (int) $_POST['batch_number'];

			if ( ScanModes::STANDARD === ( new ScanSession() )->get_mode( $scan_id ) ) {
				$offset = isset( $_POST['offset'] ) ? max( 0, (int) $_POST['offset'] ) : 0;
				// phpcs:enable WordPress.Security.NonceVerification.Missing
				wp_send_json_success( $this->process_standard_request( $scanner, $scan_id, $batch_number, $offset ) );
			}

			$batch_info = $scanner->get_batch_files_from_scan( $scan_id, $batch_number );
			if ( ! empty( $batch_info['files'] ) ) {
				$php_version  = ( new ScanSession() )->get_php_version( $scan_id );
				$batch_result = $scanner->scan_batch( $batch_info['files'], $php_version, $scan_id );

				$result = array(
					'batch_number'  => $batch_info['batch_number'],
					'total_batches' => $batch_info['total_batches'],
					'is_last_batch' => $batch_info['is_last_batch'],
					'output'        => $batch_result['output'],
					'errors'        => $batch_result['errors'],
					'warnings'      => $batch_result['warnings'],
					'failed'        => ! empty( $batch_result['failed'] ),
				);

				$this->fire_batch_scanned(
					$scan_id,
					array(
						'mode'          => ScanModes::LOCAL,
						'php_version'   => $php_version,
						'files'         => $batch_info['files'],
						'errors'        => (int) $batch_result['errors'],
						'warnings'      => (int) $batch_result['warnings'],
						'failed'        => ! empty( $batch_result['failed'] ),
						'skipped'       => array(),
						'is_last_batch' => (bool) $batch_info['is_last_batch'],
					)
				);
			} else {
				$result = $batch_info;
			}

			wp_send_json_success( $result );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => 'Exception: ' . $e->getMessage() ) );
		}
	}

	/**
	 * Run one Standard-mode request: scan from the offset until the time or
	 * memory budget runs out
	 *
	 * Before each file is opened its index is recorded. A request that dies
	 * on a file (out of memory is a fatal no catch sees) leaves that record
	 * behind, and the client retries once from the same offset. The retry
	 * re-scans the files the dead request finished but never returned, then
	 * skips the file that killed it; the next request carries on after it.
	 *
	 * @param Scanner $scanner      Scanner instance.
	 * @param string  $scan_id      Scan session ID.
	 * @param int     $batch_number Client's request counter, echoed for its "Batch N" label.
	 * @param int     $offset       0-based index of the first file to scan.
	 * @return array Response payload.
	 */
	private function process_standard_request( $scanner, $scan_id, $batch_number, $offset ) {
		$session = new ScanSession();
		$crashed = $session->take_in_flight( $scan_id );

		$work = $session->get_files_from( $scan_id, $offset );
		if ( empty( $work['files'] ) ) {
			wp_send_json_error( array( 'message' => isset( $work['message'] ) ? $work['message'] : 'Nothing to scan.' ) );
		}

		$total        = (int) $work['total_files'];
		$files        = $work['files'];
		$start        = $offset;
		$crash_pos    = ( null !== $crashed && $crashed >= $offset && $crashed < $total ) ? $crashed - $offset : null;
		$before       = '';
		$after        = '';
		$skipped      = array();
		$skipped_tail = null;

		if ( 0 === $crash_pos ) {

			$skipped[] = $this->crash_skip( $files[0] );
			$before    = $this->crash_line( $files[0] );
			$files     = array_slice( $files, 1 );
			$start     = $offset + 1;
		} elseif ( null !== $crash_pos ) {

			$files = array_slice( $files, 0, $crash_pos );
		}

		$result = array(
			'output'    => '',
			'errors'    => 0,
			'warnings'  => 0,
			'processed' => 0,
			'skipped'   => array(),
			'failed'    => false,
		);

		$php_version = $session->get_php_version( $scan_id );

		if ( ! empty( $files ) ) {
			$result = $scanner->scan_standard(
				$files,
				$php_version,
				static function ( $index ) use ( $session, $scan_id, $start ) {
					$session->mark_in_flight( $scan_id, $start + $index );
				}
			);
		}

		$session->clear_in_flight( $scan_id );

		$next_offset = $start + (int) $result['processed'];

		if ( null !== $crash_pos && $crash_pos > 0 ) {
			if ( (int) $result['processed'] >= $crash_pos ) {
				$crashed_file = $work['files'][ $crash_pos ];
				$skipped_tail = $this->crash_skip( $crashed_file );
				$after        = $this->crash_line( $crashed_file );
				$next_offset  = $crashed + 1;
			} elseif ( empty( $result['failed'] ) ) {

				$session->mark_in_flight( $scan_id, $crashed );
			}
		}

		$skipped = array_merge( $skipped, $result['skipped'] );
		if ( null !== $skipped_tail ) {
			$skipped[] = $skipped_tail;
		}

		$is_last_batch = $next_offset >= $total || ! empty( $result['failed'] );

		$this->fire_batch_scanned(
			$scan_id,
			array(
				'mode'          => ScanModes::STANDARD,
				'php_version'   => $php_version,
				'files'         => array_slice( $files, 0, (int) $result['processed'] ),
				'errors'        => (int) $result['errors'],
				'warnings'      => (int) $result['warnings'],
				'failed'        => ! empty( $result['failed'] ),
				'skipped'       => $skipped,
				'is_last_batch' => $is_last_batch,
			)
		);

		return array(
			'batch_number'  => $batch_number,
			'total_files'   => $total,
			'next_offset'   => $next_offset,
			'is_last_batch' => $is_last_batch,
			'output'        => $before . $result['output'] . $after,
			'errors'        => $result['errors'],
			'warnings'      => $result['warnings'],
			'skipped'       => $skipped,
			'failed'        => ! empty( $result['failed'] ),
		);
	}

	/**
	 * Announce a scanned batch.
	 *
	 * @param string $scan_id Session id.
	 * @param array  $context See the action's docblock.
	 * @return void
	 */
	private function fire_batch_scanned( $scan_id, array $context ) {
		/**
		 * Fires after a batch of files was scanned, in either engine.
		 *
		 * @param string $scan_id Session id.
		 * @param array  $context {
		 *     @type string   $mode          Scan mode id.
		 *     @type string   $php_version   Target PHP version.
		 *     @type string[] $files         Absolute paths scanned in this batch.
		 *     @type int      $errors        Errors found in this batch.
		 *     @type int      $warnings      Warnings found in this batch.
		 *     @type bool     $failed        Whether the engine failed to analyse the batch.
		 *     @type array    $skipped       Files not scanned: list of {file, reason}.
		 *     @type bool     $is_last_batch Whether this batch ends the session.
		 * }
		 */
		do_action( 'phpcompat_checker_batch_scanned', $scan_id, $context );
	}

	/**
	 * Skipped-file entry for a file that crashed its request.
	 *
	 * @param string $file Absolute file path.
	 * @return array
	 */
	private function crash_skip( $file ) {
		return array(
			'file'   => $file,
			'reason' => 'crashed',
		);
	}

	/**
	 * Output line for a file that crashed its request.
	 *
	 * @param string $file Absolute file path.
	 * @return string
	 */
	private function crash_line( $file ) {
		/* translators: %s: absolute path of the skipped file. */
		return "\n" . sprintf( __( 'Skipped (this file stopped the scan, most likely out of memory): %s', 'eli-php-compatibility-scanner' ), $file ) . "\n";
	}

	/**
	 * Handle load options request
	 */
	public function handle_load_options() {
		$this->verify_ajax_request();

		/**
		 * Filter the scan mode used until the user saves one.
		 *
		 * The core default is Low memory, which the client swaps for the
		 * system check's recommendation when this server cannot run it. An
		 * add-on returns its own registered mode id to start on that mode
		 * instead. A saved choice always wins: this only fills in a
		 * missing option.
		 *
		 * @param string $mode Default mode id.
		 */
		$default_mode = (string) apply_filters( 'phpcompat_checker_default_scan_mode', ScanModes::LOCAL );

		$options = array(
			'report_mode' => get_option( 'phpcompat_checker_report_mode', 'detailed' ),
			'batch_size'  => get_option( 'phpcompat_checker_batch_size', '50' ),
			'php_version' => get_option( 'phpcompat_checker_php_version', Targets::DEFAULT_TARGET ),
			'skip_vendor' => get_option( 'phpcompat_checker_skip_vendor', '1' ),
			'scan_mode'   => get_option( 'phpcompat_checker_scan_mode', $default_mode ),
		);

		wp_send_json_success( $options );
	}

	/**
	 * Handle save options request.
	 *
	 * Saves only the options present in the request. The page saves the one
	 * option that changed: a page left open with older values must not
	 * overwrite options changed since (in another tab, or by a request that
	 * was still on its way). A posted value that fails validation is stored
	 * as that option's default, as before.
	 */
	public function handle_save_options() {
		$this->verify_ajax_request();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce checked by verify_ajax_request().
		$posted = array();
		foreach ( array( 'report_mode', 'batch_size', 'php_version', 'skip_vendor', 'scan_mode' ) as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				$posted[ $field ] = is_scalar( $_POST[ $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ $field ] ) ) : '';
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( isset( $posted['report_mode'] ) ) {
			update_option( 'phpcompat_checker_report_mode', in_array( $posted['report_mode'], array( 'detailed' ), true ) ? $posted['report_mode'] : 'detailed' );
		}

		if ( isset( $posted['batch_size'] ) ) {
			$valid_batch_sizes = array( '10', '25', '50', '75', '100' );
			update_option( 'phpcompat_checker_batch_size', in_array( $posted['batch_size'], $valid_batch_sizes, true ) ? $posted['batch_size'] : '50' );
		}

		if ( isset( $posted['php_version'] ) ) {

			update_option( 'phpcompat_checker_php_version', Targets::sanitize( $posted['php_version'] ) );
		}

		if ( isset( $posted['skip_vendor'] ) ) {
			update_option( 'phpcompat_checker_skip_vendor', in_array( $posted['skip_vendor'], array( '0', '1' ), true ) ? $posted['skip_vendor'] : '1' );
		}

		if ( isset( $posted['scan_mode'] ) ) {

			$allowed_modes = (array) apply_filters( 'phpcompat_checker_scan_modes', ScanModes::free_modes() );
			update_option( 'phpcompat_checker_scan_mode', in_array( $posted['scan_mode'], $allowed_modes, true ) ? $posted['scan_mode'] : ScanModes::LOCAL );
		}

		wp_send_json_success( array( 'message' => __( 'Options saved successfully.', 'eli-php-compatibility-scanner' ) ) );
	}

	/**
	 * Handle stop scan request
	 */
	public function handle_stop_scan() {
		$this->verify_ajax_request();

		update_option( 'phpcompat_checker_stop_scan', '1' );
		wp_send_json_success( array( 'message' => __( 'Scan stop requested.', 'eli-php-compatibility-scanner' ) ) );
	}

	/**
	 * Extract scan path from POST request data
	 */
	private function get_scan_path_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Only called from handlers that ran verify_ajax_request().
		if ( ! empty( $_POST['type'] ) && ! empty( $_POST['slug'] ) ) {
			$type = sanitize_text_field( wp_unslash( $_POST['type'] ) );
			$slug = sanitize_text_field( wp_unslash( $_POST['slug'] ) );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			if ( validate_file( $slug ) !== 0 ) {
				return null;
			}

			if ( 'plugin' === $type ) {
				$plugin_file = WP_PLUGIN_DIR . '/' . $slug;
				if ( file_exists( $plugin_file ) ) {
					return plugin_dir_path( $plugin_file );
				}
			} elseif ( 'theme' === $type ) {
				$theme_dir = get_theme_root() . '/' . $slug;
				if ( is_dir( $theme_dir ) ) {
					return $theme_dir;
				}
			}
		}

		return null;
	}
}
