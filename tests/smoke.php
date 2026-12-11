<?php
/**
 * Smoke harness for wcpos-extend: loads the plugin against a stubbed WCPOS Free and asserts the
 * seams actually fire. Run:  php wcpos-extend/tests/smoke.php
 *
 * Deliberately not PHPUnit: the point is to prove the add-on loads and registers against a minimal
 * contract, so it runs anywhere PHP 7.4+ exists — including before wp-env is up.
 *
 * @package WCPOS\Extend
 */

// phpcs:disable

namespace {

	define( 'ABSPATH', __DIR__ . '/' );

	$GLOBALS['filters']       = array();
	$GLOBALS['actions']       = array();
	$GLOBALS['capture_modes'] = array();

	function add_filter( $tag, $cb, $priority = 10, $args = 1 ) {
		$GLOBALS['filters'][ $tag ][ $priority ][] = $cb;
		return true;
	}
	function add_action( $tag, $cb, $priority = 10, $args = 1 ) {
		$GLOBALS['actions'][ $tag ][ $priority ][] = $cb;
		return true;
	}
	function remove_filter( $tag, $cb, $priority = 10 ) {
		if ( empty( $GLOBALS['filters'][ $tag ][ $priority ] ) ) {
			return false;
		}
		foreach ( $GLOBALS['filters'][ $tag ][ $priority ] as $i => $existing ) {
			if ( $existing === $cb ) {
				unset( $GLOBALS['filters'][ $tag ][ $priority ][ $i ] );
				return true;
			}
		}
		return false;
	}
	function apply_filters( $tag, $value ) {
		$args = func_get_args();
		array_shift( $args );
		if ( empty( $GLOBALS['filters'][ $tag ] ) ) {
			return $value;
		}
		ksort( $GLOBALS['filters'][ $tag ] );
		foreach ( $GLOBALS['filters'][ $tag ] as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				$args[0] = call_user_func_array( $cb, $args );
			}
		}
		return $args[0];
	}
	function do_action( $tag ) {
		$args = array_slice( func_get_args(), 1 );
		if ( empty( $GLOBALS['actions'][ $tag ] ) ) {
			return;
		}
		ksort( $GLOBALS['actions'][ $tag ] );
		foreach ( $GLOBALS['actions'][ $tag ] as $callbacks ) {
			foreach ( $callbacks as $cb ) {
				call_user_func_array( $cb, $args );
			}
		}
	}
	function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
	function plugin_dir_path( $file ) { return rtrim( dirname( $file ), '/' ) . '/'; }
	function plugin_dir_url( $file ) { return 'http://example.test/wp-content/plugins/' . basename( dirname( $file ) ) . '/'; }
	function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
	function __( $t, $d = null ) { return $t; }
	function esc_html__( $t, $d = null ) { return $t; }
	function current_user_can( $c ) { return true; }
	function home_url( $path = '' ) { return 'http://example.test' . $path; }
	function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
	function has_filter( $tag, $cb = false ) {
		if ( false === $cb ) {
			return ! empty( $GLOBALS['filters'][ $tag ] );
		}
		if ( empty( $GLOBALS['filters'][ $tag ] ) ) {
			return false;
		}
		foreach ( $GLOBALS['filters'][ $tag ] as $cbs ) {
			if ( in_array( $cb, $cbs, true ) ) {
				return true;
			}
		}
		return false;
	}
	function __return_true() { return true; }
	function wcpos_is_pro_active(): bool {
		return (bool) \apply_filters( 'wcpos_is_pro_active', \defined( 'WCPOS\\WooCommercePOSPro\\VERSION' ) );
	}
	function wcpos_register_capture_mode( string $key, string $class ): void {
		$GLOBALS['capture_modes'][ $key ] = $class;
	}

	function __return_false() { return false; }

	class WC_Payment_Gateway {}
}

namespace WCPOS\WooCommercePOS\Services\Settings {
	class Abstract_Section {
		const DB_PREFIX = 'woocommerce_pos_settings_';
		public function id(): string { return ''; }
		public function defaults(): array { return array(); }
	}
	class Section_Registry {
		public $sections = array();
		public function register( $section ): void { $this->sections[ $section->id() ] = $section; }
	}
	class Payment_Gateways_Section {
		public static $armed = false;
		public static function register_free_tier_rule(): void {
			self::$armed = true;
			\add_filter( 'option_woocommerce_pos_settings_payment_gateways', array( __CLASS__, 'free_tier_rule' ) );
		}
		public static function free_tier_rule( $options ) { return $options; }
	}
}

namespace WCPOS\WooCommercePOS\Payments\Contract {
	abstract class Abstract_Capture_Mode_Handler {
		abstract public function describe( \WC_Payment_Gateway $gateway ): array;
	}
}

namespace WCPOS\WooCommercePOS {
	class Bootstrap {}
}

namespace {

	// ---- Load the add-on exactly as WordPress would. ----
	require __DIR__ . '/../wcpos-extend.php';

	$GLOBALS['ok']   = 0;
	$GLOBALS['fail'] = 0;

	function check( string $label, bool $cond ): void {
		if ( $cond ) {
			$GLOBALS['ok']++;
			echo "  PASS  $label\n";
		} else {
			$GLOBALS['fail']++;
			echo "  FAIL  $label\n";
		}
	}

	echo "== load ==\n";
	check( 'plugin file loaded without fatal', true );
	check( 'plugins_loaded@20 hook registered', ! empty( $GLOBALS['actions']['plugins_loaded'][20] ) );

	// Free arms its option filter from Init on plugins_loaded@10; simulate that ordering.
	\WCPOS\WooCommercePOS\Services\Settings\Payment_Gateways_Section::register_free_tier_rule();
	check( 'free-tier rule armed before our boot', \WCPOS\WooCommercePOS\Services\Settings\Payment_Gateways_Section::$armed );

