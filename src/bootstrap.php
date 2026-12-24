<?php
/**
 * Registers the gateway. ZestCart draws its settings (Settings → Payments), routes its
 * webhook and calls it at checkout.
 *
 * @package ZestCart\Payture
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-payture-gateway.php';

add_filter(
	'zestcart_payment_gateways',
	static function ( array $gateways ): array {
		$gateways[] = new ZestCart_Payture_Gateway();
		return $gateways;
	}
);

ZestCart_Payture_Gateway::register();

// Translations (languages/).
load_textdomain( 'payture-gateway', dirname( __DIR__ ) . '/languages/payture-gateway-' . determine_locale() . '.mo' );
