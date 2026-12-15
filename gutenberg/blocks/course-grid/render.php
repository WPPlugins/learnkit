<?php
/**
 * Render: learnkit/course-grid
 * Variables: $attributes (array)
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$posts_per    = absint( $attributes['postsPerPage'] ?? 6 );
$columns      = absint( $attributes['columns'] ?? 3 );
$card_style   = sanitize_key( $attributes['cardStyle'] ?? 'grid' );
$category     = sanitize_text_field( $attributes['category'] ?? '' );
$orderby      = sanitize_key( $attributes['orderby'] ?? 'date' );
$show_paging  = (bool) ( $attributes['showPagination'] ?? true );
$visibility   = sanitize_key( $attributes['visibility'] ?? 'all' );

// Conditional display
if ( 'logged_in' === $visibility && ! is_user_logged_in() ) return '';

$args = [
	'post_type'      => 'learnkit_course',
	'posts_per_page' => $posts_per,
	'orderby'        => $orderby,
	'order'          => 'title' === $orderby ? 'ASC' : 'DESC',
	'post_status'    => 'publish',
	'paged'          => max( 1, get_query_var( 'paged' ) ),
];

if ( $category ) {
	$args['tax_query'] = [ [ 'taxonomy' => 'learnkit_course_cat', 'field' => 'slug', 'terms' => $category ] ];
}

$query = new WP_Query( $args );
?>
<div <?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() returns attributes escaped by WordPress core.
echo get_block_wrapper_attributes( [ 'class' => 'lk-course-grid lk-block-course-grid', 'style' => '--lk-cards-per-row:' . $columns, 'data-lk-card-style' => $card_style ] );
?>>
	<?php if ( $query->have_posts() ) : ?>
		<?php while ( $query->have_posts() ) : $query->the_post(); ?>
			<?php LearnKit_Template_Loader::render( 'courses/course-card', [ 'course_id' => get_the_ID() ] ); ?>
		<?php endwhile; wp_reset_postdata(); ?>

		<?php if ( $show_paging && $query->max_num_pages > 1 ) : ?>
		<div class="lk-pagination">
			<?php echo paginate_links( [ 'total' => $query->max_num_pages, 'current' => max( 1, get_query_var( 'paged' ) ) ] ); // phpcs:ignore ?>
		</div>
		<?php endif; ?>
	<?php else : ?>
		<p><?php esc_html_e( 'No courses found.', 'learnkit' ); ?></p>
	<?php endif; ?>
</div>
