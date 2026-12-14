<?php
/**
 * Scanner Class for PHP Compatibility Checker
 *
 * Handles PHP compatibility scanning operations including system requirements,
 * batch processing, and command execution.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * Scanner Class
 *
 * Manages PHP compatibility scanning operations and batch processing.
 */
class Scanner {

	/**
	 * Whether to use global phpcs installation
	 *
	 * @var bool
	 */
	private $use_global_phpcs = false;

	/**
	 * Temporary file reference for batch processing
	 *
	 * @var string|null
	 */
	private $temp_file = null;

	/**
	 * Generated ruleset for the current phpcs run
	 *
	 * @var string|null
	 */
	private $ruleset_file = null;

	/**
	 * Transient holding the last Low memory probe, so a scan-page load does
	 * not pay for it every time (see get_system_requirements()).
	 */
	const SYSTEM_CHECK_TRANSIENT = 'phpcompat_checker_system_check';

	/**
	 * How long a probe is reused.
	 */
	const SYSTEM_CHECK_TTL = HOUR_IN_SECONDS;

	/**
	 * Constructor
	 *
	 * @param bool $use_global_phpcs Whether to use global phpcs installation.
	 */
	public function __construct( $use_global_phpcs = false ) {
		$this->use_global_phpcs = (bool) $use_global_phpcs;
	}

	/**
	 * Check which scan modes this server can run
	 *
	 * The exec fields (execEnabled, phpBinary*, phpcs*) describe the Low memory
	 * engine and feed the system-check panel. 'modes' carries per-mode
	 * availability and 'recommended' the mode to select. 'ready' means AT
	 * LEAST ONE mode can run, not "exec works": with exec() disabled the
	 * Standard engine still scans.
	 */
	public function check_system_requirements() {
		return $this->assemble_status( $this->probe_exec_engine() );
	}

	/**
	 * Like check_system_requirements(), with the Low memory probe reused for an
	 * hour.
	 *
	 * The probe is the slow part: where exec() works it spawns a PHP child
	 * process to run phpcs --version, on every scan-page load. Only the probe
	 * is cached. Standard's availability is cheap and depends on which other
	 * plugins are active (a foreign PHPCS), so it is recomputed every time,
	 * as are 'modes', 'recommended' and 'ready', which are built from both.
	 *
	 * The entry carries a fingerprint of what the probe depends on, so a
	 * plugin update, a PHP switch or a disable_functions change misses the
	 * cache instead of waiting out the hour. Anything else (phpcs removed, a
	 * binary moved) waits for the hour or for Recheck, which passes $force.
	 *
	 * @param bool $force Skip the cache and store a fresh probe.
	 * @return array check_system_requirements() fields, plus 'cached': whether
	 *               the probe came from the cache.
	 */
	public function get_system_requirements( $force = false ) {
		$fingerprint = $this->system_check_fingerprint();
		$probe       = null;

		if ( ! $force ) {
			$entry = get_transient( self::SYSTEM_CHECK_TRANSIENT );
			if (
				is_array( $entry )
				&& isset( $entry['fingerprint'], $entry['probe'] )
				&& $entry['fingerprint'] === $fingerprint
				&& is_array( $entry['probe'] )
			) {
				$probe = $entry['probe'];
			}
		}

		$cached = null !== $probe;
		if ( ! $cached ) {
			$probe = $this->probe_exec_engine();
			set_transient(
				self::SYSTEM_CHECK_TRANSIENT,
				array(
					'fingerprint' => $fingerprint,
					'probe'       => $probe,
				),
				self::SYSTEM_CHECK_TTL
			);
		}

		$status           = $this->assemble_status( $probe );
		$status['cached'] = $cached;

		return $status;
	}

	/**
	 * What the cached probe depends on that can change inside the hour: this
	 * plugin's version (vendor/ ships with it), the PHP build running
	 * WordPress, disable_functions, and the global-phpcs switch.
	 *
	 * @return string
	 */
	public function system_check_fingerprint() {
		return md5(
			implode(
				'|',
				array(
					defined( 'PHPCOMPAT_CHECKER_VERSION' ) ? PHPCOMPAT_CHECKER_VERSION : '',
					PHP_VERSION,
					PHP_BINARY,
					(string) ini_get( 'disable_functions' ),
					$this->use_global_phpcs ? '1' : '0',
				)
			)
		);
	}

