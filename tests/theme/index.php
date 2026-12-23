<?php
/**
 * A small classic theme that calls what most themes call.
 */
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head><?php wp_head(); ?></head>
<body <?php body_class(); ?>>
<?php
wp_body_open();
wp_nav_menu( array( 'theme_location' => 'main' ) );
if ( is_active_sidebar( 'side' ) ) {
	dynamic_sidebar( 'side' );
}
while ( have_posts() ) {
	the_post();
	the_title( '<h1>', '</h1>' );
	the_content();
	comments_template();
}
wp_footer();
?>
</body>
</html>
