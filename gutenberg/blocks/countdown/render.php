<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$course_id    = absint( $attributes['courseId'] ?? 0 ) ?: get_the_ID();
$custom_date  = sanitize_text_field( $attributes['customDate'] ?? '' );
$expire_msg   = esc_html( $attributes['expireMessage'] ?? __( 'Enrollment has closed.', 'learnkit' ) );
$show_labels  = (bool) ( $attributes['showLabels'] ?? true );

$target = 0;
if ( ! $custom_date && ! \LearnKit\Core\Access::can_list_course( (int) $course_id ) ) {
	return '';
}
if ( $custom_date ) {
	$target = strtotime( $custom_date );
} else {
	$start = get_post_meta( $course_id, '_learnkit_start_date', true );
	if ( $start ) $target = strtotime( $start );
}
if ( ! $target ) return;
$uid = 'lk-cd-' . uniqid();
?>
<div <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns attributes escaped by WordPress core.
echo get_block_wrapper_attributes( [ 'class' => 'lk-countdown-block' ] );
?>
	id="<?php echo esc_attr( $uid ); ?>"
	data-target="<?php echo esc_attr( $target * 1000 ); ?>"
	data-expire="<?php echo esc_attr( $expire_msg ); ?>">
	<div class="lk-countdown-units">
		<?php
		$units = [
			'days'    => __( 'Days',  'learnkit' ),
			'hours'   => __( 'Hours', 'learnkit' ),
			'minutes' => __( 'Mins',  'learnkit' ),
			'seconds' => __( 'Secs',  'learnkit' ),
		];
		$first = true;
		foreach ( $units as $key => $label ) :
			if ( ! $first ) echo '<div class="lk-cd-sep">:</div>';
			$first = false;
		?>
		<div class="lk-cd-unit">
			<span class="lk-cd-value lk-cd-<?php echo esc_attr( $key ); ?>">00</span>
			<?php if ( $show_labels ) : ?><span class="lk-cd-label"><?php echo esc_html( $label ); ?></span><?php endif; ?>
		</div>
		<?php endforeach; ?>
	</div>
</div>
<?php
// public/js/learnkit-countdown.js starts every countdown block on the page.
wp_enqueue_script( 'learnkit-countdown' );
