<?php
/**
 * Applies WayForPay results to orders.
 *
 * @package UaCommerceKit
 */

namespace UaCommerceKit\WayForPay;

use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * One place that changes the order after a payment, whichever way the result arrived:
 * the return from the payment page, the service callback, the thank-you page or the admin.
 */
final class Payments {

	public const REFERENCE = '_uack_wfp_reference';
	public const LANGUAGE  = '_uack_wfp_language';

	private const ATTEMPT        = '_uack_wfp_attempt';
	private const EXTRA_PAYMENT  = '_uack_wfp_extra_payment';
	private const OLDER_ATTEMPTS = 5;

	/**
	 * A new reference for a payment attempt, unique across stores on the shared test merchant.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function new_reference( WC_Order $order ): string {
		$site      = substr( md5( (string) home_url() ), 0, 6 );
		$reference = sprintf( 'zr%s-%d-%d', $site, $order->get_id(), time() );
		$previous  = (string) $order->get_meta( self::REFERENCE );
		if ( '' !== $previous && ! in_array( $previous, self::attempts( $order ), true ) ) {
			$order->add_meta_data( self::ATTEMPT, $previous );
		}
		$order->add_meta_data( self::ATTEMPT, $reference );
		$order->update_meta_data( self::REFERENCE, $reference );
		$order->save();
		return $reference;
	}

	/**
	 * References of all attempts, one meta row each, so two payment pages opened at once
	 * do not overwrite each other. Older orders have only REFERENCE.
	 *
	 * @param WC_Order $order Order.
	 * @return list<string>
	 */
	private static function attempts( WC_Order $order ): array {
		$references = array();
		foreach ( (array) $order->get_meta( self::ATTEMPT, false ) as $meta ) {
			$references[] = (string) $meta->get_data()['value'];
		}
		return $references;
	}

	/**
	 * Whether the reference is one of the order's payment attempts.
	 *
	 * @param WC_Order $order     Order.
	 * @param string   $reference Order reference from WayForPay.
	 */
	private static function belongs( WC_Order $order, string $reference ): bool {
		return $order->get_meta( self::REFERENCE ) === $reference || in_array( $reference, self::attempts( $order ), true );
	}

	/**
	 * The order a reference was made for.
	 *
	 * @param string $reference Order reference from WayForPay.
	 */
	public static function order_for( string $reference ): ?WC_Order {
		if ( 1 !== preg_match( '/-(\d+)-\d+$/', $reference, $match ) ) {
			return null;
		}
		$order = wc_get_order( (int) $match[1] );
		return $order instanceof WC_Order && self::belongs( $order, $reference ) ? $order : null;
	}

	/**
	 * Asks WayForPay for the latest attempt and applies the answer. If that one is not
	 * paid, a payment made on an earlier payment page counts.
	 *
	 * @param WC_Order         $order       Order.
	 * @param Credentials|null $credentials Merchant, null when it is not set up.
	 * @param string           $source      Where the check comes from, for the order note.
	 * @return string Status constant.
	 */
	public static function check( WC_Order $order, ?Credentials $credentials, string $source ): string {
		$reference = (string) $order->get_meta( self::REFERENCE );
		if ( null === $credentials || '' === $reference ) {
			return Status::UNKNOWN;
		}
		$api    = new Api( $credentials );
		$latest = $api->check_status( $reference );
		if ( null === $latest ) {
			return Status::UNKNOWN;
		}
		if ( Status::PAID !== $latest->state ) {
			$older = array_reverse( array_diff( self::attempts( $order ), array( $reference ) ) );
			foreach ( array_slice( $older, 0, self::OLDER_ATTEMPTS ) as $attempt ) {
				$answer = $api->check_status( $attempt );
				if ( null === $answer ) {
					break;
				}
				if ( Status::PAID === $answer->state ) {
					return self::apply( $order, $answer, $source );
				}
			}
		}
		return self::apply( $order, $latest, $source );
	}

	/**
	 * Changes the order for a checked answer. A payment counts for any attempt of the
	 * order, any other state only for the latest one.
	 *
	 * @param WC_Order $order  Order.
	 * @param Answer   $answer Signed answer.
	 * @param string   $source Where the answer came from, for the order note.
	 * @return string Status constant.
	 */
	public static function apply( WC_Order $order, Answer $answer, string $source ): string {
		$counts = Status::PAID === $answer->state
			? self::belongs( $order, $answer->reference )
			: $order->get_meta( self::REFERENCE ) === $answer->reference;
		if ( ! $counts || $answer->not_found() ) {
			return Status::UNKNOWN;
		}

		switch ( $answer->state ) {
			case Status::PAID:
				if ( $order->is_paid() ) {
					self::note_extra_payment( $order, $answer );
					return Status::PAID;
				}
				if ( ! $answer->matches( (float) $order->get_total(), $order->get_currency() ) ) {
					$order->update_status(
						'on-hold',
						sprintf(
							/* translators: 1: amount, 2: currency. */
							__( 'WayForPay reports a payment of %1$s %2$s, which does not match the order. Check it in the merchant account.', 'ua-commerce-kit' ),
							Purchase::money( $answer->amount ),
							$answer->currency
						)
					);
					return Status::PENDING;
				}
				$order->add_order_note(
					sprintf(
						/* translators: 1: where the result came from, 2: masked card number, 3: bank authorization code. */
						__( 'WayForPay approved the payment (%1$s): card %2$s, authorization code %3$s.', 'ua-commerce-kit' ),
						$source,
						$answer->card,
						$answer->auth_code
					)
				);
				$order->payment_complete( $answer->reference );
				return Status::PAID;

			case Status::PENDING:
				if ( $order->has_status( 'pending' ) ) {
					$order->update_status( 'on-hold', __( 'WayForPay is still processing the payment.', 'ua-commerce-kit' ) );
				}
				return Status::PENDING;

			case Status::FAILED:
				if ( ! $order->is_paid() && ! $order->has_status( 'failed' ) ) {
					/* translators: %s: reason from WayForPay. */
					$order->update_status( 'failed', sprintf( __( 'WayForPay did not take the payment: %s.', 'ua-commerce-kit' ), $answer->reason ) );
				}
				return Status::FAILED;

			default:
				return $answer->state;
		}//end switch
	}

	/**
	 * Tells the owner once when the shopper has paid the same order a second time.
	 *
	 * @param WC_Order $order  Paid order.
	 * @param Answer   $answer Approved answer.
	 */
	private static function note_extra_payment( WC_Order $order, Answer $answer ): void {
		if ( in_array( $answer->reference, array( $order->get_transaction_id(), $order->get_meta( self::EXTRA_PAYMENT ) ), true ) ) {
			return;
		}
		$order->update_meta_data( self::EXTRA_PAYMENT, $answer->reference );
		$order->save();
		$order->add_order_note(
			sprintf(
				/* translators: 1: amount, 2: currency, 3: payment reference. */
				__( 'WayForPay approved one more payment for this paid order: %1$s %2$s, reference %3$s. Check it in the merchant account.', 'ua-commerce-kit' ),
				Purchase::money( $answer->amount ),
				$answer->currency,
				$answer->reference
			)
		);
	}
}
