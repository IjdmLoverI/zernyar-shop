<?php
/**
 * @package UaCommerceKit
 */

namespace UaCommerceKit\Tests\WayForPay;

use Brain\Monkey\Functions;
use Mockery;
use UaCommerceKit\Tests\TestCase;
use UaCommerceKit\WayForPay\Answer;
use UaCommerceKit\WayForPay\Credentials;
use UaCommerceKit\WayForPay\Payments;
use UaCommerceKit\WayForPay\Signature;
use UaCommerceKit\WayForPay\Status;
use WC_Order;

final class PaymentsTest extends TestCase {

	private const FIRST  = 'zr1-163-1792140000';
	private const SECOND = 'zr1-163-1792140060';

	private string $status;

	private string $transaction;

	/**
	 * @var array<string, list<string>>
	 */
	private array $meta;

	/**
	 * @var list<string>
	 */
	private array $notes;

	/**
	 * An order of 490 UAH with two payment pages opened.
	 *
	 * @param array<string, list<string>>|null $meta Saved meta rows.
	 */
	private function order( ?array $meta = null ): WC_Order {
		$this->status      = 'pending';
		$this->transaction = '';
		$this->notes       = array();
		$this->meta        = $meta ?? array(
			'_uack_wfp_reference' => array( self::SECOND ),
			'_uack_wfp_attempt'   => array( self::FIRST, self::SECOND ),
		);

		$order = Mockery::mock( 'WC_Order' );
		$order->allows( 'get_id' )->andReturn( 163 );
		$order->allows( 'get_total' )->andReturn( '490.00' );
		$order->allows( 'get_currency' )->andReturn( 'UAH' );
		$order->allows( 'save' );
		$order->allows( 'get_transaction_id' )->andReturnUsing( fn () => $this->transaction );
		$order->allows( 'is_paid' )->andReturnUsing( fn () => 'processing' === $this->status );
		$order->allows( 'has_status' )->andReturnUsing( fn ( $status ) => $status === $this->status );
		$order->allows( 'update_status' )->andReturnUsing(
			function ( string $status ): void {
				$this->status = $status;
			}
		);
		$order->allows( 'payment_complete' )->andReturnUsing(
			function ( string $reference ): void {
				$this->status      = 'processing';
				$this->transaction = $reference;
			}
		);
		$order->allows( 'add_order_note' )->andReturnUsing(
			function ( string $note ): void {
				$this->notes[] = $note;
			}
		);
		$order->allows( 'update_meta_data' )->andReturnUsing(
			function ( string $key, string $value ): void {
				$this->meta[ $key ] = array( $value );
			}
		);
		$order->allows( 'add_meta_data' )->andReturnUsing(
			function ( string $key, string $value ): void {
				$this->meta[ $key ][] = $value;
			}
		);
		$order->allows( 'get_meta' )->andReturnUsing(
			function ( string $key, bool $single = true ) {
				$values = $this->meta[ $key ] ?? array();
				if ( $single ) {
					return $values[0] ?? '';
				}
				return array_map(
					static function ( string $value ) {
						$row = Mockery::mock( 'WC_Meta_Data' );
						$row->allows( 'get_data' )->andReturn( array( 'value' => $value ) );
						return $row;
					},
					$values
				);
			}
		);
		Functions\when( 'wc_get_order' )->justReturn( $order );
		return $order;
	}

	private function answer( string $reference, string $transaction_status ): Answer {
		return new Answer( $reference, Status::of( $transaction_status ), $transaction_status, 490.0, 'UAH', '41****8217', '541963', 'Ok (1100)', 1100 );
	}

	/**
	 * WayForPay answers CHECK_STATUS with these statuses.
	 *
	 * @param array<string, string> $statuses Status per reference.
	 */
	private function wayforpay( array $statuses ): void {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->returnArg();
		Functions\when( 'wp_remote_post' )->alias(
			static function ( string $url, array $args ) use ( $statuses ): string {
				$reference                 = json_decode( $args['body'], true )['orderReference'];
				$data                      = array(
					'merchantAccount'   => Credentials::TEST_ACCOUNT,
					'orderReference'    => $reference,
					'amount'            => 490,
					'currency'          => 'UAH',
					'authCode'          => '541963',
					'cardPan'           => '41****8217',
					'transactionStatus' => $statuses[ $reference ],
					'reasonCode'        => 1100,
				);
				$data['merchantSignature'] = Signature::sign( Signature::result_fields( $data ), Credentials::TEST_SECRET );
				return (string) wp_json_encode( $data );
			}
		);
	}

