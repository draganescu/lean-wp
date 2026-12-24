<?php
namespace Events;

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
<h1><?php esc_html_e( 'This page does not exist', 'events' ); ?></h1>
<p><a href="<?= esc_url( home_url( '/' ) ) ?>"><?php esc_html_e( 'See all events', 'events' ); ?></a></p>
<?php
require __DIR__ . '/footer.php';