	/**
	 * The Low memory engine's fields: exec(), the PHP binary, phpcs and its
	 * --version run, plus their messages. The expensive half of the check.
	 *
	 * @return array
	 */
	protected function probe_exec_engine() {
		$plugin_dir = dirname( dirname( __DIR__ ) );

		$status = array(
			'execEnabled'        => true,
			'phpBinary'          => null,
			'phpBinaryExists'    => false,
			'phpcsPath'          => null,
			'phpcsExists'        => false,
			'phpcsVersionCmd'    => null,
			'phpcsVersionOk'     => false,
			'phpcsVersionOutput' => '',
			'messages'           => array(),
			'modes'              => array(),
			'recommended'        => '',
			'ready'              => false,
		);

		if ( ! ScanModes::exec_enabled() ) {
			$status['execEnabled'] = false;
			$status['messages'][]  = __( 'exec() is disabled in php.ini', 'eli-php-compatibility-scanner' );
		}

		$command_builder           = new CommandBuilder( $this->use_global_phpcs );
		$status['phpBinary']       = $command_builder->detect_php_binary();
		$status['phpBinaryExists'] = (bool) ( $status['phpBinary'] && file_exists( $status['phpBinary'] ) );
		$status['phpcsPath']       = $command_builder->resolve_phpcs_path( $plugin_dir );
		$status['phpcsExists']     = file_exists( $status['phpcsPath'] );

		if ( $status['execEnabled'] && $status['phpBinaryExists'] && $status['phpcsExists'] ) {
			$version_result               = $this->test_phpcs_version( $status['phpBinary'], $status['phpcsPath'] );
			$status['phpcsVersionCmd']    = $version_result['cmd'];
			$status['phpcsVersionOk']     = $version_result['success'];
			$status['phpcsVersionOutput'] = $version_result['output'];

			if ( ! $version_result['success'] ) {
				$status['messages'][] = __( 'Unable to run phpcs --version with detected PHP binary.', 'eli-php-compatibility-scanner' );
			}
		}

		return $status;
	}

	/**
	 * Add Standard's availability, per-mode availability, the recommended
	 * mode and the ready flag to a Low memory probe.
	 *
	 * @param array $status probe_exec_engine() fields.
	 * @return array
	 */
	private function assemble_status( array $status ) {

		$status['standard']    = InProcessRunner::availability();
		$status['modes']       = ScanModes::availability( $status );
		$status['recommended'] = ScanModes::recommended( $status['modes'] );
		$status['ready']       = '' !== $status['recommended'];
		unset( $status['standard'] );

		return $status;
	}

	/**
	 * Run a single scan on the specified path
	 *
	 * @param string|null $scan_path   Path to scan for PHP files.
	 * @param string|null $php_version Target PHP version for compatibility check.
	 * @return string Scan results or error message.
	 */
	public function run( $scan_path = null, $php_version = null ) {
		if ( ! $scan_path || ! file_exists( $scan_path ) ) {
			return "❌ No valid scan target selected.\n";
		}

		if ( ! $this->is_phpcs_available() ) {
			return "❌ Error: phpcs command not found. Please install PHP CodeSniffer first.\n";
		}

		$php_version = $php_version ? $php_version : get_option( 'phpcompat_checker_php_version', Targets::DEFAULT_TARGET );
		$command     = $this->build_command( array( $scan_path ), $php_version );

		$output      = array();
		$return_code = 0;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The low-memory engine runs phpcs as a separate process; arguments are escaped by CommandBuilder.
		exec( $command, $output, $return_code );

		$this->cleanup_temp_files();

		if ( $this->is_phpcs_failure( $return_code ) ) {
			return $this->format_phpcs_failure( $return_code, $output );
		}

		return implode( "\n", $output );
	}

	/**
	 * Get scan progress information and initialize server-side state
	 *
	 * @param string $scan_path         Path to scan for PHP files.
	 * @param int    $batch_size        Number of files per batch.
	 * @param array  $exclude_patterns  Patterns to exclude from scanning.
	 * @param string $mode              Scan mode id; Standard has no batch estimate.
	 * @param string $php_version       Target PHP version fixed in the session; '' = the saved option.
	 * @return array Scan progress information.
	 */
	public function get_scan_progress( $scan_path, $batch_size = 50, $exclude_patterns = array(), $mode = ScanModes::LOCAL, $php_version = '' ) {
		$file_manager = new FileManager();
		$files        = $file_manager->get_php_files( $scan_path, $exclude_patterns );
		$mode         = ScanModes::sanitize( $mode );

		if ( empty( $files ) ) {
			return array(
				'total_files'   => 0,
				'total_batches' => 0,
				'scan_id'       => null,
				'mode'          => $mode,
				'message'       => 'No PHP files found to scan.',
			);
		}

		$scan_session = new ScanSession();
		$scan_id      = $scan_session->create_session( $files, $batch_size, $exclude_patterns, $mode, $php_version );

		return array(
			'total_files'       => count( $files ),

			'estimated_batches' => ScanModes::STANDARD === $mode ? null : ceil( count( $files ) / $batch_size ),
			'scan_id'           => $scan_id,
			'mode'              => $mode,
		);
	}

