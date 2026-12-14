<?php
/**
 * TimeBudget Class for PHP Compatibility Checker
 *
 * Elapsed-time guard for one in-process scan request.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * TimeBudget Class
 *
 * The in-process engine checks this between files and returns when it runs
 * out, so the client can resume. Pacing by time rather than file count is
 * what every in-process competitor converged on: a single file can be 25x
 * the mean (repo-root docs/no-exec-scan-mode-comparison.md, lines 455-459).
 */
class TimeBudget {

	/**
	 * Seconds one request may spend. Competitors cap at 8-20 s.
	 */
	const DEFAULT_SECONDS = 8;

	/**
	 * Seconds this request may run.
	 *
	 * @var float
	 */
	private $cap_seconds;

	/**
	 * When the budget started, in float seconds.
	 *
	 * @var float
	 */
	private $started_at;

	/**
	 * Returns the current time in float seconds.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Constructor
	 *
	 * @param int|float     $seconds            Requested cap.
	 * @param int|null      $max_execution_time Seconds; null reads the live ini value. 0 means none.
	 * @param float|null    $started_at         Start time; null uses REQUEST_TIME_FLOAT, so
	 *                                          WordPress's boot counts against the budget.
	 * @param callable|null $clock              Returns float seconds; null uses microtime(true).
	 */
	public function __construct( $seconds = self::DEFAULT_SECONDS, $max_execution_time = null, $started_at = null, $clock = null ) {
		$this->clock = $clock ? $clock : static function () {
			return microtime( true );
		};

		if ( null === $max_execution_time ) {
			$max_execution_time = (int) ini_get( 'max_execution_time' );
		}

		$cap = (float) $seconds;
		if ( (int) $max_execution_time > 0 ) {
			$cap = min( $cap, ( (int) $max_execution_time ) / 2 );
		}
		$this->cap_seconds = $cap;

		if ( null === $started_at ) {
			$started_at = isset( $_SERVER['REQUEST_TIME_FLOAT'] )
				? (float) $_SERVER['REQUEST_TIME_FLOAT']
				: (float) call_user_func( $this->clock );
		}
		$this->started_at = (float) $started_at;
	}

	/**
	 * Seconds this request may run.
	 *
	 * @return float
	 */
	public function cap_seconds() {
		return $this->cap_seconds;
	}

	/**
	 * Seconds spent since the budget started.
	 *
	 * @return float
	 */
	public function elapsed() {
		return (float) call_user_func( $this->clock ) - $this->started_at;
	}

	/**
	 * Seconds left before the cap.
	 *
	 * @return float Seconds left; never negative.
	 */
	public function remaining() {
		return max( 0.0, $this->cap_seconds - $this->elapsed() );
	}

	/**
	 * Whether the cap has been reached.
	 *
	 * @return bool
	 */
	public function expired() {
		return $this->elapsed() >= $this->cap_seconds;
	}
}
