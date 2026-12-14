<?php
/**
 * InProcessRunner Class for PHP Compatibility Checker
 *
 * Runs PHP_CodeSniffer inside the WordPress request: the Standard scan engine,
 * for hosts where exec() is disabled.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * InProcessRunner Class
 *
 * Productionised from bench_run_inprocess_reuse() in repo-root
 * tools/no-exec-bench/bench.php, which produced findings identical to the
 * exec engine across a 99-plugin corpus. Config and Ruleset are built once per
 * request and every file goes through its own LocalFile.
 *
 * What exec gets for free and this class has to do itself (repo-root
 * docs/no-exec-scan-mode-comparison.md, "not optional" list):
 * - stop on a time budget and let the client resume;
 * - refuse a file predicted not to fit in the remaining memory;
 * - clear PHPCSUtils' static caches after every file;
 * - refuse to run when another plugin has already loaded its own PHPCS.
 *
 * Output is phpcs's own "full" text report, the same text the exec engine
 * prints, so the client and Scanner's counting need no second format.
 */
class InProcessRunner {

	/**
	 * Report width. What exec gets: without a tty, stty fails and phpcs falls
	 * back to 80.
	 */
	const REPORT_WIDTH = 80;

	/**
	 * PHPCS's own autoloader, relative to the plugin directory.
	 *
	 * Never vendor/autoload.php: Composer's autoloader is excluded from the
	 * shipped build (VENDOR_EXCLUDES in scripts/package.js). PHPCS finds
	 * PHPCSUtils and the standards through installed_paths without it.
	 */
	const AUTOLOADER = 'vendor/squizlabs/php_codesniffer/autoload.php';

	/**
	 * Classes whose origin tells whose PHPCS is loaded.
	 */
	const PHPCS_CLASSES = array( 'PHP_CodeSniffer\Autoload', 'PHP_CodeSniffer\Config' );

	/**
	 * PHPCSUtils caches that grow for the life of the process.
	 */
	const CACHES = array( 'PHPCSUtils\Internal\Cache', 'PHPCSUtils\Internal\NoFileCache' );

	/**
	 * Skip reason for a file predicted not to fit in memory.
	 */
	const SKIP_MEMORY = 'memory';

	/**
	 * Prefix of the single-use directory each boot builds its ruleset in.
	 * See isolate_ruleset().
	 */
	const RULESET_DIR_PREFIX = 'standard-';

	/**
	 * The message exec's Runner records for a file whose processing threw.
	 */
	const INTERNAL_ERROR_PREFIX = 'An error occurred during processing; checking has been aborted. The error message was: ';

	/**
	 * Builds the ruleset phpcs is booted with.
	 *
	 * @var RulesetBuilder
	 */
	private $ruleset_builder;

	/**
	 * Decides whether the next file fits in the memory left.
	 *
	 * @var MemoryBudget
	 */
	private $memory_budget;

	/**
	 * Ends the request before its time runs out.
	 *
	 * @var TimeBudget
	 */
	private $time_budget;

	/**
	 * PHPCS Config for the current scan() call.
	 *
	 * @var \PHP_CodeSniffer\Config|null
	 */
	protected $config = null;

	/**
	 * PHPCS Ruleset for the current scan() call.
	 *
	 * @var \PHP_CodeSniffer\Ruleset|null
	 */
	protected $ruleset = null;

	/**
	 * Constructor
	 *
	 * @param RulesetBuilder|null $ruleset_builder Ruleset generator; injectable for tests.
	 * @param MemoryBudget|null   $memory_budget   Per-file memory check; injectable for tests.
	 * @param TimeBudget|null     $time_budget     Request time guard; injectable for tests.
	 */
	public function __construct( $ruleset_builder = null, $memory_budget = null, $time_budget = null ) {
		$this->ruleset_builder = $ruleset_builder ? $ruleset_builder : new RulesetBuilder();
		$this->memory_budget   = $memory_budget ? $memory_budget : new MemoryBudget();
		$this->time_budget     = $time_budget ? $time_budget : new TimeBudget();
	}

