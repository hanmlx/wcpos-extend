<?php
/**
 * License settings section: report the self-issued edition instead of an upgrade pitch.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\License;

\defined( 'ABSPATH' ) || die;

/**
 * Replaces Free's License_Section, which is an empty shim.
 *
 * Free's version returns whatever the (absent) Pro plugin injects through
 * `wcpos_license_settings`, i.e. an empty array. The settings app reads that shape and, seeing no
 * `instance`, renders the "Upgrade to Pro" card (packages/settings/src/screens/license/index.tsx).
 *
 * This section answers with the licence this site actually runs under, so the screen shows a
 * settled state rather than a sales pitch. It deliberately reports `activated => true`: there is
 * no remote licence server to call, and a "Deactivate" button that cannot deactivate anything
 * would be worse than none.
 */
final class License_Section extends \WCPOS\WooCommercePOS\Services\Settings\Abstract_Section {
	/** Section id: replaces Free's shim by last-wins registration. */
	public function id(): string {
		return 'license';
	}

	/**
	 * No stored shape: the view is derived, never saved.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array();
	}

	/**
	 * The view the settings app reads.
	 *
	 * Keys mirror what packages/settings/src/screens/license/index.tsx consumes:
	 * instance (presence gates the upgrade card), activated, key, product_id, platform, version.
	 *
	 * @return array<string, mixed>
	 */
	public function read(): array {
		return array(
			'key'        => 'self-hosted',
			'activated'  => true,
			'instance'   => \wp_parse_url( \home_url(), \PHP_URL_HOST ),
			'status'     => 'active',
			'product_id' => 'wcpos-self-hosted',
			'platform'   => \home_url(),
			'version'    => \defined( 'WCPOS\\Extend\\VERSION' ) ? \WCPOS\Extend\VERSION : '',
			// Read by nothing in the settings app, but named so a human reading the REST
			// response understands where this came from.
			'source'     => 'wcpos-extend',
		);
	}

	/**
	 * There is nothing to persist: the view is derived.
	 *
	 * Returning the read view keeps the settings REST contract (write answers the post-save
	 * shape) without ever writing an option.
	 *
	 * @param array $settings Ignored.
	 * @return array<string, mixed>
	 */
	public function write( array $settings ) {
		return $this->read();
	}
}
