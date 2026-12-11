<?php
/**
 * Plugin Name:       WCPOS Extend
 * Plugin URI:        https://github.com/hanmlx/wcpos-extend
 * Description:       Self-hosted Pro-class capabilities for WCPOS Free. Consumes only WCPOS Free's public seams, so the Free plugin stays a pristine upstream mirror.
 * Version:           0.1.0
 * Author:            hanmlx
 * Text Domain:       wcpos-extend
 * Domain Path:       /languages
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, woocommerce-pos
 * License:           GPL-3.0+
 * License URI:       http://www.gnu.org/licenses/gpl-3.0.txt
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend;

\defined( 'ABSPATH' ) || die;

// The Free plugin's namespace. Every reference below is guarded, because the Free plugin
// may be deactivated, mid-update (its folder is briefly renamed aside) or a different version.
const FREE_NAMESPACE = 'WCPOS\\WooCommercePOS';

if ( ! \defined( __NAMESPACE__ . '\\VERSION' ) ) {
	\define( __NAMESPACE__ . '\\VERSION', '0.1.0' );
}
if ( ! \defined( __NAMESPACE__ . '\\PLUGIN_FILE' ) ) {
	\define( __NAMESPACE__ . '\\PLUGIN_FILE', plugin_basename( __FILE__ ) );
}
if ( ! \defined( __NAMESPACE__ . '\\PLUGIN_PATH' ) ) {
	\define( __NAMESPACE__ . '\\PLUGIN_PATH', trailingslashit( plugin_dir_path( __FILE__ ) ) );
}
if ( ! \defined( __NAMESPACE__ . '\\PLUGIN_URL' ) ) {
	\define( __NAMESPACE__ . '\\PLUGIN_URL', trailingslashit( plugin_dir_url( __FILE__ ) ) );
}

/**
 * Whether WCPOS Free is loaded far enough for our seams to exist.
 *
 * Free bails out of its own bootstrap when Pro is active, and during a plugin update its
 * class files are briefly absent, so "the plugin is in active_plugins" is not proof.
 */
function free_is_available(): bool {
	// Classes live in the namespace; the public helper functions are GLOBAL with a wcpos_ prefix
	// (includes/wcpos-functions.php declares no namespace). Getting this wrong is silent: the
	// class check passes and the function check fails, so the add-on quietly does nothing.
	return \class_exists( '\\' . FREE_NAMESPACE . '\\Bootstrap' )
		&& \function_exists( 'wcpos_is_pro_active' );
}

/**
 * PSR-4 autoloader for this plugin's own classes.
 *
 * There is no Composer step: the plugin is a handful of files, and an autoloader keeps a missing
 * or renamed class a catchable "not found" instead of a fatal at include time.
 */
\spl_autoload_register(
	static function ( string $class ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== \strpos( $class, $prefix ) ) {
			return;
		}
		$relative = \substr( $class, \strlen( $prefix ) );
		$path     = __DIR__ . '/includes/' . \str_replace( '\\', '/', $relative ) . '.php';
		if ( \is_readable( $path ) ) {
			require_once $path;
		}
	}
);

require_once __DIR__ . '/includes/Bootstrap.php';

// Every seam is registered on plugins_loaded@20: after Free's own Activator::init() (priority 10)
// has constructed Init and armed the free-tier option filter, and early enough that
// wcpos_register_settings_sections (which fires on the FIRST settings read, lazily) still sees us.
\add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! free_is_available() ) {
			// Free is absent or still loading its own classes. Say so once, in admin, and do nothing:
			// a fatal here would take the whole site down for a plugin that is only an enhancement.
			\add_action(
				'admin_notices',
				static function (): void {
					if ( ! \current_user_can( 'activate_plugins' ) ) {
						return;
					}
					echo '<div class="notice notice-warning"><p>';
					echo \esc_html__( 'WCPOS Extend is inactive: WCPOS (the free plugin) must be installed and active first.', 'wcpos-extend' );
					echo '</p></div>';
				}
			);
			return;
		}

		Bootstrap::instance()->boot();
	},
	20
);
