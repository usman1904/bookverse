<?php
/** Omni-channel: every order records where it came from: website, shop, social media or the hosted site. */
defined( 'ABSPATH' ) || exit;

function bv_channels() {
	return array( 'website' => 'Website', 'store' => 'Physical Store', 'social' => 'Social Media', 'hosted' => 'Hosted Site' );
}
function bv_order_channel( $order ) {
	$c = $order->get_meta( '_bv_channel' );
	return isset( bv_channels()[ $c ] ) ? $c : 'website';
}

// Orders placed through the checkout are website orders.
add_action( 'woocommerce_checkout_create_order', fn( $order ) => $order->update_meta_data( '_bv_channel', 'website' ) );

// Staff choose the channel when they enter an order by hand.
add_action( 'woocommerce_admin_order_data_after_order_details', function ( $order ) {
	woocommerce_wp_select( array(
		'id'            => '_bv_channel',
		'label'         => 'Sales channel',
		'value'         => bv_order_channel( $order ),
		'options'       => bv_channels(),
		'wrapper_class' => 'form-field-wide',
	) );
} );
add_action( 'woocommerce_process_shop_order_meta', function ( $order_id ) {
	$channel = isset( $_POST['_bv_channel'] ) ? sanitize_key( $_POST['_bv_channel'] ) : '';
	if ( isset( bv_channels()[ $channel ] ) ) {
		$order = wc_get_order( $order_id );
		$order->update_meta_data( '_bv_channel', $channel );
		$order->save();
	}
}, 60 );

add_filter( 'manage_woocommerce_page_wc-orders_columns', fn( $cols ) => $cols + array( 'bv_channel' => 'Channel' ) );
add_action( 'manage_woocommerce_page_wc-orders_custom_column', function ( $col, $order ) {
	if ( 'bv_channel' === $col ) {
		echo esc_html( bv_channels()[ bv_order_channel( $order ) ] );
	}
}, 10, 2 );