	public function test_a_payment_on_an_earlier_page_completes_the_order(): void {
		$order = $this->order();

		$this->assertSame( $order, Payments::order_for( self::FIRST ) );
		$this->assertSame( Status::PAID, Payments::apply( $order, $this->answer( self::FIRST, 'Approved' ), 'callback' ) );
		$this->assertSame( 'processing', $this->status );
		$this->assertSame( self::FIRST, $this->transaction );
	}

	public function test_an_earlier_attempt_cannot_fail_or_hold_the_order(): void {
		$order = $this->order();

		$this->assertSame( Status::UNKNOWN, Payments::apply( $order, $this->answer( self::FIRST, 'Declined' ), 'callback' ) );
		$this->assertSame( Status::UNKNOWN, Payments::apply( $order, $this->answer( self::FIRST, 'InProcessing' ), 'callback' ) );
		$this->assertSame( 'pending', $this->status );
		$this->assertSame( Status::FAILED, Payments::apply( $order, $this->answer( self::SECOND, 'Declined' ), 'callback' ) );
		$this->assertSame( 'failed', $this->status );
	}

	public function test_a_reference_of_no_attempt_is_refused(): void {
		$order = $this->order();

		$this->assertNull( Payments::order_for( 'zr1-163-1' ) );
		$this->assertSame( Status::UNKNOWN, Payments::apply( $order, $this->answer( 'zr1-163-1', 'Approved' ), 'callback' ) );
		$this->assertSame( 'pending', $this->status );
	}

	public function test_opening_the_payment_page_again_keeps_the_reference_of_an_older_version(): void {
		Functions\when( 'home_url' )->justReturn( 'https://zernyar.free.nf' );
		$order = $this->order( array( '_uack_wfp_reference' => array( self::FIRST ) ) );

		$new = Payments::new_reference( $order );

		$this->assertSame( array( $new ), $this->meta['_uack_wfp_reference'] );
		$this->assertSame( $order, Payments::order_for( $new ) );
		$this->assertSame( $order, Payments::order_for( self::FIRST ) );
	}

	public function test_the_status_check_finds_a_payment_on_an_earlier_page(): void {
		$this->wayforpay(
			array(
				self::FIRST  => 'Approved',
				self::SECOND => 'Declined',
			)
		);

		$this->assertSame( Status::PAID, Payments::check( $this->order(), Credentials::test(), 'return' ) );
		$this->assertSame( self::FIRST, $this->transaction );
	}

	public function test_the_status_check_applies_the_latest_attempt_when_none_is_paid(): void {
		$this->wayforpay(
			array(
				self::FIRST  => 'InProcessing',
				self::SECOND => 'Declined',
			)
		);

		$this->assertSame( Status::FAILED, Payments::check( $this->order(), Credentials::test(), 'return' ) );
		$this->assertSame( 'failed', $this->status );
	}

	public function test_no_merchant_means_no_status(): void {
		$this->assertSame( Status::UNKNOWN, Payments::check( $this->order(), null, 'return' ) );
	}

	public function test_a_second_payment_is_noted_once(): void {
		$order = $this->order();
		Payments::apply( $order, $this->answer( self::FIRST, 'Approved' ), 'callback' );
		Payments::apply( $order, $this->answer( self::FIRST, 'Approved' ), 'callback' );
		$this->assertCount( 1, $this->notes );

		Payments::apply( $order, $this->answer( self::SECOND, 'Approved' ), 'callback' );
		Payments::apply( $order, $this->answer( self::SECOND, 'Approved' ), 'callback' );

		$this->assertCount( 2, $this->notes );
		$this->assertStringContainsString( self::SECOND, $this->notes[1] );
		$this->assertSame( self::FIRST, $this->transaction );
	}
}
