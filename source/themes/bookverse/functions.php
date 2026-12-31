<?php
/** BookVerse theme: only presentation lives here. Business features are in the BookVerse Core plugin. */
defined( 'ABSPATH' ) || exit;

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'woocommerce', array( 'thumbnail_image_width' => 400, 'single_image_width' => 600, 'product_grid' => array( 'default_columns' => 4, 'default_rows' => 3 ) ) );
} );
add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'bookverse', get_stylesheet_uri(), array( 'woocommerce-general' ), wp_get_theme()->get( 'Version' ) );
}, 20 );

// Show whole covers instead of cropped squares.
add_filter( 'woocommerce_get_image_size_thumbnail', fn() => array( 'width' => 400, 'height' => 600, 'crop' => 1 ) );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar' );

// Keep the cart number in the header correct after an AJAX "Add to cart".
function bookverse_cart_count() {
	return '<span class="count">' . ( WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0 ) . '</span>';
}
add_filter( 'woocommerce_add_to_cart_fragments', function ( $f ) {
	$f['.head-links .count'] = bookverse_cart_count();
	return $f;
} );
