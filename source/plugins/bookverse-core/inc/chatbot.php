<?php
/**
 * "Verse", the support chatbot. It finds the customer's intent with keyword
 * rules, then answers from store settings, the smart search or the customer's
 * own orders. It runs on this server, so no chat text goes to another company.
 */
defined( 'ABSPATH' ) || exit;

function bv_chat_intent( $m ) {
	$rules = array(
		'order'    => '/\b(track|my orders?|order status|where.*order)\b/',
		'delivery' => '/\b(deliver\w*|shipping|ship|how long|arrive)\b/',
		'returns'  => '/\b(return\w*|refund\w*|exchange|damaged)\b/',
		'payment'  => '/\b(pay\w*|cash|cod|card|jazzcash|easypaisa)\b/',
		'human'    => '/\b(human|agent|contact|complain\w*|phone|email)\b/',
		'hello'    => '/^\s*(hi|hello|hey|salam|assalam\w*)\b[\s\w!.]{0,12}$/',
		'thanks'   => '/\b(thanks|thank you|shukriya)\b/',
	);
	foreach ( $rules as $intent => $pattern ) {
		if ( preg_match( $pattern, $m ) ) {
			return $intent;
		}
	}
	return 'books';
}

function bv_chat_reply( $message, $user_id ) {
	$m = strtolower( trim( $message ) );
	switch ( bv_chat_intent( $m ) ) {
		case 'hello':
			return array( 'text' => 'Hello! I can suggest books, check your order, or answer questions about delivery, payment and returns.' );
		case 'thanks':
			return array( 'text' => 'You are welcome. Happy reading!' );
		case 'delivery':
			return array( 'text' => 'Delivery is Rs 200 across Pakistan and free for orders of Rs 5,000 or more. Orders usually arrive in 3 to 5 working days.' );
		case 'returns':
			return array( 'text' => 'You can return an unused book within 7 days of delivery. If it arrived damaged, we replace it for free.' );
		case 'payment':
			return array( 'text' => 'You can pay by Cash on Delivery. The sandbox payment option is only for demonstration and never asks for card details.' );
		case 'human':
			return array( 'text' => 'Please use the details on our Help page and the support team will get back to you.' );
		case 'order':
			if ( ! $user_id ) {
				return array( 'text' => 'Please log in to My Account first. I only show order details to the customer who placed the order.' );
			}
			$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 3 ) );
			if ( ! $orders ) {
				return array( 'text' => 'I could not find any orders on your account yet.' );
			}
			$lines = array_map( fn( $o ) => sprintf( 'Order #%s: %s, Rs %s', $o->get_order_number(), wc_get_order_status_name( $o->get_status() ), number_format( $o->get_total() ) ), $orders );
			return array( 'text' => "Your latest orders:\n" . implode( "\n", $lines ) );
	}

	// Book request, with an optional budget such as "under 2000".
	$budget = 0;
	if ( preg_match( '/\b(?:under|below|less than|within|upto|up to)\s*(?:rs\.?|pkr)?\s*([\d,]+)/', $m, $found ) ) {
		$budget = (int) str_replace( ',', '', $found[1] );
		$m      = str_replace( $found[0], '', $m );
	}
	$ids = array_keys( bv_search( $m, 36 ) );
	if ( ! $ids && $budget ) {
		$ids = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'return' => 'ids', 'orderby' => 'popularity' ) );
	}
	$books = array();
	foreach ( $ids as $id ) {
		$book = bv_book_json( $id );
		if ( $book['in_stock'] && ( ! $budget || $book['price'] <= $budget ) ) {
			$books[] = $book;
		}
		if ( count( $books ) >= 3 ) {
			break;
		}
	}
	if ( ! $books ) {
		return array( 'text' => 'I could not find a matching book. Try a subject, an author, or something like "business books under 2000".' );
	}
	return array( 'text' => $budget ? sprintf( 'These fit a budget of Rs %s:', number_format( $budget ) ) : 'Here is what I found:', 'books' => $books );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'bookverse/v1', '/chat', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'args'                => array( 'message' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ) ),
		'callback'            => function ( $r ) {
			// Limit each visitor to 30 messages a minute.
			$key   = 'bv_chat_' . md5( $_SERVER['REMOTE_ADDR'] ?? '' );
			$count = (int) get_transient( $key );
			if ( $count >= 30 ) {
				return new WP_Error( 'bv_busy', 'Too many messages. Please wait a minute.', array( 'status' => 429 ) );
			}
			set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
			// get_current_user_id() is only set when the request carries a valid login nonce.
			return bv_chat_reply( mb_substr( $r['message'], 0, 300 ), get_current_user_id() );
		},
	) );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_script( 'bv-app', BV_URL . 'assets/app.js', array(), BV_VERSION, true );
	wp_localize_script( 'bv-app', 'BV', array(
		'api'   => esc_url_raw( rest_url( 'bookverse/v1/' ) ),
		'nonce' => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
	) );
} );
