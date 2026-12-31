<?php
/**
 * Plugin Name: BookVerse Core
 * Description: Custom features for the BookVerse store: book catalog fields, recommendations, smart search, chatbot, Open Library import, Google Sheets copy, KPI dashboard, sales channels, sandbox payment, PWA settings and security.
 * Version: 1.2.0
 * Requires Plugins: woocommerce
 */
defined( 'ABSPATH' ) || exit;

define( 'BV_VERSION', '1.2.0' );
define( 'BV_DIR', plugin_dir_path( __FILE__ ) );
define( 'BV_URL', plugin_dir_url( __FILE__ ) );

// Each file holds one feature, so it can be read and explained on its own.
foreach ( array( 'catalog', 'recommender', 'search', 'chatbot', 'openlibrary', 'channels', 'sheets', 'analytics', 'gateway', 'pwa', 'security' ) as $bv_file ) {
	require_once BV_DIR . "inc/$bv_file.php";
}

// Tell WooCommerce this plugin works with its order tables (HPOS).
add_action( 'before_woocommerce_init', function () {
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
} );
