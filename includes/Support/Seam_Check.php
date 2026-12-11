<?php
/**
 * Seam health: does every hook this add-on depends on still exist?
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\Support;

\defined( 'ABSPATH' ) || die;

/**
 * The compatibility guard behind the "keep receiving upstream updates" promise.
 *
 * Every seam here is a published extension point, but a rename in a future WCPOS release would
 * silently turn a feature off — no fatal, no notice, just a callback that stopped running. This
 * class answers one question per seam so an upgrade can be checked in seconds instead of
 * discovered by a merchant.
 *
 * A seam passes only when BOTH ends are intact:
 *   - upstream: the WCPOS extension point is still there (its class/function/constant exists);
 *   - ours:     our registration is still attached to it (or the effect it produces is visible).
 *
 * Checking only the first misses the failure that actually bites (our callback registered at the
 * wrong time). Checking only the second passes on a site where Free never loaded.
 *
 * Pure read: registers nothing, writes nothing.
 */
final class Seam_Check {
	/** Both ends intact. */
	public const OK = 'ok';
	/** The upstream extension point is gone: renamed, removed, or Free did not load. */
	public const MISSING = 'missing';
	/** Upstream is there, but our registration is not — usually a hook-timing change. */
	public const DRIFT = 'drift';

	/**
	 * Every seam this add-on uses.
	 *
	 * Each entry declares two probes: `upstream` (is the extension point still there?) and
	 * `ours` (did our registration take?). `probe` overrides both with one combined answer, for
	 * seams whose health is an observable effect rather than a hook entry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function seams(): array {
		$hooks = array(
			'is_pro_filter' => array(
				'kind'    => 'filter',
				'name'    => 'wcpos_is_pro_active',
				'used_by' => __( 'Server-side edition flag', 'wcpos-extend' ),
				'note'    => __( 'Free applies this filter over defined( Pro VERSION ).', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \function_exists( 'wcpos_is_pro_active' );
				},
				'ours'    => static function (): bool {
					return \has_filter( 'wcpos_is_pro_active', '__return_true' );
				},
			),
			'rest_index' => array(
				'kind'    => 'filter',
				'name'    => 'rest_index',
				'used_by' => __( 'License payload for the app', 'wcpos-extend' ),
				'note'    => __( 'A WordPress core filter; losing it would be a WordPress change.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return true; // Core filter; if this is gone the site is not WordPress.
				},
				'ours'    => static function (): bool {
					return self::ours_on( 'rest_index' );
				},
			),
			'inline_vars' => array(
				'kind'    => 'filter',
				'name'    => 'wcpos_inline_vars',
				'used_by' => __( 'License in the embedded boot payload', 'wcpos-extend' ),
				'note'    => __( 'Carries the site row the in-WordPress app boots from.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \class_exists( 'WCPOS\\WooCommercePOS\\Templates\\Frontend' );
				},
				'ours'    => static function (): bool {
					return self::ours_on( 'wcpos_inline_vars' );
				},
			),
			'reports' => array(
				'kind'    => 'filter',
				'name'    => 'wcpos_reports',
				'used_by' => __( 'Server-computed reports', 'wcpos-extend' ),
				'note'    => __( 'Registrations are validated and dropped when malformed, never fatal.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \class_exists( 'WCPOS\\WooCommercePOS\\Services\\Reports_Registry' );
				},
				'ours'    => static function (): bool {
					return self::ours_on( 'wcpos_reports' );
				},
			),
			'sections' => array(
				'kind'    => 'action',
				'name'    => 'wcpos_register_settings_sections',
				'used_by' => __( 'Settings sections', 'wcpos-extend' ),
				'note'    => __( 'Fires on the FIRST settings read, so a late callback never runs.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \class_exists( 'WCPOS\\WooCommercePOS\\Services\\Settings' );
				},
				'ours'    => static function (): bool {
					return self::ours_on( 'wcpos_register_settings_sections' );
				},
			),
			'capture_mode' => array(
				'kind'    => 'function',
				'name'    => 'wcpos_register_capture_mode',
				'used_by' => __( 'Payment capture modes', 'wcpos-extend' ),
				'note'    => __( 'A GLOBAL function: includes/wcpos-functions.php declares no namespace.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \function_exists( 'wcpos_register_capture_mode' )
						&& \class_exists( 'WCPOS\\WooCommercePOS\\Payments\\Contract\\Capture_Mode_Registry' );
				},
				'ours'    => static function (): bool {
					$modes = \WCPOS\WooCommercePOS\Payments\Contract\Capture_Mode_Registry::instance()->modes();
					return \in_array( 'device:example', $modes, true );
				},
			),
			'pro_version' => array(
				'kind'    => 'constant',
				'name'    => 'WCPOS\\WooCommercePOSPro\\VERSION',
				'used_by' => __( 'Admin CTAs, wcpos_pro_version on the wire', 'wcpos-extend' ),
				'note'    => __( 'Free tests this with defined(), so no filter can substitute for it.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					// There is no upstream half: this seam is a constant WE declare for Free to read.
					return true;
				},
				'ours'    => static function (): bool {
					return \defined( 'WCPOS\\WooCommercePOSPro\\VERSION' );
				},
			),
			'gateway_section' => array(
				'kind'    => 'class',
				'name'    => 'WCPOS\\WooCommercePOS\\Services\\Settings\\Payment_Gateways_Section',
				'used_by' => __( 'Lifting the till gateway allow-list', 'wcpos-extend' ),
				'note'    => __( 'Its free_tier_rule() option filter must be removable at init@20.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \class_exists( 'WCPOS\\WooCommercePOS\\Services\\Settings\\Payment_Gateways_Section' )
						&& \method_exists( 'WCPOS\\WooCommercePOS\\Services\\Settings\\Payment_Gateways_Section', 'free_tier_rule' );
				},
				'ours'    => static function (): bool {
					// Success here is the ABSENCE of Free's rule: we removed it.
					return ! \has_filter(
						'option_woocommerce_pos_settings_payment_gateways',
						array( 'WCPOS\\WooCommercePOS\\Services\\Settings\\Payment_Gateways_Section', 'free_tier_rule' )
					);
				},
			),
			'abstract_section' => array(
				'kind'    => 'class',
				'name'    => 'WCPOS\\WooCommercePOS\\Services\\Settings\\Abstract_Section',
				'used_by' => __( 'Our settings section', 'wcpos-extend' ),
				'note'    => __( 'Our section extends it; without it the section is skipped, not fatal.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \class_exists( 'WCPOS\\WooCommercePOS\\Services\\Settings\\Abstract_Section' );
				},
				'ours'    => static function (): bool {
					$sections = \WCPOS\WooCommercePOS\Services\Settings::instance()->sections()->all();
					return isset( $sections['extended'] );
				},
			),
			'capture_base' => array(
				'kind'    => 'class',
				'name'    => 'WCPOS\\WooCommercePOS\\Payments\\Contract\\Abstract_Capture_Mode_Handler',
				'used_by' => __( 'Our capture-mode handler', 'wcpos-extend' ),
				'note'    => __( 'Our handler extends it; without it the handler is skipped, not fatal.', 'wcpos-extend' ),
				'upstream' => static function (): bool {
					return \class_exists( 'WCPOS\\WooCommercePOS\\Payments\\Contract\\Abstract_Capture_Mode_Handler' );
				},
				'ours'    => static function (): bool {
					return \class_exists( 'WCPOS\\Extend\\Payments\\Device_Capture_Mode' );
				},
			),
		);

		$rows = array();
		foreach ( $hooks as $id => $row ) {
			$rows[] = array( 'id' => $id ) + $row;
		}
		return $rows;
	}

	/**
	 * Run every check.
	 *
	 * @return array<int, array{id:string, kind:string, name:string, used_by:string, note:string, state:string}>
	 */
	public static function run(): array {
		$results = array();
		foreach ( self::seams() as $seam ) {
			$upstream = $seam['upstream'];
			$ours     = $seam['ours'];
			unset( $seam['upstream'], $seam['ours'] );

			if ( ! $upstream() ) {
				$state = self::MISSING;
			} elseif ( ! $ours() ) {
				$state = self::DRIFT;
			} else {
				$state = self::OK;
			}

			$seam['state'] = $state;
			$results[]     = $seam;
		}
		return $results;
	}

