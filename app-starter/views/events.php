<?php
namespace Events;

defined( 'ABSPATH' ) || exit;

$events = upcoming_events();

require __DIR__ . '/header.php';
?>
<h1><?php esc_html_e( 'Events', 'events' ); ?></h1>
<?php if ( ! $events ) : ?>
	<p><?php esc_html_e( 'There are no events yet.', 'events' ); ?></p>
<?php endif; ?>
<ul class="events">
	<?php foreach ( $events as $event ) : ?>
		<li>
			<a href="<?= esc_url( get_permalink( $event ) ) ?>"><?= esc_html( get_the_title( $event ) ) ?></a>
			<span><?= esc_html( start_time( $event->ID ) ) ?></span>
		</li>
	<?php endforeach; ?>
</ul>
<?php
require __DIR__ . '/footer.php';
