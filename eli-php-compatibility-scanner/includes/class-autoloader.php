<?php
/**
 * Autoloader Class for PHP Compatibility Checker
 *
 * Handles automatic class loading for the PHP compatibility checker plugin
 * using PSR-4 autoloading standards with WordPress naming conventions.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker;

/**
 * Autoloader class for handling class file loading.
 */
class Autoloader {

	/**
	 * Register the autoloader with PHP.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload callback function.
	 *
	 * @param string $class_name The fully-qualified class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		$prefix   = 'EH\\PHPCompatibilityChecker\\';
		$base_dir = __DIR__ . '/';

		if ( strncmp( $prefix, $class_name, strlen( $prefix ) ) === 0 ) {
			$relative_class = substr( $class_name, strlen( $prefix ) );

			$file_mappings = array(
				'Plugin'                => 'class-plugin.php',
				'Admin\\AdminPage'      => 'Admin/class-adminpage.php',
				'Admin\\Promo'          => 'Admin/class-promo.php',
				'Admin\\Tooltip'        => 'Admin/class-tooltip.php',
				'Ajax\\AjaxHandler'     => 'Ajax/class-ajaxhandler.php',
				'Core\\CommandBuilder'  => 'Core/class-commandbuilder.php',
				'Core\\FileManager'     => 'Core/class-filemanager.php',
				'Core\\InProcessRunner' => 'Core/class-inprocessrunner.php',
				'Core\\MemoryBudget'    => 'Core/class-memorybudget.php',
				'Core\\RulesetBuilder'  => 'Core/class-rulesetbuilder.php',
				'Core\\Scanner'         => 'Core/class-scanner.php',
				'Core\\ScanModes'       => 'Core/class-scanmodes.php',
				'Core\\ScanSession'     => 'Core/class-scansession.php',
				'Core\\Targets'         => 'Core/class-targets.php',
				'Core\\TimeBudget'      => 'Core/class-timebudget.php',
			);

			if ( isset( $file_mappings[ $relative_class ] ) ) {
				$file = $base_dir . $file_mappings[ $relative_class ];
				if ( file_exists( $file ) ) {
					require $file;
					return;
				}
			}

			$file = $base_dir . 'class-' . strtolower( str_replace( '\\', '-', $relative_class ) ) . '.php';
			if ( file_exists( $file ) ) {
				require $file;
				return;
			}

			$file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';
			if ( file_exists( $file ) ) {
				require $file;
				return;
			}
		}
	}
}
