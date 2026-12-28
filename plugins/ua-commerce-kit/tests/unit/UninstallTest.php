<?php
/**
 * @package UaCommerceKit
 */

namespace UaCommerceKit\Tests;

use Brain\Monkey\Functions;

final class UninstallTest extends TestCase {

	public function test_deletes_the_plugins_options_and_no_others(): void {
		$options = array(
			'uack_np_api_key'                         => 'key',
			'uack_telegram_token'                     => 'token',
			'woocommerce_uack_wayforpay_settings'     => array( 'secret_key' => 's' ),
			'woocommerce_uack_nova_poshta_1_settings' => array(),
			'_transient_uack_np_1'                    => array(),
			'woocommerce_cod_settings'                => array(),
			'blogname'                                => 'Shop',
		);
		Functions\when( 'delete_option' )->alias(
			static function ( string $name ) use ( &$options ): bool {
				unset( $options[ $name ] );
				return true;
			}
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- There is no WordPress here.
		$GLOBALS['wpdb'] = new class( $options ) {

			public string $options = 'wp_options';

			/**
			 * @param array<string, mixed> $rows Saved options.
			 */
			public function __construct( private array $rows ) {}

			public function esc_like( string $text ): string {
				return $text;
			}

			public function prepare( string $query, string $like ): string {
				return $like;
			}

			/**
			 * @return list<string>
			 */
			public function get_col( string $like ): array {
				return array_values( array_filter( array_keys( $this->rows ), static fn ( string $name ): bool => str_starts_with( $name, rtrim( $like, '%' ) ) ) );
			}
		};
		define( 'WP_UNINSTALL_PLUGIN', 'ua-commerce-kit/ua-commerce-kit.php' );

		require dirname( __DIR__, 2 ) . '/uninstall.php';

		$this->assertSame( array( 'woocommerce_cod_settings', 'blogname' ), array_keys( $options ) );
	}
}
