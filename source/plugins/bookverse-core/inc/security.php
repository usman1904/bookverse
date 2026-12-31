<?php
/** Security: login limits, safe error messages, response headers and a smaller attack surface. */
defined( 'ABSPATH' ) || exit;

const BV_MAX_FAILS = 5;

function bv_login_key( $username ) {
	return 'bv_fail_' . md5( ( $_SERVER['REMOTE_ADDR'] ?? '' ) . '|' . strtolower( $username ) );
}
// After 5 wrong passwords, block that username from that address for 15 minutes.
add_action( 'wp_login_failed', function ( $username ) {
	$key = bv_login_key( $username );
	set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
} );
add_filter( 'authenticate', function ( $user, $username ) {
	if ( $username && (int) get_transient( bv_login_key( $username ) ) >= BV_MAX_FAILS ) {
		return new WP_Error( 'bv_locked', 'Too many failed attempts. Please try again in 15 minutes.' );
	}
	return $user;
}, 99, 2 );
add_action( 'wp_login', fn( $username ) => delete_transient( bv_login_key( $username ) ) );

// The same message for a wrong username and a wrong password, so accounts cannot be guessed.
add_filter( 'wp_login_errors', 'bv_generic_login_error' );
function bv_generic_login_error( $errors ) {
	if ( array_intersect( $errors->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
		return new WP_Error( 'bv_login', 'The login details are not correct.' );
	}
	return $errors;
}
add_filter( 'authenticate', function ( $user ) {
	return is_wp_error( $user ) ? bv_generic_login_error( $user ) : $user;
}, 100 );

// XML-RPC is not used and is a common target for password guessing.
add_filter( 'xmlrpc_enabled', '__return_false' );
remove_action( 'wp_head', 'wp_generator' );

// Do not reveal usernames to visitors.
add_filter( 'rest_endpoints', function ( $endpoints ) {
	if ( ! current_user_can( 'list_users' ) ) {
		unset( $endpoints['/wp/v2/users'], $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
	}
	return $endpoints;
} );
add_action( 'template_redirect', function () {
	if ( is_author() || isset( $_GET['author'] ) ) {
		wp_safe_redirect( home_url( '/' ), 301 );
		exit;
	}
}, 1 );

add_action( 'send_headers', function () {
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
} );
