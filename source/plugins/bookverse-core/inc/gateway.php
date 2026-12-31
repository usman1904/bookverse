<?php
/** Sandbox payment: shows an online payment flow without collecting card details or money. */
defined( 'ABSPATH' ) || exit;

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}
	class BV_Sandbox_Gateway extends WC_Payment_Gateway {
		public function __construct() {
			$this->id                 = 'bv_sandbox';
			$this->method_title       = 'BookVerse Sandbox';
			$this->method_description = 'Demonstration only. No card details are collected and no money moves.';
			$this->has_fields         = true;
			$this->form_fields        = array( 'enabled' => array( 'title' => 'Enable', 'type' => 'checkbox', 'label' => 'Enable sandbox payment', 'default' => 'yes' ) );
			$this->init_settings();
			$this->title   = 'Online payment (sandbox)';
			$this->enabled = $this->get_option( 'enabled' );
			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		}
		public function payment_fields() {
			echo '<p>Demo only. Do not enter card details anywhere. Choose the result to simulate:</p>
				<label><input type="radio" name="bv_result" value="approve" checked> Approved</label>
				<label><input type="radio" name="bv_result" value="decline"> Declined</label>';
		}
		public function process_payment( $order_id ) {
			$order  = wc_get_order( $order_id );
			$result = isset( $_POST['bv_result'] ) ? sanitize_key( $_POST['bv_result'] ) : 'decline';
			if ( 'approve' !== $result ) {
				$order->update_status( 'failed', 'Sandbox payment declined.' );
				wc_add_notice( 'The sandbox payment was declined. You can try again.', 'error' );
				return array( 'result' => 'failure' );
			}
			$order->payment_complete( 'SANDBOX-' . strtoupper( wp_generate_password( 8, false ) ) );
			WC()->cart->empty_cart();
			return array( 'result' => 'success', 'redirect' => $this->get_return_url( $order ) );
		}
	}
	add_filter( 'woocommerce_payment_gateways', fn( $g ) => array_merge( $g, array( 'BV_Sandbox_Gateway' ) ) );
}, 20 );
