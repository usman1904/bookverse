<?php get_header(); ?>
<section class="hero"><div class="wrap">
	<div><h1>Find the book you will actually finish.</h1>
	<p>Textbooks, business reads and great fiction, delivered across Pakistan. Pay in cash when your books arrive.</p>
	<a class="button" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Browse all books</a></div>
	<div class="hero-books">
	<?php foreach ( wc_get_products( array( 'featured' => true, 'limit' => 3, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $p ) : ?>
		<a href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo $p->get_image( 'woocommerce_thumbnail' ); // phpcs:ignore ?></a>
	<?php endforeach; ?>
	</div>
</div></section>
<main id="main" class="site-main wrap">
	<h2>Browse by subject</h2>
	<ul class="subjects">
	<?php foreach ( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) ) as $t ) : ?>
		<li><a href="<?php echo esc_url( get_term_link( $t ) ); ?>"><?php echo esc_html( $t->name ); ?> <span><?php echo (int) $t->count; ?> books</span></a></li>
	<?php endforeach; ?>
	</ul>
	<h2>Best sellers</h2>
	<?php echo do_shortcode( '[products limit="8" columns="4" orderby="popularity" order="DESC"]' ); ?>
</main>
<?php get_footer(); ?>
