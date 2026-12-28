<?php
/**
 * Unit tests run without WordPress: Brain Monkey stands in for its functions.
 *
 * @package UaCommerceKit
 */

define( 'ABSPATH', __DIR__ . '/' );

require dirname( __DIR__, 4 ) . '/vendor/autoload.php';
require __DIR__ . '/stubs/class-wc-payment-gateway.php';
