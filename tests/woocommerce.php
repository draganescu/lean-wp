<?php
/**
 * Runs a small shop, to check the largest plugin that people use.
 *
 * Usage: php tests/woocommerce.php <site-dir>
 */

$_SERVER['HTTP_HOST']   = substr( getenv( 'LEAN_URL' ), strlen( 'http://' ) );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require $argv[1] . '/wp-load.php';

$failures = 0;

function check( string $what, bool $passed ): void {
	global $failures;
	echo $passed ? '  ok    ' : '  FAIL  ', $what, "\n";
	$failures += $passed ? 0 : 1;
}

echo "WooCommerce\n";
// Otherwise the first visit to the admin goes to the welcome screen.
delete_transient( '_wc_activation_redirect' );

$product = new WC_Product_Simple();
$product->set_props( array( 'name' => 'Lean mug', 'regular_price' => '12.50', 'status' => 'publish' ) );
$product->save();
update_option( 'woocommerce_coming_soon', 'no' );
check( 'find a product', array( $product->get_id() ) === wc_get_products( array( 'search' => 'mug', 'return' => 'ids' ) ) );

$order = wc_create_order();
$order->add_product( $product, 2 );
$order->set_address( array( 'first_name' => 'Ada', 'email' => 'ada@example.org' ), 'billing' );
$order->calculate_totals();
$order->update_status( 'processing' );
check( 'take an order', '25.00' === wc_get_order( $order->get_id() )->get_total() );

$pages = array(
	'product' => array( $product->get_permalink(), '12.50' ),
	'shop'    => array( wc_get_page_permalink( 'shop' ), 'Lean mug' ),
	'cart'    => array( add_query_arg( 'add-to-cart', $product->get_id(), wc_get_page_permalink( 'cart' ) ), '' ),
	'account' => array( wc_get_page_permalink( 'myaccount' ), 'password' ),
);
foreach ( $pages as $page => list( $url, $text ) ) {
	$response = wp_remote_get( add_query_arg( 'lean_theme', 'checks', $url ), array( 'timeout' => 30, 'redirection' => 0 ) );
	$body     = wp_remote_retrieve_body( $response );
	$passed   = in_array( wp_remote_retrieve_response_code( $response ), array( 200, 302 ), true ) && ( '' === $text || str_contains( $body, $text ) );
	check( "open the $page page", $passed );
	if ( ! $passed ) {
		echo '        ', wp_remote_retrieve_response_code( $response ), ' ', substr( $body, 0, 300 ), "\n";
	}
}
exit( $failures ? 1 : 0 );
