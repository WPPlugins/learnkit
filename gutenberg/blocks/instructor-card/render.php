<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$course_id = absint( $attributes['courseId'] ?? 0 ) ?: get_the_ID();
?>
<div <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns attributes escaped by WordPress core.
echo get_block_wrapper_attributes();
?>>
	<?php LearnKit_Template_Loader::instructor_card( $course_id ); ?>
</div>
