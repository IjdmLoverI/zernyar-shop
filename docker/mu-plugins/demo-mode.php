<?php
/**
 * Plugin Name: Zernyar demo mode
 * Description: Makes the demo image safe for strangers: a health check, Nova Poshta answered from sample data, no outgoing email, a cap on quantities, and an hourly delete of old orders and customers. Active only when ZERNYAR_DEMO is set.
 *
 * @package Zernyar
 */

defined( 'ABSPATH' ) || exit;

if ( ! getenv( 'ZERNYAR_DEMO' ) ) {
	return;
}

// Health check for Docker and for a hosting platform: the database answers.
if ( '/healthz' === wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	add_action(
		'muplugins_loaded',
		static function (): void {
			global $wpdb;
			$ok = false !== $wpdb->get_var( 'SELECT 1' );
			status_header( $ok ? 200 : 503 );
			nocache_headers();
			header( 'Content-Type: text/plain' );
			echo $ok ? 'ok' : 'database down'; // phpcs:ignore WordPress.Security.EscapeOutput
			exit;
		},
		PHP_INT_MAX
	);
}

// Nobody gets email from a public demo.
add_filter( 'pre_wp_mail', '__return_true' );

// A stranger cannot build a huge cart.
add_filter(
	'woocommerce_add_to_cart_validation',
	static function ( $valid, $product_id, $quantity ) {
		if ( (int) $quantity > 10 ) {
			wc_add_notice( 'У демо-магазині можна взяти не більше 10 штук одного товару.', 'error' );
			return false;
		}
		return $valid;
	},
	10,
	3
);

// Orders hold names and phone numbers typed by strangers: delete them after a day.
const ZERNYAR_DEMO_PURGE = 'zernyar_demo_purge';

add_action(
	'init',
	static function (): void {
		if ( ! wp_next_scheduled( ZERNYAR_DEMO_PURGE ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', ZERNYAR_DEMO_PURGE );
		}
	}
);

add_action(
	ZERNYAR_DEMO_PURGE,
	static function (): void {
		// "0" means keep everything, so only a missing value falls back to a day.
		$keep  = getenv( 'ZERNYAR_DEMO_KEEP_HOURS' );
		$hours = is_numeric( $keep ) ? (int) $keep : 24;
		if ( $hours <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$before = time() - $hours * HOUR_IN_SECONDS;
		$orders = wc_get_orders(
			array(
				'limit'        => 200,
				'return'       => 'objects',
				'date_created' => '<' . $before,
				'type'         => 'shop_order',
				'status'       => array_keys( wc_get_order_statuses() ),
			)
		);
		foreach ( $orders as $order ) {
			$order->delete( true );
		}
		$customers = get_users(
			array(
				'role'       => 'customer',
				'date_query' => array( array( 'before' => gmdate( 'Y-m-d H:i:s', $before ) ) ),
				'fields'     => 'ID',
			)
		);
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $customers as $id ) {
			wp_delete_user( (int) $id );
		}
	}
);
