<?php
/**
 * MemoryBudget Class for PHP Compatibility Checker
 *
 * Predicts whether one more file fits in the request's remaining memory.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * MemoryBudget Class
 *
 * The in-process engine asks this before opening each file. A child process
 * gets a fresh memory_limit; a WordPress request does not, so a file that will
 * not fit must be refused before PHP runs out mid-file and white-screens.
 */
class MemoryBudget {

	/**
	 * Predicted peak memory per byte of source.
	 *
	 * Tidyleaf's flat estimate. Airworthy measured a median of ~165x and up to
	 * ~380x. A documented compromise, not a law: repo-root
	 * docs/no-exec-scan-mode-comparison.md, lines 460-463.
	 */
	const BYTES_PER_SOURCE_BYTE = 250;

	/**
	 * Limit in bytes; -1 when unlimited or unreadable.
	 *
	 * @var int
	 */
	private $limit_bytes;

	/**
	 * Returns the bytes currently held.
	 *
	 * @var callable
	 */
	private $usage_reader;

	/**
	 * Constructor
	 *
	 * @param string|null   $memory_limit memory_limit ini value; null reads the live one.
	 * @param callable|null $usage_reader Returns bytes in use; null uses memory_get_usage(true).
	 */
	public function __construct( $memory_limit = null, $usage_reader = null ) {
		$this->limit_bytes  = self::parse_limit( null === $memory_limit ? ini_get( 'memory_limit' ) : $memory_limit );
		$this->usage_reader = $usage_reader ? $usage_reader : static function () {
			return memory_get_usage( true );
		};
	}

	/**
	 * Parse a memory_limit value to bytes.
	 *
	 * Anything that does not come out positive (-1, '', garbage) means
	 * unlimited: refusing every file because the limit could not be read is
	 * worse than trusting PHP's own limit.
	 *
	 * @param mixed $value memory_limit ini value.
	 * @return int Bytes, or -1 for unlimited.
	 */
	public static function parse_limit( $value ) {
		$bytes = wp_convert_hr_to_bytes( (string) $value );

		return $bytes > 0 ? (int) $bytes : -1;
	}

	/**
	 * Whether PHP runs without a memory limit.
	 *
	 * @return bool
	 */
	public function is_unlimited() {
		return $this->limit_bytes < 0;
	}

	/**
	 * The memory limit.
	 *
	 * @return int Bytes, or -1 for unlimited.
	 */
	public function limit_bytes() {
		return $this->limit_bytes;
	}

	/**
	 * Bytes left before the limit.
	 *
	 * Measured against memory_get_usage(true), which counts allocator chunks
	 * that never shrink. That overstates use, so the estimate errs towards
	 * refusing; the engine then stops the request rather than skipping, and
	 * the next request starts with fresh memory.
	 *
	 * @return int
	 */
	public function headroom_bytes() {
		if ( $this->is_unlimited() ) {
			return PHP_INT_MAX;
		}

		return $this->limit_bytes - (int) call_user_func( $this->usage_reader );
	}

	/**
	 * Predicted peak cost of scanning a file.
	 *
	 * @param int $filesize Source size in bytes.
	 * @return int
	 */
	public function estimate_for( $filesize ) {
		return max( 0, (int) $filesize ) * self::BYTES_PER_SOURCE_BYTE;
	}

	/**
	 * Whether a file of this size is predicted to fit.
	 *
	 * @param int $filesize Source size in bytes.
	 * @return bool
	 */
	public function can_afford( $filesize ) {
		if ( $this->is_unlimited() ) {
			return true;
		}

		return $this->estimate_for( $filesize ) <= $this->headroom_bytes();
	}
}
