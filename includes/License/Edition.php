<?php
/**
 * The Pro edition constants.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\License;

\defined( 'ABSPATH' ) || die;

/**
 * Defines the constants WCPOS Free tests for directly, where a filter cannot reach.
 *
 * Free asks two different questions and only one of them is filterable:
 *
 *   1. wcpos_is_pro_active()  ->  apply_filters( 'wcpos_is_pro_active', defined( ... ) )
 *      Filterable. License\Pro_Flag handles it. Covers every server branch that asks
 *      "is this Pro" (report scope gate, template lookup, analytics edition).
 *
 *   2. defined( 'WCPOS\\WooCommercePOSPro\\VERSION' )  ->  not filterable at all
 *      Used where Free wants to know whether the Pro PLUGIN is installed, not whether the
 *      site behaves as Pro. Three sites matter:
 *        - Admin\\Plugins::plugin_action_links()  hides the plugin-row "Upgrade to Pro" link
 *        - Admin\\Menu                              hides the POS submenu "Upgrade to Pro" item
 *        - API\\V2\\Site / Templates\\Frontend        publish wcpos_pro_version
 *      So without these constants the shop owner keeps staring at an upgrade pitch on a
 *      site that already behaves as Pro.
 *
 * SAFETY (see 自建Pro方案.md §3, trap 1): Free's Activator::pro_version_check() deactivates
 * any plugin that declares WCPOS\\WooCommercePOSPro\\Activator with a VERSION below
 * MIN_PRO_VERSION (1.8.7). We therefore define VERSION and PLUGIN_PATH only, and never
 * Activator or PLUGIN_FILE. VERSION is pinned above MIN_PRO_VERSION regardless.
 */
final class Edition {
	/** Must be >= WCPOS\\WooCommercePOS\\MIN_PRO_VERSION (1.8.7). Pinned high on purpose. */
	public const PRO_VERSION = '2.0.99';

	/** Whether the constants are already in place. */
	private static $defined = false;

	/** Declare the edition constants, once, before anything reads them. */
	public static function define_constants(): void {
		if ( self::$defined ) {
			return;
		}
		self::$defined = true;

		// Another plugin (the real Pro, or a sibling build of this one) may have declared them.
		// Whichever loaded first wins: redefining a constant is a fatal in PHP 8.
		if ( ! \defined( 'WCPOS\\WooCommercePOSPro\\VERSION' ) ) {
			\define( 'WCPOS\\WooCommercePOSPro\\VERSION', self::PRO_VERSION );
		}
		if ( ! \defined( 'WCPOS\\WooCommercePOSPro\\PLUGIN_PATH' ) ) {
			// Templates::get_virtual_template_path() reads this for the TEMPLATE_PLUGIN_PRO
			// branch, which then looks for templates/ inside it.
			\define( 'WCPOS\\WooCommercePOSPro\\PLUGIN_PATH', \WCPOS\Extend\PLUGIN_PATH );
		}
	}

	/**
	 * Whether the constants are defined, for a status report.
	 */
	public static function is_defined(): bool {
		return \defined( 'WCPOS\\WooCommercePOSPro\\VERSION' )
			&& \defined( 'WCPOS\\WooCommercePOSPro\\PLUGIN_PATH' );
	}
}
