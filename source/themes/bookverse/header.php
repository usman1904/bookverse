<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class( 'woocommerce' ); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Skip to content</a>
<header class="site-head"><div class="wrap">
	<a class="logo" href="<?php echo esc_url( home_url( '/' ) ); ?>">Book<b>Verse</b></a>
	<button class="bv-menu" type="button" aria-expanded="false">Menu</button>
	<nav class="site-nav" aria-label="Main">
		<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">All books</a>
		<a href="<?php echo esc_url( home_url( '/about/' ) ); ?>">About</a>
		<a href="<?php echo esc_url( home_url( '/help/' ) ); ?>">Help</a>
	</nav>
	<form class="bv-search" role="search" action="<?php echo esc_url( home_url( '/' ) ); ?>">
		<input type="search" name="s" value="<?php echo esc_attr( get_search_query( false ) ); ?>" placeholder="Search by title, author or topic" aria-label="Search books" autocomplete="off">
		<input type="hidden" name="post_type" value="product">
	</form>
	<div class="head-links">
		<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php echo is_user_logged_in() ? 'My account' : 'Log in'; ?></a>
		<a href="<?php echo esc_url( wc_get_cart_url() ); ?>">Cart <?php echo bookverse_cart_count(); // phpcs:ignore -- integer only. ?></a>
	</div>
</div></header>
