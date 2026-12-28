<?php
/**
 * @package UaCommerceKit
 */

namespace UaCommerceKit\Tests\WayForPay;

use Brain\Monkey\Functions;
use UaCommerceKit\Tests\TestCase;
use UaCommerceKit\WayForPay\Gateway;
use UaCommerceKit\WayForPay\Module;

final class GatewayTest extends TestCase {

	private const LIVE = array(
		'enabled'          => 'yes',
		'test_mode'        => 'no',
		'merchant_account' => 'shop',
		'secret_key'       => 's',
	);

	/**
	 * @param array<string, string> $settings Saved gateway settings.
	 */
	private function gateway( array $settings ): Gateway {
		Functions\when( 'get_option' )->justReturn( $settings );
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'admin_url' )->returnArg();
		return ( new \ReflectionClass( Gateway::class ) )->newInstanceWithoutConstructor();
	}

	private function notice(): string {
		ob_start();
		Module::setup_notice();
		return (string) ob_get_clean();
	}

	public function test_a_live_gateway_without_a_secret_is_hidden_and_the_owner_is_told(): void {
		$gateway = $this->gateway( array( 'secret_key' => '' ) + self::LIVE );

		$this->assertFalse( $gateway->is_available() );
		$this->assertStringContainsString( 'the secret key is missing', $this->notice() );
	}

	public function test_a_gateway_with_a_merchant_is_available_without_a_notice(): void {
		$this->assertTrue( $this->gateway( self::LIVE )->is_available() );
		$this->assertSame( '', $this->notice() );
		$this->assertTrue( $this->gateway( array( 'test_mode' => 'yes' ) )->is_available() );
		$this->assertSame( '', $this->notice() );
	}

	public function test_no_notice_while_the_gateway_is_off(): void {
		$this->gateway(
			array(
				'enabled'    => 'no',
				'secret_key' => '',
			) + self::LIVE
		);

		$this->assertSame( '', $this->notice() );
	}
}
