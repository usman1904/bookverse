<?php
/**
 * Google Sheets copy. MySQL is the main database. After each change, this file
 * copies products, orders and customers to the "BookVerse Database" spreadsheet.
 * Orders made on the hosted site wait in the sheet and are brought into MySQL here.
 */
defined( 'ABSPATH' ) || exit;

/** Tries a request up to three times. Repeating is safe: a copy replaces the same rows. */
function bv_sheet_try( $request ) {
	for ( $try = 1; $try <= 3; $try++ ) {
		$res = $request();
		if ( ! is_wp_error( $res ) ) {
			break;
		}
	}
	return $res;
}

function bv_sheet_call( $action, $data = array() ) {
	$url = get_option( 'bv_sheets_url' );
	if ( ! $url ) {
		return new WP_Error( 'bv_sheets', 'Google Sheets is not connected yet.' );
	}
	$body = wp_json_encode( array( 'secret' => get_option( 'bv_sheets_secret' ), 'action' => $action ) + $data );
	$res  = bv_sheet_try( fn() => wp_remote_post( $url, array(
		'timeout'     => 45,
		'redirection' => 0,
		'headers'     => array( 'Content-Type' => 'application/json' ),
		'body'        => $body,
	) ) );
	// Google runs the script, then sends the reply from a second address that only accepts GET.
	$next = is_wp_error( $res ) ? '' : wp_remote_retrieve_header( $res, 'location' );
	if ( $next && in_array( wp_parse_url( $next, PHP_URL_HOST ), array( 'script.googleusercontent.com', wp_parse_url( $url, PHP_URL_HOST ) ), true ) ) {
		$res = bv_sheet_try( fn() => wp_remote_get( $next, array( 'timeout' => 45 ) ) );
	}
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'bv_sheets', 'Google Sheets could not be reached.' );
	}
	$out = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $out['ok'] ) ) {
		return new WP_Error( 'bv_sheets', 'Google Sheets refused the request: ' . sanitize_text_field( $out['error'] ?? 'unreadable reply' ) );
	}
	return $out;
}

/** One key for each thing that can be sold, e.g. BV-9780735211292-hardcover. */
function bv_sheet_key( $p ) {
	if ( $p->is_type( 'variation' ) ) {
		return wc_get_product( $p->get_parent_id() )->get_sku() . '-' . $p->get_attributes()['pa_format'];
	}
	return $p->get_sku();
}

function bv_sellable() {
	$out = array();
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'orderby' => 'title', 'order' => 'ASC' ) ) as $p ) {
		foreach ( $p->is_type( 'variable' ) ? array_map( 'wc_get_product', $p->get_children() ) : array( $p ) as $item ) {
			if ( $item && $p->get_sku() ) {
				$out[ bv_sheet_key( $item ) ] = $item;
			}
		}
	}
	return $out;
}

/** Changes when an order changes, so only new or edited orders are sent. */
function bv_sheet_mark( $o ) {
	return $o->get_status() . '|' . $o->get_total() . '|' . bv_order_channel( $o );
}
function bv_sheet_waiting( $all = false ) {
	$statuses = array_diff( array_keys( wc_get_order_statuses() ), array( 'wc-checkout-draft' ) );
	$orders   = wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'status' => $statuses, 'orderby' => 'ID', 'order' => 'ASC' ) );
	return $all ? $orders : array_values( array_filter( $orders, fn( $o ) => $o->get_meta( '_bv_sheet_mark' ) !== bv_sheet_mark( $o ) ) );
}

