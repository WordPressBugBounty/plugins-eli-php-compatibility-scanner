<?php
/**
 * Tooltip Class for PHP Compatibility Checker
 *
 * An info button that shows a short text on hover, focus or tap, in place of
 * a description paragraph under a setting.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Admin;

/**
 * Tooltip Class
 *
 * Prints the markup; assets/src/js/classes/Tooltip.js adds tap-to-pin for
 * touch screens, Escape to dismiss and edge flipping, and admin.scss styles
 * it. CSS alone already shows the text on hover and keyboard focus.
 *
 * Text only. A tooltip closes when the pointer leaves it, so a link or button
 * inside one is unreliable to reach: anything to click stays on the page.
 */
final class Tooltip {

	/**
	 * Running count, for unique bubble ids within a page.
	 *
	 * @var int
	 */
	private static $count = 0;

	/**
	 * Print a tooltip.
	 *
	 * @param string $text  Plain text shown in the bubble.
	 * @param string $label What the tooltip is about, for the button's
	 *                      accessible name ("About Scan history"). Optional.
	 * @return void
	 */
	public static function render( $text, $label = '' ) {
		++self::$count;
		$id   = 'phpcompat-tip-' . self::$count;
		$name = '' === $label
			? __( 'More information', 'eli-php-compatibility-scanner' )
			/* translators: %s: name of the setting the tooltip explains. */
			: sprintf( __( 'About %s', 'eli-php-compatibility-scanner' ), $label );
		?>
		<span class="phpcompat-tip">
			<button type="button" class="phpcompat-tip-button" aria-label="<?php echo esc_attr( $name ); ?>" aria-describedby="<?php echo esc_attr( $id ); ?>">
				<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
			</button>
			<span class="phpcompat-tip-bubble" id="<?php echo esc_attr( $id ); ?>" role="tooltip"><?php echo esc_html( $text ); ?></span>
		</span>
		<?php
	}

	/**
	 * A tooltip as a string, for building it into other markup.
	 *
	 * @param string $text  Plain text shown in the bubble.
	 * @param string $label What the tooltip is about. Optional.
	 * @return string
	 */
	public static function html( $text, $label = '' ) {
		ob_start();
		self::render( $text, $label );

		return (string) ob_get_clean();
	}
}