	/**
	 * Get batch files from stored scan session
	 *
	 * @param string $scan_id      Scan session ID.
	 * @param int    $batch_number Batch number to retrieve.
	 * @return array Batch information including files and metadata.
	 */
	public function get_batch_files_from_scan( $scan_id, $batch_number ) {
		$scan_session = new ScanSession();
		return $scan_session->get_batch( $scan_id, $batch_number );
	}

	/**
	 * Scan a batch of files
	 *
	 * @param array  $files       Array of PHP files to scan.
	 * @param string $php_version Target PHP version for compatibility check.
	 * @param string $scan_id     Scan session the files belong to; '' when none.
	 * @return array Scan results including output and error counts.
	 */
	public function scan_batch( $files, $php_version, $scan_id = '' ) {
		if ( empty( $files ) ) {
			return array(
				'files'    => array(),
				'output'   => '✓ No files to scan in this batch.',
				'errors'   => 0,
				'warnings' => 0,
			);
		}

		$command = $this->build_command( $files, $php_version, array( 'scan_id' => (string) $scan_id ) );

		$output      = array();
		$return_code = 0;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The low-memory engine runs phpcs as a separate process; arguments are escaped by CommandBuilder.
		exec( $command, $output, $return_code );

		$this->cleanup_temp_files();

		if ( $this->is_phpcs_failure( $return_code ) ) {
			return array(
				'output'   => $this->format_phpcs_failure( $return_code, $output ),
				'errors'   => 0,
				'warnings' => 0,
				'failed'   => true,
			);
		}

		$output_text  = implode( "\n", $output );
		$error_counts = $this->parse_error_counts( $output_text );

		$output_text = $output_text ? $output_text : '✓ No PHP compatibility issues found in this batch.';

		return array(
			'output'   => $output_text,
			'errors'   => $error_counts['errors'],
			'warnings' => $error_counts['warnings'],
		);
	}

	/**
	 * Scan files in-process (Standard mode) until done or out of budget
	 *
	 * Unlike scan_batch() this may stop early: 'processed' says how many files
	 * from the front of $files were consumed (scanned or skipped), and the
	 * caller resumes after them.
	 *
	 * @param array                $files         PHP files to scan, in order.
	 * @param string               $php_version   Target PHP version.
	 * @param callable|null        $on_file_start Called with the index of each file before it is opened.
	 * @param InProcessRunner|null $runner        Engine; injectable for tests.
	 * @return array output, errors, warnings, processed, skipped, failed.
	 */
	public function scan_standard( $files, $php_version, $on_file_start = null, $runner = null ) {
		if ( empty( $files ) ) {
			return array(
				'output'    => '✓ No files to scan in this batch.',
				'errors'    => 0,
				'warnings'  => 0,
				'processed' => 0,
				'skipped'   => array(),
				'failed'    => false,
			);
		}

		$runner = $runner ? $runner : new InProcessRunner();
		$result = $runner->scan( $files, $php_version, $on_file_start );

		if ( '' === trim( $result['output'] ) ) {
			$result['output'] = '✓ No PHP compatibility issues found in this batch.';
		}

		return $result;
	}

	/**
	 * Whether a phpcs exit code means the run itself failed
	 *
	 * The phpcs CLI exits 0 when clean, 1 when findings were reported and 2 when
	 * findings were reported and some are fixable. Anything else (3 for a
	 * configuration or runtime error) means nothing was analysed.
	 *
	 * @param int $return_code Exit code from exec().
	 * @return bool True when the run failed rather than reporting findings.
	 */
	private function is_phpcs_failure( $return_code ) {
		return ! in_array( (int) $return_code, array( 0, 1, 2 ), true );
	}

	/**
	 * Build a user-facing message for a failed phpcs run
	 *
	 * @param int   $return_code Exit code from exec().
	 * @param array $output      Captured phpcs output lines.
	 * @return string Message describing the failure.
	 */
	private function format_phpcs_failure( $return_code, $output ) {
		$detail = trim( implode( "\n", $output ) );

		$message = sprintf(
			/* translators: %d: phpcs exit code. */
			__( '❌ phpcs could not run (exit code %d). No files were analysed, so this is not a clean result.', 'eli-php-compatibility-scanner' ),
			(int) $return_code
		);

		return '' !== $detail ? $message . "\n\n" . $detail : $message;
	}