	/**
	 * Whether this engine can run on this site, and why not.
	 *
	 * Cheap: file checks and the collision guard. Memory is not checked here;
	 * the per-file check handles it, and preflight does not get the raised
	 * limit the scan request does.
	 *
	 * @return array{available: bool, reason: string}
	 */
	public static function availability() {
		$plugin_dir = self::plugin_dir();
		$missing    = ! file_exists( $plugin_dir . DIRECTORY_SEPARATOR . self::AUTOLOADER );

		foreach ( CommandBuilder::STANDARD_PACKAGES as $package ) {
			if ( ! is_dir( $plugin_dir . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $package ) ) ) {
				$missing = true;
			}
		}

		if ( $missing ) {
			return array(
				'available' => false,
				'reason'    => __( "Not available: PHP_CodeSniffer is missing from this plugin's files.", 'eli-php-compatibility-scanner' ),
			);
		}

		$foreign = self::foreign_phpcs_file();
		if ( '' !== $foreign ) {
			return array(
				'available' => false,
				'reason'    => self::conflict_reason( $foreign ),
			);
		}

		return array(
			'available' => true,
			'reason'    => '',
		);
	}

	/**
	 * File a PHPCS class was loaded from, when that is not our vendor/.
	 *
	 * Two copies of PHPCS cannot share a process: whichever loads first wins
	 * and the other's sniffs fatal (measured: "Undefined constant
	 * PHP_CodeSniffer\Util\Tokens::OO_SCOPE_TOKENS"). Refusing is the good
	 * outcome. With exec() the question never arises.
	 *
	 * @return string Path, or '' when PHPCS is ours or not loaded.
	 */
	public static function foreign_phpcs_file() {
		$vendor = self::plugin_dir() . DIRECTORY_SEPARATOR . 'vendor';

		foreach ( self::PHPCS_CLASSES as $class ) {
			if ( ! class_exists( $class, false ) ) {
				continue;
			}

			$file = ( new \ReflectionClass( $class ) )->getFileName();
			if ( is_string( $file ) && ! self::is_inside_dir( $file, $vendor ) ) {
				return $file;
			}
		}

		return '';
	}

	/**
	 * Whether a file path lies under a directory.
	 *
	 * @param string    $file             File path.
	 * @param string    $dir              Directory path.
	 * @param bool|null $case_insensitive Compare without case; null means "on Windows".
	 * @return bool
	 */
	public static function is_inside_dir( $file, $dir, $case_insensitive = null ) {
		$file = wp_normalize_path( (string) $file );
		$dir  = trailingslashit( wp_normalize_path( (string) $dir ) );

		if ( null === $case_insensitive ) {
			$case_insensitive = '\\' === DIRECTORY_SEPARATOR;
		}

		if ( $case_insensitive ) {
			$file = strtolower( $file );
			$dir  = strtolower( $dir );
		}

		return 0 === strpos( $file, $dir );
	}

	/**
	 * Scan files in order until done, out of time, or out of memory.
	 *
	 * Always makes progress: the first file is either scanned or skipped, so a
	 * client resuming at "offset + processed" can never loop on one file.
	 *
	 * @param string[]      $files         Absolute paths, in scan order.
	 * @param string        $php_version   Target PHP version (testVersion).
	 * @param callable|null $on_file_start Called with the 0-based index just before a file is opened.
	 * @return array{output: string, errors: int, warnings: int, processed: int, skipped: array, failed: bool}
	 */
	public function scan( $files, $php_version, $on_file_start = null ) {
		$result = array(
			'output'    => '',
			'errors'    => 0,
			'warnings'  => 0,
			'processed' => 0,
			'skipped'   => array(),
			'failed'    => false,
		);

		$foreign = self::foreign_phpcs_file();
		if ( '' !== $foreign ) {
			return $this->failure( $result, '❌ ' . self::conflict_reason( $foreign ) );
		}

		try {
			$this->boot( $php_version );
		} catch ( \Throwable $e ) {
			return $this->failure(
				$result,
				__( '❌ The scanner could not start in this request. No files were analysed, so this is not a clean result.', 'eli-php-compatibility-scanner' )
					. "\n\n" . $e->getMessage()
			);
		}

		$output = '';
		foreach ( array_values( (array) $files ) as $index => $path ) {
			if ( $index > 0 && $this->time_budget->expired() ) {
				break;
			}

			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- filesize() warns on an unreadable file; 0 is then a safe estimate.
			if ( ! $this->memory_budget->can_afford( (int) @filesize( $path ) ) ) {

				if ( $index > 0 ) {
					break;
				}

				$result['skipped'][] = array(
					'file'   => $path,
					'reason' => self::SKIP_MEMORY,
				);
				/* translators: %s: absolute path of the skipped file. */
				$output .= "\n" . sprintf( __( 'Skipped (not enough free memory to scan it safely): %s', 'eli-php-compatibility-scanner' ), $path ) . "\n";
				++$result['processed'];
				continue;
			}

			if ( $on_file_start ) {
				call_user_func( $on_file_start, $index );
			}

			$scanned             = $this->scan_file( $path );
			$output             .= $scanned['output'];
			$result['errors']   += $scanned['errors'];
			$result['warnings'] += $scanned['warnings'];
			++$result['processed'];
		}

		$this->config  = null;
		$this->ruleset = null;

		$result['output'] = $output;

		return $result;
	}

	/**
	 * Process one file. A seam for tests.
	 *
	 * @param \PHP_CodeSniffer\Files\LocalFile $file File to process.
	 * @return void
	 */
	protected function process_one( $file ) {
		$file->process();
	}

	/**
	 * Load PHPCS and build Config + Ruleset for this request.
	 *
	 * @param string $php_version Target PHP version.
	 * @return void
	 * @throws \Throwable When PHPCS cannot be loaded or the ruleset is invalid.
	 */
	private function boot( $php_version ) {
		$plugin_dir = self::plugin_dir();

		require_once $plugin_dir . DIRECTORY_SEPARATOR . self::AUTOLOADER;

		if ( ! defined( 'PHP_CODESNIFFER_CBF' ) ) {
			define( 'PHP_CODESNIFFER_CBF', false );
		}
		if ( ! defined( 'PHP_CODESNIFFER_VERBOSITY' ) ) {
			define( 'PHP_CODESNIFFER_VERBOSITY', 0 );
		}

		class_exists( '\PHP_CodeSniffer\Util\Tokens' );

		self::reset_run_statics();

		$ruleset_dir  = '';
		$ruleset_file = $this->isolate_ruleset( $this->ruleset_builder->build(), $ruleset_dir );

		try {
			$standard = $ruleset_file ? $ruleset_file : RulesetBuilder::FALLBACK_STANDARD;

			$this->config = new \PHP_CodeSniffer\Config(
				array(
					'-q',
					'--standard=' . $standard,
					'--runtime-set',
					'installed_paths',
					CommandBuilder::installed_paths( $plugin_dir ),
					'--runtime-set',
					'testVersion',
					(string) $php_version,
					'--extensions=php',
				),
				false
			);

			$this->ruleset = new \PHP_CodeSniffer\Ruleset( $this->config );
		} finally {

			if ( $ruleset_file ) {
				( new FileManager() )->cleanup_temp_file( $ruleset_file );
			}
			if ( '' !== $ruleset_dir && is_dir( $ruleset_dir ) ) {
				@rmdir( $ruleset_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local temp dir, best effort; emptied above. WP_Filesystem may require credentials and would break the scan.
			}
		}
	}

	/**
	 * Move the generated ruleset into a private, single-use directory.
	 *
	 * PHPCS registers the directory of a top-level ruleset as an autoloader
	 * search path (Ruleset.php:200) and probes it for ANY unresolved class
	 * for the rest of the process (autoload.php:122-134; the namespace is no
	 * barrier). In a child process that exited with the run, that never
	 * mattered. In a WordPress request it would make the shared, writable
	 * uploads/phpcompat-temp/ an include path. A random directory that boot()
	 * deletes as soon as the Ruleset is built leaves that path empty.
	 *
	 * @param string $ruleset_file Path RulesetBuilder wrote, or ''.
	 * @param string $ruleset_dir  Receives the directory to remove, or ''.
	 * @return string Path of the moved ruleset, or '' to use the fallback
	 *                standard (the original file is removed either way).
	 */
	private function isolate_ruleset( $ruleset_file, &$ruleset_dir ) {
		$ruleset_dir = '';
		if ( ! $ruleset_file ) {
			return '';
		}

		$file_manager = new FileManager();
		$dir          = $file_manager->create_temp_directory() . '/' . self::RULESET_DIR_PREFIX . bin2hex( random_bytes( 8 ) );

		if ( ! wp_mkdir_p( $dir ) ) {
			$file_manager->cleanup_temp_file( $ruleset_file );
			return '';
		}

		$moved = $dir . '/ruleset.xml';
		if ( ! @rename( $ruleset_file, $moved ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.rename_rename -- Local temp file, failure handled below. WP_Filesystem may require credentials and would break the scan.
			$file_manager->cleanup_temp_file( $ruleset_file );
			@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Local temp dir, best effort. WP_Filesystem may require credentials and would break the scan.
			return '';
		}

		$ruleset_dir = $dir;

		return $moved;
	}

	/**
	 * Clear per-run state PHPCS and PHPCompatibility keep in statics.
	 *
	 * Both assume one run per process, which a CLI child guarantees and a PHP
	 * process scanning twice does not:
	 * - Config::$overriddenDefaults makes a second Config silently ignore
	 *   --extensions and friends (Plugin Check clears it for the same reason);
	 * - ScannedCode caches the first testVersion it reads, so a second scan at
	 *   another target would report against the first one's.
	 * One target per AJAX request makes both moot in production; PHPUnit and
	 * any future multi-target request are what this protects.
	 *
	 * @return void
	 */
	private static function reset_run_statics() {
		self::reset_static( 'PHP_CodeSniffer\Config', 'overriddenDefaults', array() );
		self::reset_static( 'PHPCompatibility\Helpers\ScannedCode', 'testVersion', null );
		self::reset_static( 'PHPCompatibility\Helpers\ScannedCode', 'testVersions', null );
	}

	/**
	 * Set a static property, private or not, if its class is loaded.
	 *
	 * @param string $class_name Class name.
	 * @param string $property   Static property name.
	 * @param mixed  $value      New value.
	 * @return void
	 */
	private static function reset_static( $class_name, $property, $value ) {
		if ( ! class_exists( $class_name, false ) ) {
			return;
		}

		$reflection = new \ReflectionClass( $class_name );
		if ( ! $reflection->hasProperty( $property ) ) {
			return;
		}

		$static = $reflection->getProperty( $property );
		if ( PHP_VERSION_ID < 80100 ) {
			$static->setAccessible( true );
		}
		$static->setValue( null, $value );
	}

	/**
	 * Scan one file and render its report.
	 *
	 * Mirrors exec's Runner::processFile(): PHP errors become exceptions, and
	 * a file whose processing throws gets an Internal.Exception error on line
	 * 1. Unlike exec, an Error (not just an Exception) is recorded the same
	 * way, so one file cannot end a whole scan.
	 *
	 * @param string $path Absolute file path.
	 * @return array{output: string, errors: int, warnings: int}
	 */
	private function scan_file( $path ) {
		$file = null;

		$resolved = \PHP_CodeSniffer\Util\Common::realpath( $path );
		$path     = false === $resolved ? $path : $resolved;

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Isolates phpcs's own notices; restored in finally.
		set_error_handler(
			static function ( $code, $message, $error_file, $line ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Reads the level only, to honour @-silenced calls; nothing is changed.
				if ( 0 === ( error_reporting() & $code ) ) {
					return true;
				}

				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Caught below; the text becomes scan output, inserted as text, never as HTML.
				throw new \RuntimeException( "$message in $error_file on line $line" );
			}
		);

		try {
			$file = new \PHP_CodeSniffer\Files\LocalFile( $path, $this->ruleset, $this->config );
			$this->process_one( $file );
		} catch ( \Throwable $e ) {
			if ( ! $file ) {
				return array(
					'output'   => "\nFILE: " . $path . "\n" . self::INTERNAL_ERROR_PREFIX . $e->getMessage() . "\n",
					'errors'   => 1,
					'warnings' => 0,
				);
			}

			$file->addErrorOnLine( self::INTERNAL_ERROR_PREFIX . $e->getMessage() . self::origin_of( $e ), 1, 'Internal.Exception' );
		} finally {
			restore_error_handler();
		}

		$report = $this->prepare_file_report( $file );
		$output = $this->render( $file, $report );
		$counts = array(
			'output'   => $output,
			'errors'   => (int) $file->getErrorCount(),
			'warnings' => (int) $file->getWarningCount(),
		);

		/**
		 * Fires after the in-process engine scans one file.
		 *
		 * @param array  $report {filename, errors, warnings, fixable, messages[line][column][] = {message, source, severity, fixable, type}}.
		 * @param string $path   Absolute path as phpcs reports it.
		 */
		do_action( 'phpcompat_checker_file_report', $report, $path );

		$file->cleanUp();
		unset( $file );
		self::clear_caches();

		return $counts;
	}

	/**
	 * Render a file's report exactly as the exec engine's output shows it.
	 *
	 * Reports\Full prints the block phpcs prints; Reporter is not used because
	 * its constructor leaves a tempnam() file behind. Colours are stripped as
	 * Reporter::printReport() would, line endings and trailing whitespace are
	 * normalised as exec()'s output array is.
	 *
	 * @param \PHP_CodeSniffer\Files\File $file   Processed file.
	 * @param array                       $report The file's prepare_file_report() data.
	 * @return string
	 */
	private function render( $file, array $report ) {
		$level = ob_get_level();
		ob_start();
		try {
			( new \PHP_CodeSniffer\Reports\Full() )->generateFileReport( $report, $file, false, self::REPORT_WIDTH );
		} finally {
			$text = '';
			while ( ob_get_level() > $level ) {
				$text = (string) ob_get_clean() . $text;
			}
		}

		$text  = \PHP_CodeSniffer\Util\Common::stripColors( $text );
		$lines = explode( "\n", str_replace( "\r\n", "\n", $text ) );

		return implode( "\n", array_map( 'rtrim', $lines ) );
	}

	/**
	 * Port of Reporter::prepareFileReport() (PHPCS 3.13).
	 *
	 * @param \PHP_CodeSniffer\Files\File $file Processed file.
	 * @return array Report data in the shape Reports\Full expects.
	 */
	private function prepare_file_report( $file ) {
		$report = array(
			'filename' => $file->getFilename(),
			'errors'   => $file->getErrorCount(),
			'warnings' => $file->getWarningCount(),
			'fixable'  => $file->getFixableCount(),
			'messages' => array(),
		);

		if ( 0 === $report['errors'] && 0 === $report['warnings'] ) {
			return $report;
		}

		$messages = array();

		foreach ( $file->getErrors() as $line => $line_errors ) {
			foreach ( $line_errors as $column => $column_errors ) {
				$messages[ $line ][ $column ] = self::typed( $column_errors, 'ERROR' );
			}
			ksort( $messages[ $line ] );
		}

		foreach ( $file->getWarnings() as $line => $line_warnings ) {
			foreach ( $line_warnings as $column => $column_warnings ) {
				$typed = self::typed( $column_warnings, 'WARNING' );

				$messages[ $line ][ $column ] = isset( $messages[ $line ][ $column ] )
					? array_merge( $typed, $messages[ $line ][ $column ] )
					: $typed;
			}
			ksort( $messages[ $line ] );
		}

		ksort( $messages );
		$report['messages'] = $messages;

		return $report;
	}

	/**
	 * Tag raw PHPCS messages with their type.
	 *
	 * @param array  $items Messages for one line and column.
	 * @param string $type  ERROR or WARNING.
	 * @return array
	 */
	private static function typed( $items, $type ) {
		$typed = array();
		foreach ( $items as $item ) {
			$typed[] = array(
				'message'  => $item['message'],
				'source'   => $item['source'],
				'severity' => $item['severity'],
				'fixable'  => $item['fixable'],
				'type'     => $type,
			);
		}

		return $typed;
	}

	/**
	 * Which sniff an exception came from, worded as exec's Runner words it.
	 *
	 * @param \Throwable $e The exception.
	 * @return string Suffix for the error message, or ''.
	 */
	private static function origin_of( $e ) {
		$sniff_step = null;
		$next_step  = null;

		foreach ( $e->getTrace() as $step ) {
			if ( ! isset( $step['file'] ) ) {
				continue;
			}

			if ( null !== $sniff_step ) {
				$next_step = $step;
				break;
			}

			if ( 'Sniff.php' === substr( $step['file'], -9 ) ) {
				$sniff_step = $step;
			}
		}

		if ( null === $sniff_step ) {
			return '';
		}

		$sniff = '';
		if ( $next_step && isset( $next_step['class'] ) && 'Sniff' === substr( $next_step['class'], -5 ) ) {
			try {
				$sniff = 'the ' . \PHP_CodeSniffer\Util\Common::getSniffCode( $next_step['class'] ) . ' sniff';
			} catch ( \InvalidArgumentException $ignored ) {
				$sniff = '';
			}
		}

		if ( '' === $sniff ) {
			$sniff = substr( strrchr( str_replace( '\\', '/', $sniff_step['file'] ), '/' ), 1 );
		}

		return sprintf( "\nThe error originated in %s on line %s.", $sniff, $sniff_step['line'] );
	}

	/**
	 * Empty PHPCSUtils' static caches.
	 *
	 * They grow for the life of the process: harmless in a child process that
	 * exits, a leak in a request that scans hundreds of files.
	 *
	 * @return void
	 */
	private static function clear_caches() {
		foreach ( self::CACHES as $cache ) {
			if ( class_exists( $cache, false ) ) {
				$cache::clear();
			}
		}
	}

	/**
	 * Mark a result as a run that analysed nothing.
	 *
	 * @param array  $result  Result skeleton.
	 * @param string $message User-facing explanation.
	 * @return array
	 */
	private function failure( $result, $message ) {
		$result['output'] = $message;
		$result['failed'] = true;

		return $result;
	}

	/**
	 * User-facing reason for a PHPCS collision, naming the other plugin.
	 *
	 * @param string $file Path the foreign PHPCS class came from.
	 * @return string
	 */
	private static function conflict_reason( $file ) {
		$file    = wp_normalize_path( $file );
		$plugins = trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) );
		$owner   = $file;

		if ( self::is_inside_dir( $file, $plugins ) ) {
			$owner = strtok( substr( $file, strlen( $plugins ) ), '/' );
		}

		return sprintf(
			/* translators: %s: folder of the plugin that loaded PHP_CodeSniffer, or its file path. */
			__( 'Not available: another plugin (%s) has already loaded its own copy of PHP_CodeSniffer. Deactivate it while scanning.', 'eli-php-compatibility-scanner' ),
			$owner
		);
	}

	/**
	 * The plugin root directory.
	 *
	 * @return string Plugin root directory.
	 */
	private static function plugin_dir() {
		return dirname( dirname( __DIR__ ) );
	}
}
