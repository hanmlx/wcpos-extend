<?php
/**
 * Example Settings Section.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\Settings;

\defined( 'ABSPATH' ) || die;

/**
 * A Settings Section registered through wcpos_register_settings_sections.
 *
 * Registering a section whose id() already exists REPLACES it (Section_Registry is last-wins),
 * which is the documented override mechanism and is sturdier than remove_filter() on the option:
 * every reader of the section goes through the registry, while the option filter only covers
 * readers that go through get_option().
 *
 * It extends Free's Abstract_Section so sanitize / migrate / compose / redact / merge / write are
 * inherited byte-for-byte — Free's Section_Registry docblock asks overrides to extend rather than
 * implement, so the typed accessors' default fallback keeps working.
 *
 * IMPORTANT: this file must only be required when Free's Abstract_Section is loadable, because a
 * PHP class declaration with a missing parent is an immediate fatal. Bootstrap::register_settings_sections()
 * is what requires it, after checking.
 *
 * TODO: to take over the till's gateway list, change id() to 'payment_gateways' and keep
 * FREE_TIER_GATEWAYS out of the class. With id 'extended' this scaffold is inert.
 */
final class Extended_Section extends \WCPOS\WooCommercePOS\Services\Settings\Abstract_Section {
	/**
	 * Section id. Also the option-name suffix: woocommerce_pos_settings_{id}.
	 */
	public function id(): string {
		return 'extended';
	}

	/**
	 * The full default shape, used for typed-accessor fallback.
	 *
	 * @return array<string, mixed>
	 */
	public function defaults(): array {
		return array(
			'enabled' => false,
		);
	}
}
