<?php
namespace MyApp;

defined( 'ABSPATH' ) || exit;

require __DIR__ . '/header.php';
?>
<h1><?php esc_html_e( 'This page does not exist', 'my-app' ); ?></h1>
<?php
require __DIR__ . '/footer.php';
