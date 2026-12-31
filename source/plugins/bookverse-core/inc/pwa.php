<?php
/**
 * PWA settings. The SuperPWA plugin makes the manifest and service worker (as in Lab 8).
 * This file only adjusts it through its official hooks.
 */
defined( 'ABSPATH' ) || exit;

// Personal pages are never saved on the device, because it may be shared.
add_filter( 'superpwa_sw_never_cache_urls', function ( $list ) {
	return $list . ',/\/(cart|checkout|my-account)(\/|\?|$)/,/wp-json/,/wc-ajax/,/add-to-cart/';
} );

// Show the offline page when the store cannot be reached, also for the personal pages above.
add_filter( 'superpwa_sw_template', function ( $js ) {
	$js = str_replace( 'return caches.match(e.request.url);', 'return caches.match(e.request.url).then(function(saved) { return saved || caches.match(offlinePage); });', $js );
	// Save only successful pages, not error pages.
	$js = str_replace( 'cache.put(e.request, response.clone());', 'if ( response.ok ) { cache.put(e.request, response.clone()); }', $js );
	return preg_replace(
		'/(if \( ! neverCacheUrls\.every\(checkNeverCacheList, e\.request\.url\) \) \{)/',
		"$1\n\t  if ( e.request.mode === 'navigate' && e.request.method === 'GET' && ! /wp-admin|wp-login/.test(e.request.url) ) {\n\t    e.respondWith( fetch(e.request).catch(function() { return caches.match(offlinePage); }) );\n\t  }",
		$js
	);
}, 1 ); // Runs before SuperPWA compresses the file.

// Keep the app shortcut inside the store.
add_filter( 'superpwa_manifest', function ( $manifest ) {
	if ( isset( $manifest['shortcuts'][0] ) ) {
		$manifest['shortcuts'][0]['name'] = 'All books';
		$manifest['shortcuts'][0]['url']  = wp_make_link_relative( wc_get_page_permalink( 'shop' ) );
	}
	return $manifest;
} );
