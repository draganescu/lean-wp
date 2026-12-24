<?php defined( 'ABSPATH' ) || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= esc_html( get_bloginfo( 'name' ) ) ?></title>
	<?php wp_head(); ?>
</head>
<body>
	<h1><?= esc_html( get_bloginfo( 'name' ) ) ?></h1>
	<?php wp_footer(); ?>
</body>
</html>
