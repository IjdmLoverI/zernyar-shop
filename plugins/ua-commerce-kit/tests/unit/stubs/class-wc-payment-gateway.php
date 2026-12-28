<?php
/**
 * The part of the WooCommerce class the gateway tests need.
 *
 * @package UaCommerceKit
 */

abstract class WC_Payment_Gateway {

	/**
	 * @var string
	 */
	public $enabled = 'yes';

	/**
	 * @return bool
	 */
	public function is_available() {
		return 'yes' === $this->enabled;
	}
}
