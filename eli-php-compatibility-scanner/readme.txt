=== Eli's PHP Compatibility Scanner ===
Contributors: eliehanna
Tags: php-compatibility, php-8, php-version, php-upgrade, compatibility
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A PHP compatibility checker for your plugins and themes. See which files and lines will break on PHP 8 before you upgrade.

== Description ==

Before you upgrade PHP, check your plugins and themes. The scanner reads their code and lists every file and line that will break, or start throwing warnings, on the PHP version you pick (7.4 to 8.5). It checks any plugin or theme installed on the site, including premium and custom ones.

It is a PHP compatibility checker built on PHP_CodeSniffer and the PHPCompatibility ruleset. It ships PHPCompatibility 10.0.0-alpha2 rather than the 2019 stable release, so syntax added up to PHP 8.5, such as typed class constants, dynamic class constant fetches and asymmetric property visibility, is recognised. Coverage of 8.5 is still filling in upstream, so it is strongest on 7.4 to 8.4. Functions your version of WordPress already provides for older PHP, such as `str_contains()`, are not reported.

PHP 8.2 stops receiving security fixes on 31 December 2026. If a site you look after still runs 8.2 or older, now is a good time to check what an upgrade would break.

**Where it runs**

The scanner has two ways to run and selects the one your server supports. **Low memory scan** runs PHP_CodeSniffer in a separate process through PHP's `exec()` function, which keeps its memory out of WordPress. Many managed hosts turn `exec()` off. **Standard scan** runs inside WordPress and works on most hosts, including managed hosting.

[PHP Compatibility Scanner Pro](https://coffeewp.dev/php-compatibility-scanner/?ref=cwpc-free-readme) adds scheduled scans after every update, email alerts, branded client reports and a detailed scan history. Pro is a separate plugin, available from coffeewp.dev.

**How it works**

PHP_CodeSniffer turns your code into PHP tokens instead of searching it as text. A function name inside a comment or a string is not reported, and each finding names the PHP version that deprecated or removed what your code uses.

**How to use**

1. Open **PHP Compatibility Scanner** in the WordPress admin menu
2. Wait a moment while the scanner checks which scan method your server supports
3. Select the **plugins and themes** you want to scan by checking their boxes
4. Configure your scan options:
   - **Scan Mode**: Low memory scan or Standard scan; the one your server supports is selected for you. Click the mode to change it; under Low memory scan, **Details** shows whether your server can run it
   - **Target PHP Version**: Choose the PHP version you want to test against (7.4 to 8.5)
   - **Batch Size**: Select how many files Low memory scan processes at once (default: 50 files)
   - **Skip third-party code**: Keep checked to skip `vendor/`, `vendor-prefixed/`, `freemius/` and `node_modules/` folders
5. Click **Start Scan** to begin the compatibility check
6. View results in real-time as each plugin or theme is scanned
7. Review any **errors** (❌) or **warnings** (⚠️) found in your code
8. Click on any target to expand and see detailed compatibility issues

== Installation ==

**Prerequisites**

* **PHP 7.4+**: Required for plugin operation
* **WordPress 5.8+**: Minimum WordPress version

**Setup Instructions**

1. **Download/Install** the plugin to your `wp-content/plugins/` directory
2. **Activate Plugin** in WordPress Admin → Plugins
3. **Open the scanner** via **PHP Compatibility Scanner** in the WordPress admin menu

**Note**: All required dependencies (PHP_CodeSniffer and PHPCompatibility) are included with the plugin, no additional setup required.

== Frequently Asked Questions ==

= What is this plugin for? =

It checks whether the plugins and themes on your site will work on a newer PHP version, before you or your host upgrade.

= Can I scan a site on managed hosting? =

Yes, with Standard scan, which runs inside WordPress.

= What PHP versions can I test against? =

PHP 7.4 through 8.5.

= How accurate are the results? =

The scan runs PHP_CodeSniffer with the PHPCompatibility standard, a ruleset maintained specifically to track what changed in each PHP release.

PHP_CodeSniffer parses your code into PHP tokens instead of searching it for text patterns, so every match is judged in context. A function name that appears inside a comment or a string is not reported, and a call is only flagged against the PHP versions that actually changed it. Scanners built on pattern matching cannot make that distinction, which is where both false alarms and missed issues come from.

= Which PHP version should I check against? =

The one your host will move you to. PHP 8.2 gets security fixes until 31 December 2026, PHP 8.3 until 31 December 2027, PHP 8.4 until 31 December 2028 and PHP 8.5 until 31 December 2029. Many hosts upgrade older sites automatically around those dates, so check before they do.

= Can I scan multiple plugins at once? =

Yes. Select as many plugins and themes as you like; they are scanned one after another.

= What if the scan takes too long? =

You can stop a long-running scan at any time. With Low memory scan, lowering the batch size also helps on servers with tight memory or execution limits. Standard scan sizes its own work to fit them.

= Are my files modified during scanning? =

No, your files are never modified. The plugin only reads your code to analyze it. Any temporary files created during scanning are automatically cleaned up.

== Screenshots ==

1. The system check confirms your setup can run a scan before you start.
2. Pick the plugins and themes to check and the PHP version you plan to move to.
3. Results for each plugin and theme, with the file, the line and what changed in PHP.
4. A finished scan with no issues found for the selected PHP version.

== Changelog ==

= 1.3.1 =
* Improved: smaller download; unused PHP_CodeSniffer files removed.

= 1.3.0 =
* New: scan for PHP 8.5.
* New: Standard scan, which runs inside WordPress and works on most hosts.
* Improved: updated PHPCompatibility ruleset with more PHP 8.3 and 8.4 checks.
* Improved: functions WordPress already provides for older PHP, such as `str_contains()`, are no longer reported.
* Fix: a scan that could not run is shown as failed, not "No issues found".

Older releases are listed in changelog.txt, included with the plugin.

== Upgrade Notice ==

= 1.3.1 =
Smaller download: unused PHP_CodeSniffer files are no longer included.

= 1.3.0 =
Adds PHP 8.5 scanning and a Standard scan mode that works on most hosts.

== Technical Details ==

**How the scan runs**

1. **Bundled dependencies**: PHP_CodeSniffer and the PHPCompatibility ruleset ship with the plugin
2. **Low memory scan**: PHPCS runs in a child process through PHP's `exec()`, in batches of 10 to 100 files
3. **Standard scan**: PHPCS runs inside the WordPress request, a few seconds at a time, and checks free memory before each file
4. **Server-side state**: file lists are stored in WordPress options to keep AJAX requests small
5. **Progressive UI**: batch results appear in real time, with stop and start controls

**Dependencies**

* **PHP_CodeSniffer**: 3.13.6 (static analysis engine)
* **PHPCompatibility**: 10.0.0-alpha2 (compatibility ruleset)
* **PHPCompatibilityParagonie**: 2.0.0-alpha2 (knows the sodium_compat and random_compat polyfills WordPress bundles)

**License**

GPLv2 or later, the same as WordPress core.