/** Saves one hosted order in MySQL. The web order number stops it from being saved twice. */
function bv_import_web_order( $w, $sellable ) {
	if ( wc_get_orders( array( 'limit' => 1, 'return' => 'ids', 'meta_key' => '_bv_web_id', 'meta_value' => $w['id'] ) ) ) {
		return;
	}
	$o     = wc_create_order();
	$short = false;
	$sum   = 0;
	foreach ( $w['items'] as $i ) {
		$p = $sellable[ $i['key'] ] ?? null;
		if ( ! $p ) {
			$short = true;
			continue;
		}
		$qty   = max( 1, (int) $i['qty'] );
		$line  = $qty * (float) $i['price'];
		$sum  += $line;
		$short = $short || $p->get_stock_quantity() < $qty;
		$o->add_product( $p, $qty, array( 'subtotal' => $line, 'total' => $line ) );
	}
	if ( $w['total'] > $sum ) {
		$ship = new WC_Order_Item_Shipping();
		$ship->set_method_title( 'Standard delivery' );
		$ship->set_total( $w['total'] - $sum );
		$o->add_item( $ship );
	}
	$address = array( 'first_name' => sanitize_text_field( $w['name'] ), 'city' => sanitize_text_field( $w['city'] ), 'country' => 'PK' );
	$o->set_address( $address, 'billing' );
	$o->set_address( $address, 'shipping' );
	$o->set_payment_method_title( sanitize_text_field( $w['payment'] ) );
	$o->set_date_created( strtotime( $w['date'] ) ); // Google sends UTC time.
	$o->update_meta_data( '_bv_channel', 'hosted' );
	$o->update_meta_data( '_bv_web_id', $w['id'] );
	$o->calculate_totals( false );
	// If the stock is no longer enough, staff decide what to do.
	$o->update_status( $short ? 'pending' : 'processing', $short ? 'Hosted order: please check the stock.' : 'Hosted order received.' );
}

