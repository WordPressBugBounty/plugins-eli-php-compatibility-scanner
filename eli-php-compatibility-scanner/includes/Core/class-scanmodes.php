<?php
/**
 * ScanModes Class for PHP Compatibility Checker
 *
 * The scan modes this plugin can run itself, their copy, and which of them the
 * current server supports.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * ScanModes Class
 *
 * One source for the mode ids, labels and descriptions, read by the admin
 * page, the save-options allowlist and the preflight payload.
 *
 * Two modes, two engines, deliberately paced differently (repo-root
 * decisions.md, phase 4): Low memory runs phpcs in a child process through
 * exec() and batches by file count; Standard runs phpcs inside the request
 * and batches by elapsed time with a memory check per file.
 */
class ScanModes {

	/**
	 * The EXEC engine, labelled "Low memory scan".
	 *
	 * Both free modes run locally; this id predates the second one. Do not
	 * rename it to fix the wording: the stored phpcompat_checker_scan_mode
	 * option, the phpcompat_checker_scan_modes filter and the client all key
	 * off it.
	 */
	const LOCAL = 'local';

	/**
	 * The in-process engine, labelled "Standard scan".
	 */
	const STANDARD = 'standard';

	/**
	 * Modes this plugin runs itself, in display order.
	 *
	 * @return string[]
	 */
	public static function free_modes() {
		return array( self::LOCAL, self::STANDARD );
	}

	/**
	 * Button label per mode.
	 *
	 * @return array<string, string>
	 */
	public static function labels() {
		return array(
			self::LOCAL    => __( 'Low memory scan', 'eli-php-compatibility-scanner' ),
			self::STANDARD => __( 'Standard scan', 'eli-php-compatibility-scanner' ),
		);
	}

	/**
	 * Description shown under the buttons while the mode is active.
	 *
	 * @return array<string, string>
	 */
	public static function descriptions() {
		return array(
			self::LOCAL    => __( 'Uses less memory inside WordPress. Best for hosts with a low PHP memory limit. Needs exec() enabled on your server.', 'eli-php-compatibility-scanner' ),
			self::STANDARD => __( 'Scans your plugins and themes inside WordPress.', 'eli-php-compatibility-scanner' ),
		);
	}

	/**
	 * Coerce a submitted value to a mode this plugin runs.
	 *
	 * @param mixed $mode Submitted mode id.
	 * @return string A free mode id; LOCAL when the value is not one.
	 */
	public static function sanitize( $mode ) {
		return in_array( $mode, self::free_modes(), true ) ? $mode : self::LOCAL;
	}

	/**
	 * Whether exec() can be called on this server.
	 *
	 * PHP 8 removes a disabled function from the function table, so
	 * function_exists() is the reliable half; the disable_functions read
	 * covers PHP 7.4.
	 *
	 * @return bool
	 */
	public static function exec_enabled() {
		if ( ! function_exists( 'exec' ) ) {
			return false;
		}

		$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );

		return ! in_array( 'exec', $disabled, true );
	}

	/**
	 * Per-mode availability from the system-check status.
	 *
	 * @param array $status Scanner::check_system_requirements() fields, plus
	 *                      'standard' => array('available' => bool, 'reason' => string)
	 *                      from InProcessRunner::availability().
	 * @return array<string, array{available: bool, reason: string}>
	 */
	public static function availability( $status ) {
		$local_available = ! empty( $status['execEnabled'] )
			&& ! empty( $status['phpBinaryExists'] )
			&& ! empty( $status['phpcsExists'] )
			&& ! empty( $status['phpcsVersionOk'] );

		$local_reason = '';
		if ( ! $local_available ) {
			$local_reason = empty( $status['execEnabled'] )
				? __( 'Not available: exec() is disabled on this server.', 'eli-php-compatibility-scanner' )
				: __( 'Not available: phpcs could not be run on this server.', 'eli-php-compatibility-scanner' );
		}

		$standard = isset( $status['standard'] ) && is_array( $status['standard'] ) ? $status['standard'] : array();

		return array(
			self::LOCAL    => array(
				'available' => $local_available,
				'reason'    => $local_reason,
			),
			self::STANDARD => array(
				'available' => ! empty( $standard['available'] ),
				'reason'    => isset( $standard['reason'] ) ? (string) $standard['reason'] : '',
			),
		);
	}

	/**
	 * The mode to select when the stored one cannot run.
	 *
	 * Low memory first: when exec() works it keeps phpcs's memory out of the
	 * WordPress request (14 MB against 234 MB measured, repo-root
	 * docs/no-exec-scan-mode-comparison.md).
	 *
	 * @param array $availability Result of availability().
	 * @return string Mode id, or '' when no mode can run.
	 */
	public static function recommended( $availability ) {
		foreach ( self::free_modes() as $mode ) {
			if ( ! empty( $availability[ $mode ]['available'] ) ) {
				return $mode;
			}
		}

		return '';
	}
}
