<?php
/**
 * Plugin Name: Entry Judging for Gravity Forms
 * Description: Blind, anonymous judging of Gravity Forms entries. Designated judges score submissions with identifying fields hidden, and each judge's score is stored independently.
 * Version:     1.7.0
 * Author:      Add-A-Site Apps
 * Author URI:  https://addasitebuilders.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: entry-judging-for-gravity-forms
 * Requires at least: 5.9
 * Requires PHP: 7.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Config
 * ---------------------------------------------------------------------- */
define( 'EJGF_VERSION', '1.7.0' );
define( 'EJGF_META_PREFIX', '_ejgf_score_' );
define( 'EJGF_ABSTAIN_VALUE', 'abstain' );   // sentinel stored instead of a numeric score: judge recused (conflict of interest)
define( 'EJGF_JUDGE_CAP', 'ejgf_judge' );    // capability that grants access to the scoring screen
define( 'EJGF_MENU_SLUG', 'entry-judging' );
define( 'EJGF_OPTION', 'ejgf_settings' );
define( 'EJGF_ARCHIVE_OPTION', 'ejgf_archives' ); // saved rankings snapshots — see includes/class-ejgf-archive.php
define( 'EJGF_PLUGIN_FILE', __FILE__ );
define( 'EJGF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'EJGF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Translations are loaded automatically by WordPress.org for hosted plugins
// (since WP 4.6), so no manual textdomain loading is needed here.

/* -------------------------------------------------------------------------
 * Includes: public API/helpers, then the feature classes and container.
 * ---------------------------------------------------------------------- */
require_once EJGF_PLUGIN_DIR . 'includes/functions.php';

// Pro bridge — tiny helper layer (Pro detection, upgrade URL, upsell panel).
// Holds NO licensing logic: licensing lives entirely in the paid add-on.
require_once EJGF_PLUGIN_DIR . 'includes/pro-bridge.php';

require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-settings.php';
require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-admin.php';
require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-judges.php';
require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-results.php';
require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-judging.php';
require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-archive.php';
require_once EJGF_PLUGIN_DIR . 'includes/class-ejgf-plugin.php';

/* -------------------------------------------------------------------------
 * Activation / uninstall: manage the judge capability and stored settings.
 *
 * Kept as simple global callbacks (defined in includes/functions.php):
 * register_activation_hook() and register_uninstall_hook() are finicky with
 * object methods, so the destructive paths stay functional and obvious.
 * ---------------------------------------------------------------------- */
register_activation_hook( __FILE__, 'ejgf_activate' );
register_uninstall_hook( __FILE__, 'ejgf_uninstall' );

/* -------------------------------------------------------------------------
 * Bootstrap
 *
 * ejgf() returns the single plugin container. Feature classes register their
 * own hooks in their constructors, so instantiating the container here (at
 * load time) preserves the exact hook-registration timing of the previous
 * procedural version.
 * ---------------------------------------------------------------------- */
function ejgf() {
	static $plugin = null;
	if ( null === $plugin ) {
		$plugin = new EJGF_Plugin();
	}
	return $plugin;
}

ejgf();
