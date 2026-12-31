<?php
/** Catalog: author taxonomy, book fields (ISBN etc.) and shop filters. */
defined( 'ABSPATH' ) || exit;

function bv_book_fields() {
	return array(
		'_bv_isbn'      => 'ISBN-13',
		'_bv_publisher' => 'Publisher',
		'_bv_pages'     => 'Pages',
		'_bv_year'      => 'First published',
	);
}

// Authors are a taxonomy, so every author automatically gets an archive page.
add_action( 'init', function () {
	register_taxonomy( 'book_author', 'product', array(
		'labels'            => array( 'name' => 'Authors', 'singular_name' => 'Author', 'add_new_item' => 'Add new author' ),
		'public'            => true,
		'show_admin_column' => true,
		'show_in_rest'      => true,
		'rewrite'           => array( 'slug' => 'book-author' ),
		'capabilities'      => array(
			'manage_terms' => 'manage_product_terms',
			'edit_terms'   => 'edit_product_terms',
			'delete_terms' => 'delete_product_terms',
			'assign_terms' => 'assign_product_terms',
		),
	) );
} );

function bv_author_names( $product_id ) {
	$names = wp_get_post_terms( $product_id, 'book_author', array( 'fields' => 'names' ) );
	return is_wp_error( $names ) ? array() : $names;
}

/** ISBN-13 check: weights 1,3,1,3... must add up to a multiple of 10. */
function bv_valid_isbn13( $isbn ) {
	if ( ! preg_match( '/^97[89]\d{10}$/', $isbn ) ) {
		return false;
	}
	$sum = 0;
	foreach ( str_split( $isbn ) as $i => $digit ) {
		$sum += (int) $digit * ( $i % 2 ? 3 : 1 );
	}
	return 0 === $sum % 10;
}

// Admin: book fields on the product edit screen.
add_action( 'woocommerce_product_options_general_product_data', function () {
	echo '<div class="options_group">';
	foreach ( bv_book_fields() as $key => $label ) {
		woocommerce_wp_text_input( array( 'id' => $key, 'label' => $label ) );
	}
	echo '</div>';
} );

// WooCommerce checks the nonce and the user's permission before this hook runs.
add_action( 'woocommerce_admin_process_product_object', function ( $product ) {
	foreach ( bv_book_fields() as $key => $label ) {
		if ( ! isset( $_POST[ $key ] ) ) {
			continue;
		}
		$value = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
		if ( '_bv_isbn' === $key ) {
			$value = preg_replace( '/[^0-9]/', '', $value );
			if ( $value && ! bv_valid_isbn13( $value ) ) {
				WC_Admin_Meta_Boxes::add_error( 'The ISBN was not saved because its check digit is wrong.' );
				continue;
			}
		}
		$product->update_meta_data( $key, $value );
	}
} );

// Storefront: author under the title, on cards and on the product page.
function bv_show_author() {
	global $product;
	$links = get_the_term_list( $product->get_id(), 'book_author', '', ', ' );
	if ( $links && ! is_wp_error( $links ) ) {
		echo '<p class="bv-author">by ' . wp_kses_post( $links ) . '</p>';
	}
}
add_action( 'woocommerce_single_product_summary', 'bv_show_author', 6 );
add_action( 'woocommerce_after_shop_loop_item_title', function () {
	global $product;
	echo '<p class="bv-author">' . esc_html( implode( ', ', bv_author_names( $product->get_id() ) ) ) . '</p>';
}, 4 );

// Storefront: book details in the "Additional information" tab.
add_filter( 'woocommerce_display_product_attributes', function ( $rows, $product ) {
	foreach ( bv_book_fields() as $key => $label ) {
		$value = $product->get_meta( $key );
		if ( $value ) {
			$rows[ $key ] = array( 'label' => $label, 'value' => esc_html( $value ) );
		}
	}
	return $rows;
}, 10, 2 );
add_filter( 'woocommerce_product_tabs', function ( $tabs ) {
	global $product;
	if ( $product && $product->get_meta( '_bv_isbn' ) && empty( $tabs['additional_information'] ) ) {
		$tabs['additional_information'] = array( 'priority' => 20, 'callback' => 'woocommerce_product_additional_information_tab' );
	}
	if ( isset( $tabs['additional_information'] ) ) {
		$tabs['additional_information']['title'] = 'Book details';
	}
	unset( $tabs['description'] ); // Already shown beside the cover.
	return $tabs;
}, 98 );

