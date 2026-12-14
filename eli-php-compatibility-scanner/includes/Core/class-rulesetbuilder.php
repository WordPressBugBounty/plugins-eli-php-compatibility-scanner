<?php
/**
 * RulesetBuilder Class for PHP Compatibility Checker
 *
 * Generates the per-scan PHPCS ruleset: PHPCompatibility, minus the findings
 * the running WordPress already polyfills.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Core;

/**
 * RulesetBuilder Class
 *
 * Writes a WordPress-aware PHPCompatibility ruleset to a temp file.
 *
 * Why not reference PHPCompatibilityWP: it excludes every polyfill the NEWEST
 * WordPress ships, so on a WP 6.5 site it hides array_find() (polyfilled only
 * since 6.8) — a fatal on PHP 8.3 the scan would then never report. And PHPCS
 * excludes are one-way: a later <rule ref> for the same code does not
 * re-enable it, so "PHPCompatibilityWP, then re-include the newer codes" is a
 * silent no-op. See repo-root decisions.md (2026-11-24).
 */
class RulesetBuilder {

	/**
	 * Standard to pass when no ruleset file could be written.
	 */
	const FALLBACK_STANDARD = 'PHPCompatibility';

	/**
	 * Paragonie sodium_compat ruleset (includes random_compat). Unconditional:
	 * WordPress bundles sodium_compat since 5.2 and the plugin requires 5.8.
	 * Referenced, never copied — with random_compat it carries 222 excludes and
	 * 34 exclude-patterns that move whenever upstream does.
	 */
	const SODIUM_COMPAT_STANDARD = 'PHPCompatibilityParagonieSodiumCompat';