	echo "== plugins_loaded@20 ==\n";
	do_action( 'plugins_loaded' );

	check( 'wcpos_is_pro_active filter registered', ! empty( $GLOBALS['filters']['wcpos_is_pro_active'] ) );
	check( 'server reports Pro as active', wcpos_is_pro_active() === true );
	check( 'rest_index filter registered', ! empty( $GLOBALS['filters']['rest_index'][20] ) );
	check( 'wcpos_inline_vars filter registered', ! empty( $GLOBALS['filters']['wcpos_inline_vars'][20] ) );
	check( 'wcpos_reports filter registered', ! empty( $GLOBALS['filters']['wcpos_reports'] ) );
	check( 'settings-sections action registered', ! empty( $GLOBALS['actions']['wcpos_register_settings_sections'][20] ) );
	check( 'init@5 action registered for capture modes', ! empty( $GLOBALS['actions']['init'][5] ) );

	echo "== free-tier gateway gate ==\n";
	$option = apply_filters( 'option_woocommerce_pos_settings_payment_gateways', array( 'gateways' => array( 'stripe' => array( 'enabled' => true ) ) ) );
	check( 'free_tier_rule no longer rewrites the option', $option['gateways']['stripe']['enabled'] === true );

	echo "== client-side isPro payload ==\n";
	$response       = new \stdClass();
	$response->data = array( 'wcpos_version' => '2.0.11' );
	$response       = apply_filters( 'rest_index', $response );
	check( 'REST index carries license.key', ( $response->data['license']['key'] ?? '' ) === 'self-hosted' );
	check( 'license payload has the 4 app-read fields', array_keys( $response->data['license'] ) === array( 'key', 'status', 'instance', 'expiration' ) );

	$vars = apply_filters( 'wcpos_inline_vars', array( 'site' => array( 'uuid' => 'abc' ) ) );
	check( 'embedded boot payload seeds the same license', ( $vars['site']['license']['key'] ?? '' ) === 'self-hosted' );

	$withReal       = new \stdClass();
	$withReal->data = array( 'license' => array( 'key' => 'real-key' ) );
	$withReal       = apply_filters( 'rest_index', $withReal );
	check( 'an existing license is never overwritten', $withReal->data['license']['key'] === 'real-key' );

	echo "== settings section ==\n";
	$registry = new \WCPOS\WooCommercePOS\Services\Settings\Section_Registry();
	do_action( 'wcpos_register_settings_sections', $registry );
	check( 'our section registered', isset( $registry->sections['extended'] ) );

	echo "== capture mode ==\n";
	do_action( 'init' );
	check( 'device:example handler registered', ( $GLOBALS['capture_modes']['device:example'] ?? '' ) === 'WCPOS\\Extend\\Payments\\Device_Capture_Mode' );

	echo "== report registration ==\n";
	$reports = apply_filters( 'wcpos_reports', array() );
	$report  = $reports['extend_example'] ?? null;
	check( 'report registered under its key', is_array( $report ) );
	check( 'report title is a non-empty string', is_string( $report['title'] ?? null ) && $report['title'] !== '' );
	check( 'report scopes are session|range', ( $report['scopes'] ?? array() ) === array( 'session', 'range' ) );
	check( 'report callback is callable', is_callable( $report['callback'] ?? null ) );

	$doc     = call_user_func( $report['callback'], array( 'mode' => 'session', 'store_id' => 1 ) );
	$columns = $doc['report']['columns'] ?? array();
	check( 'document column_count matches columns', ( $doc['report']['column_count'] ?? -1 ) === count( $columns ) );
	check(
		'document totals.cells follow column order',
		array_column( $doc['report']['totals']['cells'], 'key' ) === array_column( $columns, 'key' )
	);

	echo "== edition constants ==\n";
	check( 'Pro VERSION defined', defined( 'WCPOS\\WooCommercePOSPro\\VERSION' ) );
	check( 'VERSION clears MIN_PRO_VERSION (1.8.7)', version_compare( (string) constant( 'WCPOS\\WooCommercePOSPro\\VERSION' ), '1.8.7', '>=' ) );
	check( 'Pro PLUGIN_PATH defined', defined( 'WCPOS\\WooCommercePOSPro\\PLUGIN_PATH' ) );
	check( 'Pro Activator NOT defined (would trigger a deactivation)', ! class_exists( 'WCPOS\\WooCommercePOSPro\\Activator' ) );
	check( 'Pro PLUGIN_FILE NOT defined', ! defined( 'WCPOS\\WooCommercePOSPro\\PLUGIN_FILE' ) );

	echo "== license section replaces Free's shim ==\n";
	check( 'our license section won the id', isset( $registry->sections['license'] ) && get_class( $registry->sections['license'] ) === 'WCPOS\\Extend\\License\\License_Section' );
	$license = $registry->sections['license']->read();
	check( 'view carries the key the app reads as isPro', ( $license['key'] ?? '' ) !== '' );
	check( 'view carries instance (gates the upgrade card)', ( $license['instance'] ?? '' ) !== '' );
	check( 'write() answers the read view, never persists', $registry->sections['license']->write( array() ) === $license );

	echo "== admin menu seam ==\n";
	check( 'wcpos_register_pos_admin action registered', ! empty( $GLOBALS['actions']['wcpos_register_pos_admin'][20] ) );

	echo "\n== result: {$GLOBALS['ok']} passed, {$GLOBALS['fail']} failed ==\n";
	exit( $GLOBALS['fail'] === 0 ? 0 : 1 );
}
