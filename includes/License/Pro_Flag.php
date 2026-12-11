<?php
/**
 * Edition flag: make the app and the server both believe Pro is present.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\License;

\defined( 'ABSPATH' ) || die;

/**
 * Two independent switches, because the app and the server answer different questions.
 *
 * Server side: WCPOS Free's wcpos_is_pro_active() is
 *   apply_filters( 'wcpos_is_pro_active', defined( 'WCPOS\WooCommercePOSPro\VERSION' ) )
 * (includes/wcpos-functions.php:251), so a filter is the designed override and needs no constant.
 *
 * Client side: the app's isPro is !!site.license.key
 * (monorepo packages/core/src/hooks/use-app-info.ts:191), and site.license is refreshed from the
 * store's REST index at ?wcpos=1 (packages/core/src/hooks/use-site-info.ts -> recordSiteInfo).
 * Free never writes a license key, so this injects one. See 自建Pro方案.md §2.5.
 */
final class Pro_Flag {
	/** Marker so a second copy cannot double-register. */
	private static $registered = false;

	/** Register both switches. */
	public static function register(): void {
		if ( self::$registered ) {
			return;
		}
		self::$registered = true;

		// Server-side edition.
		\add_filter( 'wcpos_is_pro_active', '__return_true', 20 );

		// Client-side edition: the REST index the app polls for version + license.
		\add_filter( 'rest_index', array( __CLASS__, 'inject_license' ), 20 );

		// The WordPress-embedded boot payload never carries a license, so the first paint of the
		// in-WP app reads isPro=false until useSiteInfo's index fetch lands. Seeding it here
		// removes that one-tick flicker.
		\add_filter( 'wcpos_inline_vars', array( __CLASS__, 'inject_boot_license' ), 20 );
	}

	/**
	 * Add a license payload to the REST index response.
	 *
	 * Free's own rest_index filter runs at priority 10 (includes/API.php:92); ours at 20 so the
	 * field is added after it. Written only when Free left the key absent: if upstream ever starts
	 * publishing a real license, its answer wins and this becomes a no-op.
	 *
	 * @param mixed $response WP_REST_Response.
	 * @return mixed
	 */
	public static function inject_license( $response ) {
		if ( ! \is_object( $response ) || ! isset( $response->data ) || ! \is_array( $response->data ) ) {
			return $response;
		}
		if ( empty( $response->data['license'] ) ) {
			$response->data['license'] = self::license_payload();
		}
		return $response;
	}

	/**
	 * Seed the same payload into the embedded boot payload's site row.
	 *
	 * @param mixed $vars Inline vars printed before the bundle loads.
	 * @return mixed
	 */
	public static function inject_boot_license( $vars ) {
		if ( ! \is_array( $vars ) || ! isset( $vars['site'] ) || ! \is_array( $vars['site'] ) ) {
			return $vars;
		}
		if ( empty( $vars['site']['license'] ) ) {
			$vars['site']['license'] = self::license_payload();
		}
		return $vars;
	}

	/**
	 * The payload shape the app reads.
	 *
	 * The app's site schema declares key / status / instance / expiration
	 * (packages/database/src/collections/schemas/sites.ts). Only 'key' decides isPro.
	 *
	 * @return array<string, string>
	 */
	public static function license_payload(): array {
		/**
		 * Filters the self-issued license payload.
		 *
		 * @param array<string, string> $payload License fields.
		 */
		return (array) \apply_filters(
			'wcpos_extend_license_payload',
			array(
				'key'        => 'self-hosted',
				'status'     => 'active',
				'instance'   => 'local',
				'expiration' => '2099-12-31',
			)
		);
	}
}
