<?php
/** Smart search: ranks books by meaning-bearing words, handles synonyms and spelling mistakes. */
defined( 'ABSPATH' ) || exit;

function bv_synonyms() {
	return array(
		'programming' => 'software code', 'coding' => 'software code', 'programmer' => 'software code',
		'ai' => 'artificial intelligence', 'ml' => 'machine learning', 'money' => 'finance investing',
		'startup' => 'entrepreneurship', 'novel' => 'fiction', 'story' => 'fiction', 'productivity' => 'focus habit',
		'space' => 'astronomy universe', 'dsa' => 'algorithm data', 'pakistani' => 'pakistan', 'urdu' => 'pakistan',
	);
}

/** Finds the closest known word, allowing 1 typo in short words and 2 in long ones. */
function bv_correct( $word, $vocabulary ) {
	if ( isset( $vocabulary[ $word ] ) || strlen( $word ) < 4 ) {
		return $word;
	}
	$best  = $word;
	$limit = strlen( $word ) > 6 ? 2 : 1;
	foreach ( $vocabulary as $known => $unused ) {
		$known = (string) $known;
		if ( abs( strlen( $known ) - strlen( $word ) ) > $limit ) {
			continue;
		}
		$distance = levenshtein( $word, $known );
		if ( $distance <= $limit ) {
			$best  = $known;
			$limit = $distance - 1;
			if ( $limit < 1 ) {
				break;
			}
		}
	}
	return $best;
}

/** Returns product id => score, best first. */
function bv_search( $query, $limit = 24 ) {
	$index    = bv_index();
	$synonyms = bv_synonyms();
	$words    = array();
	foreach ( array_slice( bv_tokens( $query ), 0, 20 ) as $w ) {
		if ( isset( $synonyms[ $w ] ) ) {
			$words = array_merge( $words, bv_tokens( $synonyms[ $w ] ) );
		}
		$words[] = isset( $synonyms[ $w ] ) ? $w : bv_correct( $w, $index['idf'] );
	}
	$vector = bv_vector( array_count_values( $words ), $index['idf'] );
	$scores = array();
	foreach ( $index['vectors'] as $id => $book ) {
		$score = bv_cosine( $vector, $book );
		// A match in the title or author name is a strong signal.
		$score += 0.3 * count( array_intersect( array_unique( $words ), $index['titles'][ $id ] ) );
		if ( $score > 0.05 ) {
			$scores[ $id ] = $score;
		}
	}
	arsort( $scores );
	return array_slice( $scores, 0, $limit, true );
}

function bv_book_json( $id ) {
	$p = wc_get_product( $id );
	return array(
		'id'       => $id,
		'title'    => $p->get_name(),
		'author'   => implode( ', ', bv_author_names( $id ) ),
		'price'    => (float) $p->get_price(),
		'in_stock' => $p->is_in_stock(),
		'url'      => get_permalink( $id ),
		'image'    => wp_get_attachment_image_url( $p->get_image_id(), 'woocommerce_thumbnail' ),
	);
}

// Public endpoint used by the search box: /wp-json/bookverse/v1/search?q=...
add_action( 'rest_api_init', function () {
	register_rest_route( 'bookverse/v1', '/search', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array( 'q' => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ) ),
		'callback'            => fn( $r ) => array_map( 'bv_book_json', array_keys( bv_search( mb_substr( $r['q'], 0, 100 ), 6 ) ) ),
	) );
} );

// The normal results page uses the same ranking.
add_action( 'pre_get_posts', function ( $q ) {
	if ( is_admin() || ! $q->is_main_query() || ! $q->is_search() || 'product' !== $q->get( 'post_type' ) ) {
		return;
	}
	$ids = array_keys( bv_search( mb_substr( (string) $q->get( 's' ), 0, 100 ) ) );
	$q->set( 'post__in', $ids ? $ids : array( 0 ) );
	if ( empty( $_GET['orderby'] ) ) {
		$q->set( 'orderby', 'post__in' );
	}
	$q->set( 'bv_smart', true );
}, 20 );
add_filter( 'posts_search', fn( $sql, $q ) => $q->get( 'bv_smart' ) ? '' : $sql, 10, 2 );
