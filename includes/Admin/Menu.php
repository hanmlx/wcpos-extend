<?php
/**
 * Admin chrome: remove the upgrade pitches that no longer apply.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\Admin;

\defined( 'ABSPATH' ) || die;

/**
 * Takes the "Upgrade to Pro" item out of the POS admin submenu.
 *
 * The plugin-row link needs no work here: Free adds it only when the Pro VERSION constant is
 * absent, and License\Edition declares that constant. The SUBMENU item has no such guard — Free
 * rewrites $submenu[ PLUGIN_NAME ][0] to "Upgrade to Pro" unconditionally and points it at its
 * upgrade landing page. On a site that already behaves as Pro, that is a dead end the owner will
 * click, so it goes.
 *
 * Timing: Free fires `wcpos_register_pos_admin` at the very end of register_pos_admin(), after
 * the submenu has been rewritten. Hooking that action means we edit the final state, not a
 * mid-build one, and we never touch Free's own arrays before it is done with them.
 */
final class Menu {
	/** Register the hooks. */
	public static function register(): void {
		\add_action( 'wcpos_register_pos_admin', array( __CLASS__, 'drop_upgrade_item' ), 20, 1 );
	}

	/**
	 * Remove the "Upgrade to Pro" submenu entry.
	 *
	 * @param mixed $menus Menu ids Free passed to the action; unused here.
	 */
	public static function drop_upgrade_item( $menus = null ): void {
		global $submenu;

		$parent = 'woocommerce-pos';
		if ( empty( $submenu[ $parent ] ) || ! \is_array( $submenu[ $parent ] ) ) {
			return;
		}

		foreach ( $submenu[ $parent ] as $index => $item ) {
			if ( ! \is_array( $item ) || ! isset( $item[0] ) ) {
				continue;
			}
			// Match the label, not the index: Free's own menu_order() reshuffles indexes.
			if ( \stripos( (string) $item[0], 'Upgrade' ) === false ) {
				continue;
			}
			unset( $submenu[ $parent ][ $index ] );
		}

		// Keep the array a list: WordPress walks it with a plain foreach, but a hole in the
		// indexes would confuse anything that reads $submenu[$parent][0] (Free's menu_order does).
		$submenu[ $parent ] = \array_values( $submenu[ $parent ] );
	}
}