	/**
	 * Scan directory in batches (legacy method)
	 *
	 * @param string $scan_path Path to scan for PHP files.
	 * @return array Batch scan results.
	 */
	public function scan_in_batches( $scan_path ) {
		$file_manager = new FileManager();
		$files        = $file_manager->get_php_files( $scan_path );

		if ( empty( $files ) ) {
			return array( 'message' => 'No PHP files found to scan.' );
		}

		$batch_size  = get_option( 'phpcompat_checker_batch_size', 50 );
		$php_version = get_option( 'phpcompat_checker_php_version', Targets::DEFAULT_TARGET );

		$batches = array_chunk( $files, $batch_size );
		$results = array();

		foreach ( $batches as $index => $batch ) {
			$batch_result = $this->scan_batch( $batch, $php_version );
			$results[]    = array(
				'batch'       => $index + 1,
				'files_count' => count( $batch ),
				'output'      => $batch_result['output'],
				'errors'      => $batch_result['errors'],
				'warnings'    => $batch_result['warnings'],
			);
		}

		return array( 'batches' => $results );
	}

	/**
	 * Test phpcs version command
	 *
	 * @param string $php_binary PHP binary path.
	 * @param string $phpcs_path PHPCS path.
	 * @return array Test results including command, success status, and output.
	 */
	private function test_phpcs_version( $php_binary, $phpcs_path ) {
		$is_windows = stripos( PHP_OS, 'WIN' ) === 0;
		$php_q      = $is_windows ? '"' . str_replace( '"', '""', $php_binary ) . '"' : escapeshellarg( $php_binary );
		$pcs_q      = $is_windows ? '"' . str_replace( '"', '""', $phpcs_path ) . '"' : escapeshellarg( $phpcs_path );
		$cmd        = $php_q . ' ' . $pcs_q . ' --version';

		$output      = array();
		$return_code = 0;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec, WordPress.PHP.NoSilencedErrors.Discouraged -- Version probe of the low-memory engine; paths are escaped above, and exec() warns where it is disabled.
		@exec( $cmd, $output, $return_code );

		$filtered = array_values(
			array_filter(
				$output,
				function ( $line ) {
					$line = trim( (string) $line );
					return '' !== $line && ! preg_match( '/^(X-Powered-By:|Content-type:)/i', $line );
				}
			)
		);

		return array(
			'cmd'     => $cmd,
			'success' => ( 0 === $return_code ),
			'output'  => implode( "\n", $filtered ),
		);
	}

	/**
	 * Build phpcs command for scanning files
	 *
	 * @param array  $paths       Array of file paths to scan.
	 * @param string $php_version Target PHP version for compatibility check.
	 * @param array  $context     {scan_id}: scan session of these files, '' when none.
	 * @return string Built command string.
	 */
	private function build_command( $paths, $php_version, $context = array() ) {
		$command_builder = new CommandBuilder( $this->use_global_phpcs );
		$command         = $command_builder->build( $paths, $php_version, $this->temp_file, $this->ruleset_file, $context );
		return $command;
	}

	/**
	 * Delete the file list and generated ruleset of the last phpcs run
	 *
	 * Runs after every exec(): a 3,000-file scan at batch 50 is 60 runs, and
	 * each one writes its own ruleset.
	 */
	private function cleanup_temp_files() {
		$file_manager = new FileManager();
		$file_manager->cleanup_temp_file( $this->temp_file );
		$file_manager->cleanup_temp_file( $this->ruleset_file );

		$this->temp_file    = null;
		$this->ruleset_file = null;
	}

	/**
	 * Check if phpcs is available
	 *
	 * @return bool True if phpcs is available, false otherwise.
	 */
	private function is_phpcs_available() {
		$plugin_dir      = dirname( dirname( __DIR__ ) );
		$command_builder = new CommandBuilder( $this->use_global_phpcs );
		$phpcs_path      = $command_builder->resolve_phpcs_path( $plugin_dir );
		return file_exists( $phpcs_path );
	}

	/**
	 * Parse error and warning counts from phpcs output
	 *
	 * @param string $output PHPCS output text.
	 * @return array Parsed error and warning counts.
	 */
	private function parse_error_counts( $output ) {
		$errors   = 0;
		$warnings = 0;

		$lines = explode( "\n", $output );
		foreach ( $lines as $line ) {
			if ( preg_match( '/FOUND (\d+) ERRORS? AND (\d+) WARNINGS?/i', $line, $matches ) ) {
				$errors   += (int) $matches[1];
				$warnings += (int) $matches[2];
			} elseif ( preg_match( '/FOUND (\d+) ERRORS?/i', $line, $matches ) ) {
				$errors += (int) $matches[1];
			} elseif ( preg_match( '/FOUND (\d+) WARNINGS?/i', $line, $matches ) ) {
				$warnings += (int) $matches[1];
			}
		}

		return array(
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}
}
