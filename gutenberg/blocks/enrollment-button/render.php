<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$course_id  = absint( $attributes['courseId'] ?? 0 ) ?: get_the_ID();
$visibility = sanitize_key( $attributes['visibility'] ?? 'all' );
if ( 'enrolled' === $visibility && ! is_user_logged_in() ) return '';
?>
<div <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns attributes escaped by WordPress core.
echo get_block_wrapper_attributes();
?>>
	<?php LearnKit_Template_Loader::enrollment_button( $course_id ); ?>
</div>
