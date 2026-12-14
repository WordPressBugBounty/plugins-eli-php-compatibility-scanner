<?php
/**
 * AdminPage Class for PHP Compatibility Checker
 *
 * Handles the rendering of the admin interface for the PHP compatibility checker,
 * including scan options, target selection, and results display.
 *
 * @package EH\PHPCompatibilityChecker
 */

namespace EH\PHPCompatibilityChecker\Admin;

use EH\PHPCompatibilityChecker\Core\ScanModes;
use EH\PHPCompatibilityChecker\Core\Targets;

/**
 * AdminPage Class
 *
 * Renders the admin interface for PHP compatibility scanning.
 */
class AdminPage {

	/**
	 * Render the admin page with all UI elements
	 */
	public function render() {
		?>
		<div class="wrap">
			<h1><?php echo esc_html( __( 'PHP Compatibility Scanner', 'eli-php-compatibility-scanner' ) ); ?></h1>
			<?php
			/**
			 * Fires under the page heading, above the two-column layout.
			 *
			 * An add-on can print page-level navigation here; the free page
			 * prints nothing.
			 */
			do_action( 'phpcompat_checker_page_header' );

			/**
			 * Filters whether the scan UI starts hidden.
			 *
			 * An add-on that shows another view in the main column on load
			 * returns true, so the scan UI does not flash before its script
			 * runs. The scan scripts still boot while it is hidden.
			 *
			 * @param bool $hidden Default false.
			 */
			$phpcompat_scan_view_hidden = (bool) apply_filters( 'phpcompat_checker_scan_view_hidden', false );
			?>

			<?php

			?>
			<div class="phpcompat-layout">
				<div class="phpcompat-col-main">
					<div id="phpcompat-scan-view" class="phpcompat-scan-view"<?php echo $phpcompat_scan_view_hidden ? ' hidden' : ''; ?>>
					<p class="phpcompat-intro"><?php echo esc_html( __( 'Check your site plugins and themes for PHP version compatibility using PHPCompatibility.', 'eli-php-compatibility-scanner' ) ); ?></p>
					<!-- How to Use Section -->
			<div class="phpcompat-how-to-use">
				<h2 class="phpcompat-subheading">
					<span class="phpcompat-toggle-icon">▼</span>
					<?php echo esc_html( __( 'How to Use', 'eli-php-compatibility-scanner' ) ); ?>
				</h2>
				<div class="phpcompat-how-to-use-content">
					<ol>
						<li><strong>Select Targets:</strong> Choose which plugins and themes to scan by checking the boxes below.</li>
						<li><strong>Configure Options:</strong> Set your preferred PHP version, batch size, and report mode.</li>
						<li><strong>Start Scan:</strong> Click Start Scan to begin the compatibility check.</li>
						<li><strong>Review Results:</strong> Results will appear below each target with error counts and details.</li>
						<li><strong>Interpret Status:</strong>
							<span class="phpcompat-status-example">✅ No issues found</span> |
							<span class="phpcompat-status-example">❌ X errors found</span> |
							<span class="phpcompat-status-example">⚠️ Y warnings found</span>
						</li>
					</ol>
				</div>
			</div>

			<?php

			?>
			<div id="phpcompat-system-help" class="phpcompat-system-help" hidden>
				<p><?php echo esc_html( __( 'This site cannot run local scans. To see what is missing, click the Scan Mode button, select Low memory scan and open Details.', 'eli-php-compatibility-scanner' ) ); ?></p>
				<p>
					<?php
					printf(
						/* translators: %s: link to the support forum. */
						esc_html__( "%1\$s That's usually a setup issue rather than a limitation. Post those checks on the %2\$s and we'll help where we can.", 'eli-php-compatibility-scanner' ),
						'<strong>' . esc_html__( 'On a dev environment and sure this should run?', 'eli-php-compatibility-scanner' ) . '</strong>',
						'<a href="https://wordpress.org/support/plugin/eli-php-compatibility-scanner/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'support forum', 'eli-php-compatibility-scanner' ) . '</a>'
					);
					?>
				</p>
				<p>
					<?php
					printf(
						/* translators: %s: link to the paid edition. */
						esc_html__( 'Otherwise, scan from the cloud with %s, which does not need exec() on your server and can be used on live websites.', 'eli-php-compatibility-scanner' ),
						// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Anchor HTML escaped inside Promo with esc_url() and esc_html__().
						Promo::pro_link( 'system-check' )
					);
					?>
				</p>
			</div>

			<!-- Scan Options & Overview -->
			<div class="phpcompat-sticky-controls is-checking" aria-busy="true">
				<div class="phpcompat-sticky-header">
					<h2 class="phpcompat-subheading"><?php echo esc_html( __( 'Scan Options', 'eli-php-compatibility-scanner' ) ); ?></h2>
					<button type="button" id="phpcompat-pin-overview" class="phpcompat-pin-btn" title="<?php echo esc_attr( __( 'Pin this section to stay visible while scrolling', 'eli-php-compatibility-scanner' ) ); ?>">
						<span class="dashicons dashicons-admin-post phpcompat-pin-icon"></span>
					</button>
				</div>

				<?php

				?>
				<div class="phpcompat-options-skeleton">
					<p class="phpcompat-options-checking-note" role="status"><span class="spinner is-active" aria-hidden="true"></span><?php echo esc_html( __( 'Checking the best scan method for your server…', 'eli-php-compatibility-scanner' ) ); ?></p>
					<span class="phpcompat-skeleton-bars" aria-hidden="true">
						<span class="phpcompat-skeleton-bar phpcompat-skeleton-bar--mode"></span>
						<span class="phpcompat-skeleton-bar phpcompat-skeleton-bar--select"></span>
						<span class="phpcompat-skeleton-bar phpcompat-skeleton-bar--select"></span>
						<span class="phpcompat-skeleton-bar phpcompat-skeleton-bar--toggle"></span>
						<span class="phpcompat-skeleton-bar phpcompat-skeleton-bar--button"></span>
					</span>
				</div>

				<div class="phpcompat-options">
					<?php

					?>
					<div class="phpcompat-option-group phpcompat-mode-row">
						<label id="phpcompat-scan-mode-label"><?php echo esc_html( __( 'Scan Mode:', 'eli-php-compatibility-scanner' ) ); ?></label>
						<?php ?>
						<button type="button" id="phpcompat-mode-current" class="phpcompat-mode-current" aria-haspopup="dialog" title="<?php echo esc_attr( __( 'Change scan mode', 'eli-php-compatibility-scanner' ) ); ?>">
							<span class="screen-reader-text"><?php echo esc_html( __( 'Change scan mode. Current:', 'eli-php-compatibility-scanner' ) ); ?></span>
							<span class="phpcompat-mode-current-label"><?php echo esc_html( __( 'None', 'eli-php-compatibility-scanner' ) ); ?></span>
							<span class="dashicons dashicons-admin-generic phpcompat-mode-current-cog" aria-hidden="true"></span>
						</button>
						<input type="hidden" id="phpcompat-scan-mode" name="phpcompat-scan-mode" value="">
						<?php
						/**
						 * After the selected scan mode button, on
						 * the page rather than in the popup.
						 *
						 * For readouts that belong next to the active mode, such
						 * as a quota. A mode's own card goes on
						 * phpcompat_checker_scan_mode_cards instead.
						 */
						do_action( 'phpcompat_checker_scan_mode_after' );
						?>

						<div id="phpcompat-mode-picker-home" hidden>
							<?php $phpcompat_descriptions = ScanModes::descriptions(); ?>
							<div class="phpcompat-mode-picker" role="radiogroup" aria-label="<?php echo esc_attr( __( 'Scan modes', 'eli-php-compatibility-scanner' ) ); ?>" data-title="<?php echo esc_attr( __( 'Scan Mode', 'eli-php-compatibility-scanner' ) ); ?>" data-close-label="<?php echo esc_attr( __( 'Close', 'eli-php-compatibility-scanner' ) ); ?>" data-save-label="<?php echo esc_attr( __( 'Save', 'eli-php-compatibility-scanner' ) ); ?>">
								<?php foreach ( ScanModes::labels() as $phpcompat_mode => $phpcompat_label ) : ?>
									<div class="phpcompat-mode-card phpcompat-mode-card--<?php echo esc_attr( $phpcompat_mode ); ?>" data-mode="<?php echo esc_attr( $phpcompat_mode ); ?>">
										<label class="phpcompat-mode-card-main">
											<input type="radio" class="phpcompat-mode-radio" name="phpcompat-mode-choice" value="<?php echo esc_attr( $phpcompat_mode ); ?>">
											<span class="phpcompat-mode-card-body">
												<span class="phpcompat-mode-card-title"><?php echo esc_html( $phpcompat_label ); ?><span class="phpcompat-mode-badge" hidden><?php echo esc_html( __( 'Recommended', 'eli-php-compatibility-scanner' ) ); ?></span></span>
												<span class="phpcompat-mode-desc"><?php echo esc_html( $phpcompat_descriptions[ $phpcompat_mode ] ); ?></span>
												<span class="phpcompat-mode-reason" hidden></span>
											</span>
										</label>
										<?php if ( ScanModes::LOCAL === $phpcompat_mode ) : ?>
											<?php

											?>
											<div class="phpcompat-mode-details collapsed">
												<button type="button" class="phpcompat-mode-details-toggle" aria-expanded="false" aria-controls="phpcompat-mode-details-content"><span class="phpcompat-toggle-icon" aria-hidden="true">▼</span><?php echo esc_html( __( 'Details', 'eli-php-compatibility-scanner' ) ); ?></button>
												<div id="phpcompat-mode-details-content" class="phpcompat-mode-details-content">
													<pre id="phpcompat-system-check" class="phpcompat-output"><?php echo esc_html( __( 'Checking environment', 'eli-php-compatibility-scanner' ) ); ?></pre>
													<p class="phpcompat-recheck-row">
														<button type="button" class="button button-small phpcompat-recheck-system"><?php echo esc_html( __( 'Recheck system', 'eli-php-compatibility-scanner' ) ); ?></button>
														<span class="spinner" aria-hidden="true"></span>
													</p>
												</div>
											</div>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
								<?php
								/**
								 * Extra scan-mode cards, inside the popup.
								 *
								 * An add-on that scans some other way echoes its own
								 * card here, in the same markup as the core's above
								 * (<div class="phpcompat-mode-card" data-mode="…">
								 * holding a .phpcompat-mode-radio of that value), and
								 * registers the id on phpcompat_checker_scan_modes.
								 * With a listener here, the Cloud scan upsell card is
								 * not rendered.
								 */
								do_action( 'phpcompat_checker_scan_mode_cards' );
								?>
								<?php if ( ! has_action( 'phpcompat_checker_scan_mode_cards' ) ) : ?>
									<?php echo Promo::cloud_upsell_card(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Promo. ?>
								<?php endif; ?>
							</div>
						</div>
					</div>

					<div class="phpcompat-option-group">
						<label for="php-version"><?php echo esc_html( __( 'Target PHP Version:', 'eli-php-compatibility-scanner' ) ); ?></label>
						<?php

						$phpcompat_selected = Targets::sanitize( get_option( 'phpcompat_checker_php_version', Targets::DEFAULT_TARGET ) );
						?>
						<select id="php-version" name="php-version">
							<?php ?>
							<?php foreach ( array_reverse( Targets::ALL ) as $phpcompat_target ) : ?>
								<option value="<?php echo esc_attr( $phpcompat_target ); ?>" <?php selected( $phpcompat_selected, $phpcompat_target ); ?>>
									<?php
									/* translators: %s: PHP version number, e.g. 8.5. */
									echo esc_html( sprintf( __( 'PHP %s', 'eli-php-compatibility-scanner' ), $phpcompat_target ) );
									?>
								</option>
							<?php endforeach; ?>
						</select>
						<?php Tooltip::render( __( 'Select the PHP version you want to check compatibility against. The scan will identify code that may not work in this version.', 'eli-php-compatibility-scanner' ), __( 'Target PHP Version', 'eli-php-compatibility-scanner' ) ); ?>
					</div>

					<div class="phpcompat-option-group" id="phpcompat-batch-size-row">
						<label for="batch-size"><?php echo esc_html( __( 'Batch Size:', 'eli-php-compatibility-scanner' ) ); ?></label>
						<select id="batch-size" name="batch-size">
							<option value="10">10 files</option>
							<option value="25">25 files</option>
							<option value="50" selected>50 files</option>
							<option value="75">75 files</option>
							<option value="100">100 files</option>
						</select>
						<?php Tooltip::render( __( 'Number of files to process in each batch. Smaller batches use less memory but take longer to complete.', 'eli-php-compatibility-scanner' ), __( 'Batch Size', 'eli-php-compatibility-scanner' ) ); ?>
					</div>

					<div class="phpcompat-option-group phpcompat-option-toggle">
						<label for="skip-vendor">
							<input type="checkbox" id="skip-vendor" name="skip-vendor" value="1" checked>
							<span class="toggle-label"><?php echo esc_html( __( 'Skip third-party code', 'eli-php-compatibility-scanner' ) ); ?></span>
						</label>
						<?php

						Tooltip::render( __( 'Skip vendor/, vendor-prefixed/, freemius/ and node_modules/ folders at any depth. Third-party code is the plugin author\'s dependency, not yours, and it is usually the slowest part of a scan.', 'eli-php-compatibility-scanner' ), __( 'Skip third-party code', 'eli-php-compatibility-scanner' ) );
						?>
					</div>

					<div class="phpcompat-option-group">
						<button id="phpcompat-start-scan" class="button button-primary" disabled><?php echo esc_html( __( 'Start Scan', 'eli-php-compatibility-scanner' ) ); ?></button>
						<button id="phpcompat-stop-scan" class="button button-secondary" style="display: none;"><?php echo esc_html( __( 'Stop Scan', 'eli-php-compatibility-scanner' ) ); ?></button>
						<span id="phpcompat-scan-status" class="phpcompat-status"></span>
					</div>
				</div>

				<h3 class="phpcompat-subheading phpcompat-overview-heading"><?php echo esc_html( __( 'Scan Overview', 'eli-php-compatibility-scanner' ) ); ?></h3>
				<div id="phpcompat-overview-list" class="phpcompat-overview-list">
					<span class="phpcompat-overview-empty"><?php echo esc_html( __( 'No targets selected', 'eli-php-compatibility-scanner' ) ); ?></span>
				</div>
			</div>

			<h2 class="phpcompat-subheading"><?php echo esc_html( __( 'Targets', 'eli-php-compatibility-scanner' ) ); ?></h2>
					<div class="phpcompat-target-actions">
						<button type="button" id="phpcompat-select-all" class="button"><?php echo esc_html( __( 'Select All', 'eli-php-compatibility-scanner' ) ); ?></button>
						<button type="button" id="phpcompat-select-active" class="button"><?php echo esc_html( __( 'Select Active', 'eli-php-compatibility-scanner' ) ); ?></button>
					</div>
					<div id="phpcompat-targets" class="phpcompat-targets"></div>
					</div><!-- #phpcompat-scan-view -->

					<?php
					/**
					 * Fires in the main column, after the scan UI.
					 *
					 * An add-on can print further views here; the promo rail
					 * stays beside them.
					 */
					do_action( 'phpcompat_checker_main_after' );
					?>
				</div>

				<div class="phpcompat-col-rail">
					<?php Promo::render(); ?>
				</div>
			</div>
		</div>
		<?php
	}
}
