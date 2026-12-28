<?php
/**
 * Removes the plugin's options when it is deleted. Orders keep their payment and delivery details.
 *
 * @package UaCommerceKit
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Module settings, caches, and the gateway and shipping method settings, which WooCommerce prefixes.
foreach ( array( 'uack_', '_transient_uack_', '_transient_timeout_uack_', 'woocommerce_uack_' ) as $uack_prefix ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WordPress has no function that lists options by prefix.
	$uack_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $uack_prefix ) . '%' ) );
	array_map( 'delete_option', $uack_options );
}
