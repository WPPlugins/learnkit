<?php
/**
 * Admin partial: Course Tags
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;
?>
<div class="wrap learnkit-wrap">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Course Tags', 'learnkit' ); ?></h1>
	<hr class="wp-header-end">

	<?php
	// Re-use WordPress's built-in taxonomy UI for learnkit_course_tag.
	if ( taxonomy_exists( 'learnkit_course_tag' ) ) {
		$taxonomy = get_taxonomy( 'learnkit_course_tag' );
		$tag_list_table = _get_list_table( 'WP_Terms_List_Table', [ 'screen' => 'edit-learnkit_course_tag' ] );
		$tag_list_table->prepare_items();

		echo '<form method="get">';
		printf( '<input type="hidden" name="page" value="%s">', esc_attr( \LearnKit\Admin\Screens::current() ) );
		$tag_list_table->search_box( __( 'Search Tags', 'learnkit' ), 'learnkit-tag' );
		$tag_list_table->display();
		echo '</form>';
	} else {
		echo '<p>' . esc_html__( 'Course Tags taxonomy not registered. Ensure the Courses module is active.', 'learnkit' ) . '</p>';
	}
	?>
</div>
