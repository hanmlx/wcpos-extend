<?php
/**
 * Example device-class capture-mode handler.
 *
 * @package WCPOS\Extend
 */

namespace WCPOS\Extend\Payments;

\defined( 'ABSPATH' ) || die;

use WCPOS\WooCommercePOS\Payments\Contract\Abstract_Capture_Mode_Handler;

/**
 * A capture mode for a card terminal the till drives directly.
 *
 * Registered as 'device:example' by Bootstrap (wcpos_register_capture_mode), and selected for a
 * gateway by the wcpos_payment_method_capture_mode(s) filters:
 *
 *   add_filter( 'wcpos_payment_method_capture_mode', function ( $mode, $gateway ) {
 *       return 'my_terminal' === $gateway->id ? 'device:example' : $mode;
 *   }, 10, 2 );
 *
 * The wire mode stays bare ('device'); only the handler lookup uses the provider suffix, so the
 * descriptor the app reads is unchanged. Contract: describe / bootstrap / intent / capture /
 * status / void / refund (includes/Payments/Contract/Capture_Mode_Handler_Interface.php).
 *
 * Extending Abstract_Capture_Mode_Handler buys the "501 not supported here" defaults and a
 * void() that just flips the row's status. Override only what your terminal can do.
 */
final class Device_Capture_Mode extends Abstract_Capture_Mode_Handler {
	/**
	 * Describe the gateway's capture behaviour for the payment-method descriptor.
	 *
	 * @param \WC_Payment_Gateway $gateway Gateway instance.
	 * @return array<string, mixed>
	 */
	public function describe( \WC_Payment_Gateway $gateway ): array {
		return array(
			'provider'   => 'example',
			'currencies' => array( 'USD', 'EUR' ),
			// TODO: the reader/terminal capabilities the app may show.
			'readers'    => array(),
		);
	}

	/**
	 * Hand the app what it needs to open a connection to the terminal.
	 *
	 * @param \WC_Payment_Gateway $gateway Gateway instance.
	 * @param array               $context Payment context.
	 * @return array|\WP_Error
	 */
	public function bootstrap( \WC_Payment_Gateway $gateway, array $context ) {
		// TODO: mint a short-lived terminal session token here.
		return new \WP_Error(
			'wcpos_extend_not_implemented',
			__( 'The example terminal is not wired up yet.', 'wcpos-extend' ),
			array( 'status' => 501 )
		);
	}
}
