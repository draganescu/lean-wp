<?php
namespace Events;

defined( 'ABSPATH' ) || exit;

$event  = get_queried_object();
$left   = seats_left( $event->ID );
$answer = form_answer();

require __DIR__ . '/header.php';
?>
<article>
	<h1><?= esc_html( get_the_title( $event ) ) ?></h1>
	<p><?= esc_html( start_time( $event->ID ) ) ?></p>
	<?= wp_kses_post( wpautop( $event->post_content ) ) ?>
</article>

<?php if ( $answer ) : ?>
	<p role="status"><?= esc_html( $answer ) ?></p>
<?php endif; ?>

<?php if ( $left ) : ?>
	<form method="post" action="<?= esc_url( admin_url( 'admin-post.php' ) ) ?>">
		<h2><?php esc_html_e( 'Book a seat', 'events' ); ?></h2>
		<p>
			<?php
			/* translators: %d: number of seats */
			echo esc_html( sprintf( _n( '%d seat left', '%d seats left', $left, 'events' ), $left ) );
			?>
		</p>
		<input type="hidden" name="action" value="events_book">
		<input type="hidden" name="event" value="<?= absint( $event->ID ) ?>">
		<?php wp_nonce_field( 'events_book_' . $event->ID ); ?>
		<label><?php esc_html_e( 'Name', 'events' ); ?> <input name="name" autocomplete="name" required></label>
		<label><?php esc_html_e( 'Email', 'events' ); ?> <input name="email" type="email" autocomplete="email" required></label>
		<button><?php esc_html_e( 'Book', 'events' ); ?></button>
	</form>
<?php else : ?>
	<p><?php esc_html_e( 'This event is full.', 'events' ); ?></p>
<?php endif; ?>
<?php
require __DIR__ . '/footer.php';