/** Reads the shop filters from the URL and cleans them. */
function bv_filters() {
	$get = wp_unslash( $_GET );
	return array(
		'author' => isset( $get['bv_author'] ) ? sanitize_title( $get['bv_author'] ) : '',
		'cat'    => isset( $get['bv_cat'] ) ? sanitize_title( $get['bv_cat'] ) : '',
		'min'    => isset( $get['bv_min'] ) && is_numeric( $get['bv_min'] ) ? max( 0, (float) $get['bv_min'] ) : '',
		'max'    => isset( $get['bv_max'] ) && is_numeric( $get['bv_max'] ) ? max( 0, (float) $get['bv_max'] ) : '',
	);
}

add_action( 'woocommerce_product_query', function ( $query ) {
	$f   = bv_filters();
	$tax = (array) $query->get( 'tax_query' );
	if ( $f['author'] ) {
		$tax[] = array( 'taxonomy' => 'book_author', 'field' => 'slug', 'terms' => $f['author'] );
	}
	if ( $f['cat'] ) {
		$tax[] = array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => $f['cat'] );
	}
	$query->set( 'tax_query', $tax );

	$meta = (array) $query->get( 'meta_query' );
	if ( '' !== $f['min'] ) {
		$meta[] = array( 'key' => '_price', 'value' => $f['min'], 'compare' => '>=', 'type' => 'NUMERIC' );
	}
	if ( '' !== $f['max'] ) {
		$meta[] = array( 'key' => '_price', 'value' => $f['max'], 'compare' => '<=', 'type' => 'NUMERIC' );
	}
	$query->set( 'meta_query', $meta );
} );

function bv_filter_form() {
	$f      = bv_filters();
	$select = function ( $name, $taxonomy, $all, $current ) {
		$html = '<label>' . esc_html( $all[0] ) . '<select name="' . esc_attr( $name ) . '"><option value="">' . esc_html( $all[1] ) . '</option>';
		foreach ( get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => true ) ) as $term ) {
			$html .= '<option value="' . esc_attr( $term->slug ) . '"' . selected( $current, $term->slug, false ) . '>' . esc_html( $term->name ) . '</option>';
		}
		return $html . '</select></label>';
	};
	echo '<form class="bv-filters" method="get" action="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">';
	echo $select( 'bv_cat', 'product_cat', array( 'Subject', 'All subjects' ), $f['cat'] ); // phpcs:ignore -- escaped above.
	echo $select( 'bv_author', 'book_author', array( 'Author', 'All authors' ), $f['author'] ); // phpcs:ignore
	echo '<label>Min price<input type="number" min="0" name="bv_min" value="' . esc_attr( $f['min'] ) . '"></label>';
	echo '<label>Max price<input type="number" min="0" name="bv_max" value="' . esc_attr( $f['max'] ) . '"></label>';
	echo '<button class="button">Filter</button> <a class="bv-reset" href="' . esc_url( wc_get_page_permalink( 'shop' ) ) . '">Reset</a></form>';
}
add_action( 'woocommerce_before_shop_loop', 'bv_filter_form', 5 );
add_action( 'woocommerce_no_products_found', 'bv_filter_form', 5 );

add_filter( 'woocommerce_product_additional_information_heading', fn() => 'Book details' );

// Admin product list: give authors enough room and hide the unused brand column.
add_filter( 'manage_edit-product_columns', function ( $columns ) {
	unset( $columns['taxonomy-product_brand'] );
	return $columns;
}, 99 );
add_action( 'admin_head-edit.php', function () {
	echo '<style>.post-type-product .column-taxonomy-book_author{width:11%}</style>';
} );
