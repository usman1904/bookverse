<?php get_header(); ?>
<main id="main" class="site-main wrap">
<?php if ( have_posts() ) : while ( have_posts() ) : the_post(); ?>
	<article><h1><?php the_title(); ?></h1><?php the_content(); ?></article>
<?php endwhile; else : ?>
	<h1>Page not found</h1><p>This page does not exist. <a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Browse all books</a></p>
<?php endif; ?>
</main>
<?php get_footer(); ?>
