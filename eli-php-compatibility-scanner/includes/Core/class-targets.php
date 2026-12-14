<?php
/**
 * Targets Class for PHP Compatibility Checker
 *
 * The PHP versions the scanner offers as scan targets.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * Targets Class
 *
 * Single client-side source for the scan-target list: the admin dropdown,
 * the save-options allowlist and the Pro pre-upload check all read it, so a
 * version cannot be offered in the UI and rejected on save.
 *
 * The server's PCSRV_SUPPORTED_TARGETS stays authoritative and separate on
 * purpose — it is a different plugin, deployed independently, and it must be
 * able to reject a target a stale client still offers.
 */
class Targets {

	/**
	 * Scan targets, oldest first. Order is the dropdown order.
	 *
	 * 8.5 is included because PHPCompatibility 10.0.0-alpha2 carries its rules
	 * (a non-zero number of '8.5' table entries plus
	 * Classes/NewStaticAvizPropertiesSniff) and because phpcs acts on them:
	 * array_first(), array_last() and `private(set) static` are reported at
	 * targets BELOW 8.5 and silent at testVersion 8.5. Note the direction —
	 * a New*Found sniff fires when the target predates the symbol, so picking
	 * 8.5 does not "report 8.5 issues", it stops reporting them.
	 *
	 * Coverage is partial: alpha2 catches 8.5's new functions and static
	 * asymmetric visibility, but not the pipe operator, #[\NoDiscard],
	 * the (void) cast or IMAGETYPE_HEIF. Measured 2026-11-26.
	 *
	 * 8.6 is deliberately ABSENT. alpha2 carries zero '8.6' entries, yet phpcs
	 * accepts `testVersion 8.6` silently and reports nothing — offering it
	 * would return an empty scan that looks like a pass. Add it only once the
	 * pinned PHPCompatibility actually carries 8.6 rules; TargetsTest fails
	 * when that becomes true.
	 *
	 * @var string[]
	 */
	const ALL = array( '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5' );

	/**
	 * Target used when the option is unset or invalid.
	 *
	 * 8.4 rather than 8.5: the default should be where hosts actually are,
	 * not the newest selectable option. Only applies when
	 * phpcompat_checker_php_version is unset, so stored values are untouched.
	 *
	 * Keep assets/src/js/classes/OptionsManager.js in step — it carries its
	 * own copy of this default for the pre-fetch render.
	 *
	 * Named DEFAULT_TARGET, not DEFAULT: "default" is a reserved word as a
	 * class constant name before PHP 8.0, and the plugin supports 7.4.
	 *
	 * @var string
	 */
	const DEFAULT_TARGET = '8.4';

	/**
	 * Whether a value is an offered scan target.
	 *
	 * @param mixed $version Candidate version.
	 * @return bool True when it is offered.
	 */
	public static function is_valid( $version ) {
		return is_string( $version ) && in_array( $version, self::ALL, true );
	}

	/**
	 * A target coerced to an offered one.
	 *
	 * Mirrors the rest of handle_save_options: never error, always fall back.
	 *
	 * @param mixed $version Candidate version.
	 * @return string An offered target.
	 */
	public static function sanitize( $version ) {
		return self::is_valid( $version ) ? $version : self::DEFAULT_TARGET;
	}
}
