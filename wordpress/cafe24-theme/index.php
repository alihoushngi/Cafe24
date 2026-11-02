<?php
/**
 * Fallback template.
 *
 * @package Cafe24
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main class="c24-wp-fallback" style="max-width:40rem;margin:2rem auto;padding:1rem;font-family:sans-serif;">
	<h1><?php echo esc_html__( 'کافه ۲۴ / Cafe 24', 'cafe24' ); ?></h1>
	<p><?php echo esc_html__( 'برای منوی کامل از قالب صفحه منو استفاده کنید. افزونه cafe24-core باید فعال باشد.', 'cafe24' ); ?></p>
	<?php if ( have_posts() ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			?>
			<article <?php post_class(); ?>>
				<h2><?php the_title(); ?></h2>
				<?php the_content(); ?>
			</article>
		<?php endwhile; ?>
	<?php endif; ?>
</main>
<?php
get_footer();