	/**
	 * Whether one of OUR callbacks is attached to a hook.
	 *
	 * Scans the hook's callback table by class prefix, because the same seam may be registered as
	 * `array( $instance, 'method' )`, `array( 'FQCN', 'method' )` or a closure — and the instance
	 * identity differs per request. The class prefix is the stable part.
	 *
	 * @param string $hook Hook name.
	 */
	private static function ours_on( string $hook ): bool {
		global $wp_filter;
		if ( empty( $wp_filter[ $hook ] ) || ! \is_object( $wp_filter[ $hook ] ) ) {
			return false;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $callbacks ) {
			foreach ( $callbacks as $entry ) {
				$fn = $entry['function'] ?? null;
				if ( \is_array( $fn ) && isset( $fn[0] ) ) {
					$owner = \is_object( $fn[0] ) ? \get_class( $fn[0] ) : (string) $fn[0];
					if ( 0 === \strpos( \ltrim( $owner, '\\' ), 'WCPOS\\Extend\\' ) ) {
						return true;
					}
				}
				if ( \is_string( $fn ) && 0 === \strpos( \ltrim( $fn, '\\' ), 'WCPOS\\Extend\\' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Count of seams that are not OK, for a badge or an exit code. */
	public static function problems(): int {
		$n = 0;
		foreach ( self::run() as $row ) {
			if ( self::OK !== $row['state'] ) {
				$n++;
			}
		}
		return $n;
	}
}
