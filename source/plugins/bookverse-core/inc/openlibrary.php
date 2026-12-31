<?php
/** Third-party REST API: fetch book details from Open Library by ISBN and save them as a draft. */
defined( 'ABSPATH' ) || exit;

function bv_ol_get( $path ) {
	$res = wp_safe_remote_get( 'https://openlibrary.org' . $path, array( 'timeout' => 10, 'user-agent' => 'BookVerse-Lab/1.0' ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'bv_api', 'Open Library could not be reached.', array( 'status' => 502 ) );
	}
	if ( 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'bv_missing', 'Open Library has no book with this ISBN.', array( 'status' => 404 ) );
	}
	$data = json_decode( wp_remote_retrieve_body( $res ), true );
	return is_array( $data ) ? $data : new WP_Error( 'bv_api', 'Open Library sent an unreadable reply.', array( 'status' => 502 ) );
}

function bv_ol_lookup( $isbn ) {
	$isbn = preg_replace( '/[^0-9]/', '', $isbn );
	if ( ! bv_valid_isbn13( $isbn ) ) {
		return new WP_Error( 'bv_isbn', 'This is not a valid ISBN-13.', array( 'status' => 400 ) );
	}
	$cached = get_transient( "bv_ol_$isbn" );
	if ( $cached ) {
		return $cached;
	}
	$d = bv_ol_get( "/isbn/$isbn.json" );
	if ( is_wp_error( $d ) ) {
		return $d;
	}
	// The author name is stored in a separate record.
	$refs = $d['authors'] ?? array();
	if ( ! $refs && ! empty( $d['works'][0]['key'] ) ) {
		$work = bv_ol_get( $d['works'][0]['key'] . '.json' );
		$refs = is_wp_error( $work ) ? array() : array_column( $work['authors'] ?? array(), 'author' );
	}
	$authors = array();
	foreach ( array_slice( $refs, 0, 3 ) as $ref ) {
		$a = empty( $ref['key'] ) ? null : bv_ol_get( $ref['key'] . '.json' );
		if ( $a && ! is_wp_error( $a ) && ! empty( $a['name'] ) ) {
			$authors[] = sanitize_text_field( $a['name'] );
		}
	}
	$book = array(
		'isbn'      => $isbn,
		'title'     => sanitize_text_field( $d['title'] ?? '' ),
		'authors'   => $authors,
		'publisher' => sanitize_text_field( $d['publishers'][0] ?? '' ),
		'pages'     => (int) ( $d['number_of_pages'] ?? 0 ),
		'published' => sanitize_text_field( $d['publish_date'] ?? '' ),
	);
	set_transient( "bv_ol_$isbn", $book, DAY_IN_SECONDS );
	return $book;
}

/** Always a draft: outside data can be wrong, so a person checks it before it is sold. */
function bv_ol_create_draft( $book ) {
	if ( '' === $book['title'] ) {
		return new WP_Error( 'bv_title', 'The Open Library record has no title, so it was not imported.' );
	}
	$existing = wc_get_products( array( 'limit' => 1, 'return' => 'ids', 'status' => array( 'publish', 'draft', 'private', 'pending' ), 'meta_key' => '_bv_isbn', 'meta_value' => $book['isbn'] ) );
	if ( $existing ) {
		return new WP_Error( 'bv_exists', 'A book with this ISBN is already in the catalog.' );
	}
	$p = new WC_Product_Simple();
	$p->set_name( $book['title'] );
	$p->set_status( 'draft' );
	$p->update_meta_data( '_bv_isbn', $book['isbn'] );
	$p->update_meta_data( '_bv_publisher', $book['publisher'] );
	$p->update_meta_data( '_bv_pages', $book['pages'] ? $book['pages'] : '' );
	$id = $p->save();
	wp_set_object_terms( $id, $book['authors'], 'book_author' );
	return $id;
}

// Staff-only endpoint: /wp-json/bookverse/v1/isbn/9780132350884
add_action( 'rest_api_init', function () {
	register_rest_route( 'bookverse/v1', '/isbn/(?P<isbn>[0-9-]{13,17})', array(
		'methods'             => 'GET',
		'permission_callback' => fn() => current_user_can( 'edit_products' ),
		'callback'            => fn( $r ) => bv_ol_lookup( $r['isbn'] ),
	) );
} );

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=product', 'Import by ISBN', 'Import by ISBN', 'edit_products', 'bv-import', 'bv_import_page' );
} );

function bv_import_page() {
	$isbn  = '';
	$book  = null;
	$saved = null;
	if ( isset( $_POST['bv_isbn'] ) ) {
		check_admin_referer( 'bv_import' );
		$isbn = sanitize_text_field( wp_unslash( $_POST['bv_isbn'] ) );
		$book = bv_ol_lookup( $isbn );
		if ( ! is_wp_error( $book ) && isset( $_POST['bv_save'] ) ) {
			$saved = bv_ol_create_draft( $book );
		}
	}
	echo '<div class="wrap"><h1>Import a book by ISBN</h1><p>Book details come from the Open Library REST API. New books are saved as drafts so you can check them first.</p><form method="post">';
	wp_nonce_field( 'bv_import' );
	echo '<input name="bv_isbn" class="regular-text" placeholder="ISBN-13" value="' . esc_attr( $isbn ) . '" required> <button class="button button-primary">Look up</button>';
	foreach ( array( $book, $saved ) as $result ) {
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
		}
	}
	if ( $book && ! is_wp_error( $book ) ) {
		echo '<table class="widefat striped" style="max-width:640px;margin:16px 0"><tbody>';
		foreach ( $book as $k => $v ) {
			echo '<tr><th>' . esc_html( ucfirst( $k ) ) . '</th><td>' . esc_html( is_array( $v ) ? implode( ', ', $v ) : $v ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( is_int( $saved ) ) {
			echo '<div class="notice notice-success inline"><p>Draft created. <a href="' . esc_url( get_edit_post_link( $saved ) ) . '">Add price, stock and cover</a></p></div>';
		} else {
			echo '<button class="button" name="bv_save" value="1">Save as draft book</button>';
		}
	}
	echo '</form></div>';
}
