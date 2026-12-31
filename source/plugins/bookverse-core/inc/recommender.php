<?php
/**
 * Recommendations: content-based filtering (TF-IDF + cosine similarity)
 * combined with a small "bought together" score from past orders.
 *
 * TF-IDF gives a word a high weight when it is common in one book but rare in
 * the catalog. Cosine similarity then compares two books' word weights
 * (0 = nothing in common, 1 = identical).
 */
defined( 'ABSPATH' ) || exit;

const BV_CONTENT_WEIGHT  = 0.8;
const BV_PURCHASE_WEIGHT = 0.2;

function bv_tokens( $text ) {
	static $stop = null;
	if ( null === $stop ) {
		$stop = array_flip( explode( ' ', 'a an and are as at be book books by can for from has have how i in into is it its me my of on or our some that the their them they this to was what when which who why will with you your want need find show about like looking good' ) );
	}
	$text  = strtolower( remove_accents( wp_strip_all_tags( $text ) ) );
	$words = array();
	foreach ( preg_split( '/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		if ( isset( $stop[ $w ] ) || strlen( $w ) < 2 ) {
			continue;
		}
		// Very light stemming: "habits" and "habit" count as the same word.
		if ( strlen( $w ) > 3 && 's' === substr( $w, -1 ) && 'ss' !== substr( $w, -2 ) ) {
			$w = substr( $w, 0, -1 );
		}
		$words[] = $w;
	}
	return $words;
}

/** Builds (and caches) the word weights of every published book. */
function bv_index() {
	$index = get_transient( 'bv_index' );
	if ( is_array( $index ) ) {
		return $index;
	}
	$counts = array();
	$titles = array();
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'publish' ) ) as $p ) {
		$id     = $p->get_id();
		$cats   = implode( ' ', wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'names' ) ) );
		$tags   = implode( ' ', wp_get_post_terms( $id, 'product_tag', array( 'fields' => 'names' ) ) );
		$author = implode( ' ', bv_author_names( $id ) );
		// Title, author, subject and tags are repeated so they matter more than the description.
		$text          = str_repeat( $p->get_name() . ' ' . $author . ' ' . $cats . ' ' . $tags . ' ', 2 ) . $p->get_description();
		$counts[ $id ] = array_count_values( bv_tokens( $text ) );
		$titles[ $id ] = array_unique( bv_tokens( $p->get_name() . ' ' . $author ) );
	}

	$df = array(); // In how many books does each word appear?
	foreach ( $counts as $words ) {
		foreach ( $words as $w => $n ) {
			$df[ $w ] = ( $df[ $w ] ?? 0 ) + 1;
		}
	}
	$total = max( 1, count( $counts ) );
	$idf   = array();
	foreach ( $df as $w => $n ) {
		$idf[ $w ] = log( ( 1 + $total ) / ( 1 + $n ) ) + 1;
	}
	$vectors = array();
	foreach ( $counts as $id => $words ) {
		$vectors[ $id ] = bv_vector( $words, $idf );
	}
	$index = compact( 'vectors', 'idf', 'titles' );
	set_transient( 'bv_index', $index, DAY_IN_SECONDS );
	return $index;
}

/** Turns word counts into weights with length 1, so long texts get no advantage. */
function bv_vector( $counts, $idf ) {
	$v = array();
	foreach ( $counts as $w => $n ) {
		if ( isset( $idf[ $w ] ) ) {
			$v[ $w ] = ( 1 + log( $n ) ) * $idf[ $w ];
		}
	}
	$length = sqrt( array_sum( array_map( fn( $x ) => $x * $x, $v ) ) );
	return $length ? array_map( fn( $x ) => $x / $length, $v ) : array();
}

function bv_cosine( $a, $b ) {
	$sum = 0;
	foreach ( array_intersect_key( $a, $b ) as $w => $x ) {
		$sum += $x * $b[ $w ];
	}
	return $sum;
}

/** How often each pair of books was bought in the same order. */
function bv_bought_together() {
	$pairs = get_transient( 'bv_pairs' );
	if ( is_array( $pairs ) ) {
		return $pairs;
	}
	$pairs = array();
	foreach ( wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'status' => array( 'processing', 'completed' ) ) ) as $order ) {
		$ids = array_unique( array_map( fn( $item ) => $item->get_product_id(), $order->get_items() ) );
		foreach ( $ids as $a ) {
			foreach ( $ids as $b ) {
				if ( $a !== $b ) {
					$pairs[ $a ][ $b ] = ( $pairs[ $a ][ $b ] ?? 0 ) + 1;
				}
			}
		}
	}
	set_transient( 'bv_pairs', $pairs, HOUR_IN_SECONDS );
	return $pairs;
}

