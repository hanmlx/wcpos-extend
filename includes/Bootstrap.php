<?php
/**
 * Seam registration. One place, so a WCPOS upgrade has exactly one file to re-read.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend;

\defined( 'ABSPATH' ) || die;

/**
 * Wires every seam the add-on uses.
 *
 * Each registration checks the seam exists first, so an upstream rename degrades to
 * "this feature is off" instead of a fatal on every request. That matters more than usual here:
 * the Free plugin renames its own files aside for ~200ms during an update, and it bails out of
 * its bootstrap entirely when the real Pro plugin is active.
 */
final class Bootstrap {
	/** @var self|null */
	private static $instance = null;

	/** Whether boot() has run. */
	private $booted = false;

	/** Shared instance. */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Register the seams. Idempotent. */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// Stand down when the REAL WCPOS Pro is installed.
		//
		// Pro bundles a copy of Free, so on a Pro site both `class_exists( ...\Bootstrap )` and
		// `function_exists( 'wcpos_is_pro_active' )` answer true — the same checks that prove Free
		// is usable. Without this guard the add-on would boot beside Pro and register a second
		// license section, a second report catalogue entry and a second is_pro filter, all of which
		// Pro already owns.
		//
		// The discriminator is a constant we deliberately never define: Free's own
		// Activator::pro_version_check() reads `\WCPOS\WooCommercePOSPro\PLUGIN_FILE`, so any real
		// Pro declares it during its plugin include phase — before plugins_loaded, which is when
		// this runs. Edition::define_constants() only defines VERSION and PLUGIN_PATH.
		if ( \defined( 'WCPOS\\WooCommercePOSPro\\PLUGIN_FILE' )
			|| \class_exists( 'WCPOS\\WooCommercePOSPro\\Activator' ) ) {
			return;
		}

		// 1. Edition flag, two halves:
		//    a. the constants Free tests with defined() where no filter exists (plugin-row CTA,
		//       wcpos_pro_version on the wire) — must be in place before admin_init renders menus.
		//    b. wcpos_is_pro_active() true server-side, plus the license payload the app reads as
		//       license.isPro, injected into the REST index and the embedded boot payload.
		License\Edition::define_constants();
		License\Pro_Flag::register();

		// 2. Settings Sections. Last registration wins, so this can replace a Free section wholesale
		//    or add a new one. The callback is lazy: the action fires on the FIRST settings read.
		\add_action( 'wcpos_register_settings_sections', array( $this, 'register_settings_sections' ), 20 );

		// 3. Payment capture modes. Free already ships manual / webview / gateway handlers.
		\add_action( 'init', array( $this, 'register_capture_modes' ), 5 );

		// 4. Server-computed reports.
		\add_filter( 'wcpos_reports', array( $this, 'register_reports' ) );

		// 5. Lift Free's till gateway allow-list (cash + card only). Free documents this exact lever:
		//    "an option_ filter so Pro can lift it (pre_option_ + remove_all_filters)".
		//
		//    TIMING: Free arms the rule from Init::init_common() -> Service_Groups::construct_always(),
		//    and Init hooks that on 'init' @10 (Init::hook_rows(): "free services must exist before
		//    Pro init at 20"). So plugins_loaded is TOO EARLY — the filter does not exist yet. We
		//    run on 'init' @20, which is the slot Free's own comment reserves for Pro.
		\add_action( 'init', array( $this, 'lift_free_tier_gateway_rule' ), 20 );

		// 6. The upgrade guard: `wp wcpos-extend seams` re-checks every extension point this
		//    add-on uses, so a WCPOS release that renames one is a five-second answer instead of a
		//    merchant discovering a feature quietly stopped.
		Support\CLI_Command::register();

		// The POS admin submenu's "Upgrade to Pro" item has no Pro guard in Free, unlike the
		// plugin-row link. Removed on the action Free fires at the end of its menu build.
		Admin\Menu::register();