	/**
	 * WordPress polyfills for PHP functions and constants, with the WordPress
	 * version that introduced each one.
	 *
	 * Source: the comments in phpcompatibility/phpcompatibility-wp
	 * 3.0.0-alpha2, PHPCompatibilityWP/ruleset.xml, which give the WP version
	 * for every polyfill in wp-includes/compat.php. Re-check this table
	 * whenever the PHPCompatibility pin in composer.json moves.
	 *
	 * Omitted on purpose: polyfills for PHP <= 7.3 (hash_hmac, json_*,
	 * hash_equals, is_iterable, is_countable, array_key_first/last,
	 * IMAGETYPE_WEBP, spl_autoload_*, JsonSerializable, array_replace_recursive).
	 * A New*Found sniff only fires when the target is BELOW the PHP version that
	 * introduced the symbol, and 7.4 is the lowest target the plugin offers.
	 * For the same reason upstream's "removed in WP X" notes are irrelevant:
	 * every polyfill WordPress later removed is for a PHP <= 7.1 symbol.
	 *
	 * The 'php' column is documentation only. Excluding a code that cannot fire
	 * at the chosen target is a no-op, so gating on the target buys nothing.
	 * The 8.5 rows are live today: array_first() is reported at every target
	 * up to and including 8.4.
	 *
	 * WP versions are major.minor on purpose: WordPress reports a .0 release as
	 * "6.8", and version_compare('6.8', '6.8.0') is -1.
	 *
	 * The IMAGETYPE_AVIF and IMAGETYPE_HEIF rows are inert under PHPCompatibility
	 * 10.0.0-alpha2, which does not know those constants yet (it knows IMG_AVIF).
	 * Kept so they start working when upstream adds them.
	 *
	 * @var array[]
	 */
	const WP_POLYFILLS = array(
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.str_containsFound',
			'php'  => '8.0',
			'wp'   => '5.9',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.str_starts_withFound',
			'php'  => '8.0',
			'wp'   => '5.9',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.str_ends_withFound',
			'php'  => '8.0',
			'wp'   => '5.9',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_is_listFound',
			'php'  => '8.1',
			'wp'   => '6.5',
		),
		array(
			'code' => 'PHPCompatibility.Constants.NewConstants.imagetype_avifFound',
			'php'  => '8.1',
			'wp'   => '6.5',
		),
		array(
			'code' => 'PHPCompatibility.Constants.NewConstants.img_avifFound',
			'php'  => '8.1',
			'wp'   => '6.5',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_findFound',
			'php'  => '8.4',
			'wp'   => '6.8',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_find_keyFound',
			'php'  => '8.4',
			'wp'   => '6.8',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_anyFound',
			'php'  => '8.4',
			'wp'   => '6.8',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_allFound',
			'php'  => '8.4',
			'wp'   => '6.8',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_firstFound',
			'php'  => '8.5',
			'wp'   => '6.9',
		),
		array(
			'code' => 'PHPCompatibility.FunctionUse.NewFunctions.array_lastFound',
			'php'  => '8.5',
			'wp'   => '6.9',
		),
		array(
			'code' => 'PHPCompatibility.Constants.NewConstants.imagetype_heifFound',
			'php'  => '8.5',
			'wp'   => '6.9',
		),
	);

	/**
	 * File manager used to write the ruleset temp file.
	 *
	 * @var FileManager
	 */
	private $file_manager;

	/**
	 * Constructor
	 *
	 * @param FileManager|null $file_manager Temp-file writer; injectable for tests.
	 */
	public function __construct( $file_manager = null ) {
		$this->file_manager = $file_manager ? $file_manager : new FileManager();
	}

	/**
	 * Write the ruleset for a WordPress version to a temp file.
	 *
	 * The caller owns the returned file and must delete it after phpcs exits.
	 *
	 * @param string|null $wp_version WordPress version to gate the polyfill
	 *                                excludes on; null means the running site.
	 * @return string Absolute path to the ruleset (.xml), or '' if it could not
	 *                be written — the caller then falls back to FALLBACK_STANDARD.
	 */
	public function build( $wp_version = null ) {
		if ( null === $wp_version ) {
			$wp_version = $this->detect_wp_version();
		}

		$xml  = $this->render( $this->excluded_codes( $wp_version ) );
		$path = $this->file_manager->create_temp_file( $xml, 'ruleset_', 'xml' );

		return $path ? $path : '';
	}

	/**
	 * Read the running WordPress version.
	 *
	 * @return string WordPress version, or '' when it cannot be determined.
	 */
	private function detect_wp_version() {
		global $wp_version;

		if ( is_string( $wp_version ) && '' !== $wp_version ) {
			return $wp_version;
		}

		return function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '';
	}

	/**
	 * Sniff codes this WordPress version already polyfills.
	 *
	 * An unrecognised version excludes nothing: reporting a polyfilled function
	 * is a false positive, hiding an unpolyfilled one is a fatal on upgrade.
	 *
	 * @param string $wp_version WordPress version.
	 * @return string[] Sniff codes to exclude.
	 */
	private function excluded_codes( $wp_version ) {
		if ( ! is_string( $wp_version ) || ! preg_match( '/^\d+\.\d+/', $wp_version ) ) {
			return array();
		}

		$codes = array();
		foreach ( self::WP_POLYFILLS as $row ) {
			if ( version_compare( $wp_version, $row['wp'], '>=' ) ) {
				$codes[] = $row['code'];
			}
		}

		return $codes;
	}

	/**
	 * Render the ruleset XML.
	 *
	 * Order matters: the Paragonie reference comes first and our excludes on
	 * the second PHPCompatibility reference accumulate on top of its own.
	 *
	 * @param string[] $excluded_codes Sniff codes to exclude.
	 * @return string Ruleset XML.
	 */
	private function render( $excluded_codes ) {
		$lines = array(
			'<?xml version="1.0"?>',
			'<ruleset name="PHPCompatScannerWP">',
			"\t<description>PHPCompatibility minus what this site's WordPress polyfills.</description>",
			"\t" . '<rule ref="' . self::SODIUM_COMPAT_STANDARD . '"/>',
			"\t" . '<rule ref="PHPCompatibility">',
		);

		foreach ( $excluded_codes as $code ) {
			$lines[] = "\t\t" . '<exclude name="' . htmlspecialchars( $code, ENT_QUOTES | ENT_XML1, 'UTF-8' ) . '"/>';
		}

		$lines[] = "\t</rule>";

		$lines[] = "\t" . '<rule ref="PHPCompatibility.Extensions.RemovedExtensions">';
		$lines[] = "\t\t<properties>";
		$lines[] = "\t\t\t" . '<property name="functionWhitelist" type="array">';
		$lines[] = "\t\t\t\t" . '<element value="mysql_to_rfc3339"/>';
		$lines[] = "\t\t\t</property>";
		$lines[] = "\t\t</properties>";
		$lines[] = "\t</rule>";
		$lines[] = '</ruleset>';

		return implode( "\n", $lines ) . "\n";
	}
}