/** The whole sync: hosted orders in, then a fresh copy out. */
function bv_sheet_sync( $all = false ) {
	global $wpdb;
	if ( ! $wpdb->get_var( "SELECT GET_LOCK('bv_sheet_sync', 5)" ) ) {
		return new WP_Error( 'bv_sheets', 'A copy is already running. Please try again in a moment.' );
	}
	try {
		$web = bv_sheet_call( 'webOrders' );
		if ( is_wp_error( $web ) ) {
			return $web;
		}
		$sellable = bv_sellable();
		foreach ( $web['orders'] as $w ) {
			bv_import_web_order( $w, $sellable );
		}

		$products = array();
		foreach ( bv_sellable() as $key => $p ) {
			$parent     = $p->get_parent_id() ? $p->get_parent_id() : $p->get_id();
			$products[] = array(
				'key'    => $key,
				'title'  => html_entity_decode( get_the_title( $parent ), ENT_QUOTES ),
				'author' => implode( ', ', bv_author_names( $parent ) ),
				'format' => $p->is_type( 'variation' ) ? $p->get_attribute( 'pa_format' ) : '',
				'price'  => (float) $p->get_price(),
				'stock'  => max( 0, (int) $p->get_stock_quantity() ),
			);
		}

		$changed = bv_sheet_waiting( $all );
		$orders  = array();
		foreach ( $changed as $o ) {
			$items = array();
			foreach ( $o->get_items() as $i ) {
				$items[] = array( 'title' => html_entity_decode( $i->get_name(), ENT_QUOTES ), 'qty' => $i->get_quantity() );
			}
			$web_id   = $o->get_meta( '_bv_web_id' );
			$orders[] = array(
				'id'       => $web_id ? $web_id : 'WP-' . $o->get_id(),
				'date'     => $o->get_date_created()->format( 'c' ),
				'channel'  => bv_channels()[ bv_order_channel( $o ) ],
				'customer' => trim( $o->get_formatted_billing_full_name() ),
				'city'     => $o->get_billing_city(),
				'items'    => $items,
				'total'    => (float) $o->get_total(),
				'payment'  => $o->get_payment_method_title(),
				'status'   => $o->get_status(),
			);
		}

		// Passwords, emails, phone numbers and street addresses stay in MySQL only.
		$customers = array();
		foreach ( get_users( array( 'role' => 'customer', 'fields' => 'ID' ) ) as $id ) {
			$c           = new WC_Customer( $id );
			$customers[] = array( 'id' => (int) $id, 'name' => $c->get_display_name(), 'city' => $c->get_billing_city(), 'orders' => $c->get_order_count(), 'spent' => (float) $c->get_total_spent(), 'joined' => $c->get_date_created() ? $c->get_date_created()->format( 'c' ) : '' );
		}

		$res = bv_sheet_call( 'saveCopy', compact( 'products', 'orders', 'customers' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		foreach ( $changed as $o ) {
			$o->update_meta_data( '_bv_sheet_mark', bv_sheet_mark( $o ) );
			$o->save_meta_data();
		}
		update_option( 'bv_sheets_last', time(), false );
		return array( 'products' => count( $products ), 'orders' => count( $orders ), 'customers' => count( $customers ), 'imported' => count( $web['orders'] ) );
	} finally {
		$wpdb->query( "SELECT RELEASE_LOCK('bv_sheet_sync')" );
	}
}

// Changes are copied in the background, so the customer never waits for Google.
function bv_sheet_queue() {
	if ( get_option( 'bv_sheets_url' ) && function_exists( 'as_enqueue_async_action' ) ) {
		as_enqueue_async_action( 'bv_sheet_sync', array(), 'bookverse', true );
	}
}
foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_process_shop_order_meta', 'woocommerce_process_product_meta', 'woocommerce_product_set_stock', 'woocommerce_variation_set_stock', 'woocommerce_created_customer', 'trashed_post' ) as $bv_hook ) {
	add_action( $bv_hook, 'bv_sheet_queue', 99, 0 );
}
/** Runs one background copy. A failure is recorded and tried again after a minute. */
function bv_sheet_job() {
	$res = bv_sheet_sync();
	if ( is_wp_error( $res ) ) {
		as_schedule_single_action( time() + MINUTE_IN_SECONDS, 'bv_sheet_retry', array(), 'bookverse', true );
		throw new Exception( $res->get_error_message() );
	}
}
add_action( 'bv_sheet_sync', 'bv_sheet_job' );
add_action( 'bv_sheet_retry', 'bv_sheet_job' );
// Every 15 minutes: collect hosted orders and repeat anything that failed.
add_action( 'action_scheduler_init', function () {
	if ( get_option( 'bv_sheets_url' ) && ! as_has_scheduled_action( 'bv_sheet_repeat', array(), 'bookverse' ) ) {
		as_schedule_recurring_action( time() + 60, 15 * MINUTE_IN_SECONDS, 'bv_sheet_repeat', array(), 'bookverse', true );
	}
} );
add_action( 'bv_sheet_repeat', 'bv_sheet_job' );

add_action( 'admin_menu', function () {
	add_submenu_page( 'woocommerce', 'Google Sheets copy', 'Google Sheets copy', 'manage_woocommerce', 'bv-sheets', 'bv_sheets_page' );
} );

function bv_sheets_page() {
	$result = null;
	$do     = isset( $_POST['bv_do'] ) ? sanitize_key( $_POST['bv_do'] ) : '';
	if ( $do ) {
		check_admin_referer( 'bv_sheets' );
		if ( 'connect' === $do ) {
			$url = esc_url_raw( trim( wp_unslash( $_POST['bv_url'] ?? '' ) ) );
			if ( ! preg_match( '#^https://script\.google\.com/macros/s/[\w-]+/exec$#', $url ) ) {
				$result = new WP_Error( 'bv_url', 'The address must be a Google Apps Script web app link ending in /exec.' );
			} else {
				update_option( 'bv_sheets_url', $url, false );
				if ( ! empty( $_POST['bv_secret'] ) ) {
					update_option( 'bv_sheets_secret', sanitize_text_field( wp_unslash( $_POST['bv_secret'] ) ), false );
				}
			}
		}
		$result = $result ?? bv_sheet_sync( 'now' !== $do );
	}
	$last = (int) get_option( 'bv_sheets_last' );
	echo '<div class="wrap"><h1>Google Sheets copy</h1><p>MySQL is the main database. The BookVerse Database spreadsheet is an automatic copy, so edits made in the sheet do not change the store.</p>';
	if ( is_wp_error( $result ) ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
	} elseif ( $result ) {
		echo '<div class="notice notice-success inline"><p>' . esc_html( sprintf( 'Copied %d products, %d orders and %d customers. Hosted orders brought in: %d.', $result['products'], $result['orders'], $result['customers'], $result['imported'] ) ) . '</p></div>';
	}
	echo '<form method="post">';
	wp_nonce_field( 'bv_sheets' );
	if ( $last ) {
		echo '<p><strong>Last copy:</strong> ' . esc_html( wp_date( 'j M Y, g:i a', $last ) ) . '. Orders waiting: ' . count( bv_sheet_waiting() ) . '</p>
			<p><button class="button button-primary" name="bv_do" value="now">Copy now</button> <button class="button" name="bv_do" value="all">Copy everything again</button></p>';
	}
	echo '<h2>Connection</h2><p><label>Web app link<br><input name="bv_url" class="large-text" value="' . esc_attr( get_option( 'bv_sheets_url' ) ) . '"></label></p>
		<p><label>Secret (leave empty to keep the saved one)<br><input name="bv_secret" type="password" class="regular-text" autocomplete="new-password"></label></p>
		<button class="button" name="bv_do" value="connect">Save and copy</button></form></div>';
}