/** Recommends books for one or more source books. Returns id => [score, reason]. */
function bv_recommend( $source_ids, $limit = 4 ) {
	$source_ids = array_map( 'intval', (array) $source_ids );
	$index      = bv_index();
	$pairs      = bv_bought_together();
	$scores     = array();
	foreach ( $source_ids as $src ) {
		if ( empty( $index['vectors'][ $src ] ) ) {
			continue;
		}
		$max_pair = max( array_merge( array( 1 ), array_values( $pairs[ $src ] ?? array() ) ) );
		foreach ( $index['vectors'] as $id => $vector ) {
			if ( in_array( $id, $source_ids, true ) ) {
				continue;
			}
			$content       = bv_cosine( $index['vectors'][ $src ], $vector );
			$bought        = ( $pairs[ $src ][ $id ] ?? 0 ) / $max_pair;
			$scores[ $id ] = ( $scores[ $id ] ?? 0 ) + BV_CONTENT_WEIGHT * $content + BV_PURCHASE_WEIGHT * $bought;
		}
	}
	arsort( $scores );
	$out = array();
	foreach ( $scores as $id => $score ) {
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_in_stock() || $score <= 0 ) {
			continue;
		}
		$out[ $id ] = array( 'score' => round( $score / count( $source_ids ), 4 ), 'reason' => bv_reason( $source_ids, $id ) );
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/** A short, honest explanation shown under each recommendation. */
function bv_reason( $source_ids, $id ) {
	foreach ( $source_ids as $src ) {
		$same = array_intersect( bv_author_names( $src ), bv_author_names( $id ) );
		if ( $same ) {
			return 'Also by ' . reset( $same );
		}
	}
	foreach ( $source_ids as $src ) {
		$tags = array_intersect(
			wp_get_post_terms( $src, 'product_tag', array( 'fields' => 'names' ) ),
			wp_get_post_terms( $id, 'product_tag', array( 'fields' => 'names' ) )
		);
		if ( $tags ) {
			return 'Both cover ' . reset( $tags );
		}
	}
	$pairs = bv_bought_together();
	foreach ( $source_ids as $src ) {
		if ( ! empty( $pairs[ $src ][ $id ] ) ) {
			return 'Bought together before';
		}
	}
	return 'Similar subject';
}

/** Books this customer has bought (most recent orders first). */
function bv_customer_books( $user_id ) {
	$ids = array();
	foreach ( wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 10, 'status' => array( 'processing', 'completed' ) ) ) as $order ) {
		foreach ( $order->get_items() as $item ) {
			$ids[] = $item->get_product_id();
		}
	}
	return array_values( array_unique( $ids ) );
}

function bv_render_recommendations( $recs, $title ) {
	if ( ! $recs ) {
		return;
	}
	echo '<section class="bv-recs"><h2>' . esc_html( $title ) . '</h2><ul class="products columns-4">';
	foreach ( $recs as $id => $rec ) {
		$GLOBALS['post'] = get_post( $id );
		setup_postdata( $GLOBALS['post'] );
		$GLOBALS['bv_reason'] = $rec['reason'];
		wc_get_template_part( 'content', 'product' );
	}
	unset( $GLOBALS['bv_reason'] );
	wp_reset_postdata();
	echo '</ul></section>';
}
add_action( 'woocommerce_after_shop_loop_item_title', function () {
	if ( ! empty( $GLOBALS['bv_reason'] ) ) {
		echo '<p class="bv-reason">' . esc_html( $GLOBALS['bv_reason'] ) . '</p>';
	}
}, 12 );

// Use our recommendations instead of WooCommerce's random related products.
add_action( 'init', function () {
	remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_related_products', 20 );
} );
add_action( 'woocommerce_after_single_product_summary', function () {
	bv_render_recommendations( bv_recommend( get_the_ID(), 4 ), 'You may also like' );
}, 20 );
add_action( 'woocommerce_account_dashboard', function () {
	$books = bv_customer_books( get_current_user_id() );
	if ( $books ) {
		bv_render_recommendations( bv_recommend( $books, 4 ), 'Recommended for you' );
	}
} );

// Rebuild the saved data when books or orders change.
add_action( 'save_post_product', fn() => delete_transient( 'bv_index' ) );
add_action( 'woocommerce_update_product', fn() => delete_transient( 'bv_index' ) );
add_action( 'woocommerce_order_status_changed', fn() => delete_transient( 'bv_pairs' ) );
