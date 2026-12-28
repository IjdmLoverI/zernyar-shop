<?php
/**
 * WayForPay module.
 *
 * @package UaCommerceKit
 */

namespace UaCommerceKit\WayForPay;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the gateway, its endpoints, the order screens and the Checkout block support.
 */
final class Module {

	/**
	 * Hooks the module in.
	 */
	public static function register(): void {
		add_filter(
			'woocommerce_payment_gateways',
			static function ( array $gateways ): array {
				$gateways[] = Gateway::class;
				return $gateways;
			}
		);
		add_action(
			'woocommerce_blocks_payment_method_type_registration',
			static function ( PaymentMethodRegistry $registry ): void {
				$registry->register( new BlocksSupport() );
			}
		);
		add_action( 'admin_notices', array( self::class, 'setup_notice' ) );
		( new Endpoints() )->register();
		( new OrderScreens() )->register();
	}

	/**
	 * Warns the owner when the gateway is on but has no merchant.
	 */
	public static function setup_notice(): void {
		$settings = get_option( Gateway::OPTION, array() );
		$problem  = Gateway::setup_problem();
		if ( '' === $problem || ! is_array( $settings ) || 'yes' !== ( $settings['enabled'] ?? 'no' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( $problem ),
			esc_url( admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . Gateway::ID ) ),
			esc_html__( 'Settings', 'ua-commerce-kit' )
		);
	}
}
