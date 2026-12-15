<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$course_id   = absint( $attributes['courseId'] ?? 0 ) ?: get_the_ID();
$limit       = absint( $attributes['limit'] ?? 5 );
$show_summary= (bool) ( $attributes['showSummary'] ?? true );
// The course comes from the block attribute: show its reviews only where the course itself may be read
// (published and its password entered, or editable by this user).
if ( ! \LearnKit\Core\Access::can_read_course_public( (int) $course_id ) ) {
	return '';
}

global $wpdb;
$reviews = $wpdb->get_results( $wpdb->prepare(
	"SELECT * FROM {$wpdb->prefix}learnkit_reviews WHERE course_id = %d AND status = 'approved' ORDER BY created_at DESC LIMIT %d",
	$course_id, $limit
) );
?>
<div <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns attributes escaped by WordPress core.
echo get_block_wrapper_attributes( [ 'class' => 'lk-reviews-block' ] );
?>>
	<?php if ( $show_summary ) :
		$summary = $wpdb->get_row( $wpdb->prepare(
			"SELECT AVG(rating) AS avg, COUNT(*) AS total FROM {$wpdb->prefix}learnkit_reviews WHERE course_id = %d AND status = 'approved'",
			$course_id
		) );
		if ( $summary && $summary->total ) :
			$avg = round( (float) $summary->avg, 1 );
		?>
		<div class="lk-reviews-summary">
			<span class="lk-rs-score"><?php echo esc_html( $avg ); ?></span>
			<div class="lk-rs-stars">
				<?php for ( $i = 1; $i <= 5; $i++ ) echo '<span class="lk-star ' . ( $i <= $avg ? 'lk-star-filled' : 'lk-star-empty' ) . '">★</span>'; ?>
			</div>
			<span class="lk-rs-count"><?php echo esc_html( sprintf( /* translators: %1$d: total number of course reviews */ _n( '%1$d review', '%1$d reviews', (int) $summary->total, 'learnkit' ), (int) $summary->total ) ); ?></span>
		</div>
	<?php endif; endif; ?>

	<div class="lk-reviews-list">
		<?php foreach ( $reviews as $r ) :
			$user = get_userdata( (int) $r->user_id ); ?>
		<div class="lk-review-item">
			<div class="lk-review-header">
				<?php echo get_avatar( (int) $r->user_id, 40 ); // phpcs:ignore ?>
				<div>
					<strong><?php echo esc_html( $user ? $user->display_name : __( 'Anonymous', 'learnkit' ) ); ?></strong>
					<div class="lk-review-stars">
						<?php for ( $i = 1; $i <= 5; $i++ ) echo '<span class="lk-star ' . ( $i <= $r->rating ? 'lk-star-filled' : 'lk-star-empty' ) . '">★</span>'; ?>
					</div>
				</div>
			</div>
			<?php if ( $r->review ) : ?>
			<p class="lk-review-body"><?php echo esc_html( $r->review ); ?></p>
			<?php endif; ?>
		</div>
		<?php endforeach; ?>
	</div>
</div>