		// 7. Your own work: a wcpos-ext/v1 namespace, extra receipt keys (wcpos_receipt_data),
		//    print hooks (wcpos_print_job_created). Keep out of wcpos/v1 and wcpos/v2 — those are
		//    Free's version-gated contracts.
	}

	/**
	 * Hand the Section Registry our sections.
	 *
	 * @param mixed $registry WCPOS\WooCommercePOS\Services\Settings\Section_Registry.
	 */
	public function register_settings_sections( $registry ): void {
		if ( ! \is_object( $registry ) || ! \method_exists( $registry, 'register' ) ) {
			return;
		}

		// A class extending a missing parent is an immediate fatal, so the require happens here,
		// behind the check, and not at the top of the file.
		$abstract = '\\' . FREE_NAMESPACE . '\\Services\\Settings\\Abstract_Section';
		if ( ! \class_exists( $abstract ) ) {
			return;
		}

		// Replaces Free's empty License shim: the settings screen shows the edition this site
		// runs under instead of an upgrade card. Last-wins, which is the documented override.
		require_once __DIR__ . '/License/License_Section.php';
		if ( \class_exists( __NAMESPACE__ . '\\License\\License_Section' ) ) {
			$registry->register( new License\License_Section() );
		}

		require_once __DIR__ . '/Settings/Extended_Section.php';
		if ( ! \class_exists( __NAMESPACE__ . '\\Settings\\Extended_Section' ) ) {
			return;
		}

		$registry->register( new Settings\Extended_Section() );
	}

	/** Register our capture-mode handlers. */
	public function register_capture_modes(): void {
		// A GLOBAL function (includes/wcpos-functions.php has no namespace), not a namespaced one.
		if ( ! \function_exists( 'wcpos_register_capture_mode' ) ) {
			return;
		}

		$abstract = '\\' . FREE_NAMESPACE . '\\Payments\\Contract\\Abstract_Capture_Mode_Handler';
		if ( ! \class_exists( $abstract ) ) {
			return;
		}
		require_once __DIR__ . '/Payments/Device_Capture_Mode.php';
		if ( ! \class_exists( __NAMESPACE__ . '\\Payments\\Device_Capture_Mode' ) ) {
			return;
		}

		\wcpos_register_capture_mode( 'device:example', Payments\Device_Capture_Mode::class );
	}

	/**
	 * Add our server reports to the catalogue.
	 *
	 * @param mixed $reports Existing registrations.
	 * @return mixed
	 */
	public function register_reports( $reports ) {
		if ( ! \is_array( $reports ) ) {
			return $reports;
		}
		require_once __DIR__ . '/Reports/Example_Report.php';
		return Reports\Example_Report::register( $reports );
	}

	/**
	 * Remove Free's free-tier gateway rule.
	 *
	 * Free arms it with add_filter( 'option_' . DB_PREFIX . 'payment_gateways', ... ) from
	 * Service_Groups::construct_always(), which Init runs on plugins_loaded@10. We boot at 20.
	 *
	 * A replacement Section (id 'payment_gateways') is the sturdier alternative; this remove_filter
	 * is the one-liner Free's own docblock describes Pro doing.
	 */
	public function lift_free_tier_gateway_rule(): void {
		$class = '\\' . FREE_NAMESPACE . '\\Services\\Settings\\Payment_Gateways_Section';
		if ( ! \class_exists( $class ) || ! \method_exists( $class, 'free_tier_rule' ) ) {
			return;
		}

		// The callback STRING must match what Free registered byte for byte. Free registers
		// array( __CLASS__, 'free_tier_rule' ), and __CLASS__ carries no leading backslash, while
		// our '\\' . FQCN does. WordPress's _wp_filter_build_unique_id keys on that string, so a
		// leading backslash silently addresses a callback that is not in the hook.
		$callback = array( \ltrim( $class, '\\' ), 'free_tier_rule' );
		if ( ! \has_filter( 'option_woocommerce_pos_settings_payment_gateways', $callback ) ) {
			return;
		}
		\remove_filter( 'option_woocommerce_pos_settings_payment_gateways', $callback );
	}
}
