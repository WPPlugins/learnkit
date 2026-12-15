<?php
/**
 * Public — Course Listing / Archive page.
 * Used by [learnkit_courses] shortcode and course archive template.
 *
 * Available variables (passed by shortcode or template):
 *   $lk_args  array  WP_Query args override
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$lk_args = isset( $lk_args ) ? $lk_args : [];

// ── Filters from URL (public query vars, see CourseManager::register_listing_query_vars()) ──
$learnkit_qv_s     = get_query_var( 's' );
$learnkit_qv_cat   = get_query_var( 'learnkit_cat' );
$learnkit_qv_level = get_query_var( 'learnkit_level' );
$learnkit_qv_price = get_query_var( 'learnkit_price' );
$learnkit_qv_sort  = get_query_var( 'learnkit_sort' );
$search      = is_string( $learnkit_qv_s ) ? sanitize_text_field( wp_unslash( $learnkit_qv_s ) ) : '';
$cat_slug    = is_string( $learnkit_qv_cat ) ? sanitize_key( $learnkit_qv_cat ) : '';
$level_slug  = is_string( $learnkit_qv_level ) ? sanitize_key( $learnkit_qv_level ) : '';
$price_filter= is_string( $learnkit_qv_price ) ? sanitize_key( $learnkit_qv_price ) : '';
$sort_by     = is_string( $learnkit_qv_sort ) && '' !== $learnkit_qv_sort ? sanitize_key( $learnkit_qv_sort ) : learnkit_get_option( 'learnkit_course_archive_order', 'default' );
// learnkit_page (pagination links) wins over core paged (pretty /page/N/ URLs).
$paged       = max( 1, absint( get_query_var( 'learnkit_page' ) ) ?: absint( get_query_var( 'paged' ) ) );

// ── Build query ───────────────────────────────────────────────────────────
$query_args = array_merge( [
	'post_type'      => 'learnkit_course',
	'post_status'    => 'publish',
	'posts_per_page' => (int) learnkit_get_option( 'learnkit_courses_per_page', 12 ),
	'paged'          => $paged,
], $lk_args );

if ( $search ) {
	$query_args['s'] = $search;
}

$tax_query = [];
if ( $cat_slug ) {
	$tax_query[] = [ 'taxonomy' => 'learnkit_course_cat', 'field' => 'slug', 'terms' => $cat_slug ];
}
if ( $level_slug ) {
	$tax_query[] = [ 'taxonomy' => 'learnkit_difficulty', 'field' => 'slug', 'terms' => $level_slug ];
}
if ( $tax_query ) {
	$query_args['tax_query'] = $tax_query;
}

// Price meta filter
if ( 'free' === $price_filter ) {
	$query_args['meta_query'][] = [ 'key' => '_learnkit_price_type', 'value' => 'free' ];
} elseif ( 'paid' === $price_filter ) {
	$query_args['meta_query'][] = [ 'key' => '_learnkit_price_type', 'value' => 'paid' ];
}

// Sort
switch ( $sort_by ) {
	case 'popular':
		$query_args['meta_key'] = '_learnkit_enrollment_count';
		$query_args['orderby']  = 'meta_value_num';
		$query_args['order']    = 'DESC';
		break;
	case 'rating':
		$query_args['meta_key'] = '_learnkit_avg_rating';
		$query_args['orderby']  = 'meta_value_num';
		$query_args['order']    = 'DESC';
		break;
	case 'price_asc':
		$query_args['meta_key'] = '_learnkit_price';
		$query_args['orderby']  = 'meta_value_num';
		$query_args['order']    = 'ASC';
		break;
	case 'oldest':
		$query_args['orderby'] = 'date';
		$query_args['order']   = 'ASC';
		break;
	case 'title_asc':
		$query_args['orderby'] = 'title';
		$query_args['order']   = 'ASC';
		break;
	default: // default / newest
		$query_args['orderby'] = 'date';
		$query_args['order']   = 'DESC';
}

$course_query = new WP_Query( $query_args );
$total        = $course_query->found_posts;
$num_pages    = $course_query->max_num_pages;

// ── Taxonomy terms for filter UI ──────────────────────────────────────────
$categories = get_terms( [ 'taxonomy' => 'learnkit_course_cat', 'hide_empty' => true ] );
$levels     = get_terms( [ 'taxonomy' => 'learnkit_difficulty',  'hide_empty' => true ] );

// ── Current page URL (for filter links) ──────────────────────────────────
$base_url = learnkit_courses_url();
?>
<div class="lk-course-archive">

	<!-- Header -->
	<div class="lk-archive-header">
		<h1 class="lk-archive-title"><?php esc_html_e( 'All Courses', 'learnkit' ); ?></h1>
		<?php if ( $search ) : ?>
		<p class="lk-archive-subtitle">
			<?php
			/* translators: 1: search query, 2: number of courses found */
			printf( esc_html__( 'Search results for "%1$s" · %2$d courses found', 'learnkit' ),
				esc_html( $search ),
				(int) $total
			); ?>
		</p>
		<?php else : ?>
		<p class="lk-archive-subtitle">
			<?php
			/* translators: %d: number of courses */
			echo esc_html( sprintf( __( '%d courses available', 'learnkit' ), (int) $total ) );
			?>
		</p>
		<?php endif; ?>
	</div>

	<?php
	$lk_sb = learnkit_get_option( 'learnkit_course_archive_sidebar', 'left' );
	if ( ! in_array( $lk_sb, [ 'none', 'left', 'right' ], true ) ) {
		$lk_sb = 'left';
	}
	// Sidebar position and courses-per-row rules: public/css/learnkit-course-listing.css
	// (+ inline columns), enqueued in <head> on detected archive views; enqueued here
	// when the listing renders elsewhere.
	wp_enqueue_style( 'learnkit-course-listing' );
	?>
	<div class="lk-archive-layout lk-archive-layout--sidebar-<?php echo esc_attr( $lk_sb ); ?>">

		<?php if ( 'none' !== $lk_sb ) : ?>
		<!-- Sidebar filters -->
		<aside class="lk-filter-sidebar">

			<!-- Search -->
			<form method="get" action="<?php echo esc_url( $base_url ); ?>" class="lk-filter-block">
				<h4><?php esc_html_e( 'Search', 'learnkit' ); ?></h4>
				<div class="lk-search-field">
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
					       placeholder="<?php esc_attr_e( 'Search courses…', 'learnkit' ); ?>">
					<button type="submit"><span class="dashicons dashicons-search"></span></button>
				</div>
			</form>

			<!-- Categories -->
			<?php if ( $categories && ! is_wp_error( $categories ) ) : ?>
			<div class="lk-filter-block">
				<h4><?php esc_html_e( 'Category', 'learnkit' ); ?></h4>
				<ul class="lk-filter-list">
					<li>
						<a href="<?php echo esc_url( remove_query_arg( 'learnkit_cat', $base_url ) ); ?>"
						   class="<?php echo ! $cat_slug ? 'lk-filter-active' : ''; ?>">
							<?php esc_html_e( 'All Categories', 'learnkit' ); ?>
						</a>
					</li>
					<?php foreach ( $categories as $cat ) : ?>
					<li>
						<a href="<?php echo esc_url( add_query_arg( 'learnkit_cat', $cat->slug, $base_url ) ); ?>"
						   class="<?php echo ( $cat_slug === $cat->slug ) ? 'lk-filter-active' : ''; ?>">
							<?php echo esc_html( $cat->name ); ?>
							<span class="lk-filter-count"><?php echo (int) $cat->count; ?></span>
						</a>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php endif; ?>

			<!-- Level -->
			<?php if ( $levels && ! is_wp_error( $levels ) ) : ?>
			<div class="lk-filter-block">
				<h4><?php esc_html_e( 'Level', 'learnkit' ); ?></h4>
				<ul class="lk-filter-list">
					<li>
						<a href="<?php echo esc_url( remove_query_arg( 'learnkit_level', $base_url ) ); ?>"
						   class="<?php echo ! $level_slug ? 'lk-filter-active' : ''; ?>">
							<?php esc_html_e( 'All Levels', 'learnkit' ); ?>
						</a>
					</li>
					<?php foreach ( $levels as $lvl ) : ?>
					<li>
						<a href="<?php echo esc_url( add_query_arg( 'learnkit_level', $lvl->slug, $base_url ) ); ?>"
						   class="<?php echo ( $level_slug === $lvl->slug ) ? 'lk-filter-active' : ''; ?>">
							<?php echo esc_html( $lvl->name ); ?>
						</a>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>
			<?php endif; ?>

			<!-- Price -->
			<div class="lk-filter-block">
				<h4><?php esc_html_e( 'Price', 'learnkit' ); ?></h4>
				<ul class="lk-filter-list">
					<?php foreach ( [ '' => __( 'All', 'learnkit' ), 'free' => __( 'Free', 'learnkit' ), 'paid' => __( 'Paid', 'learnkit' ) ] as $val => $label ) : ?>
					<li>
						<a href="<?php echo esc_url( $val ? add_query_arg( 'learnkit_price', $val, $base_url ) : remove_query_arg( 'learnkit_price', $base_url ) ); ?>"
						   class="<?php echo ( $price_filter === $val ) ? 'lk-filter-active' : ''; ?>">
							<?php echo esc_html( $label ); ?>
						</a>
					</li>
					<?php endforeach; ?>
				</ul>
			</div>

		</aside>
		<?php endif; // sidebar !== none ?>

		<!-- Course grid -->
		<div class="lk-archive-content">

			<!-- Sort bar -->
			<div class="lk-sort-bar">
				<span><?php
					/* translators: %d: number of courses */
					echo esc_html( sprintf( __( '%d courses', 'learnkit' ), (int) $total ) );
					?></span>
				<div class="lk-sort-select-wrap">
					<label for="lk-sort-select"><?php esc_html_e( 'Sort by:', 'learnkit' ); ?></label>
					<select id="lk-sort-select" class="lk-select" onchange="location.href=this.value">
						<?php
						$sort_options = [
							'newest'    => __( 'Newest', 'learnkit' ),
							'popular'   => __( 'Most Popular', 'learnkit' ),
							'rating'    => __( 'Highest Rated', 'learnkit' ),
							'price_asc' => __( 'Price: Low to High', 'learnkit' ),
						];
						foreach ( $sort_options as $val => $label ) :
							$url = add_query_arg( 'learnkit_sort', $val, $base_url );
						?>
						<option value="<?php echo esc_url( $url ); ?>" <?php selected( $sort_by, $val ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<!-- Grid -->
			<?php if ( $course_query->have_posts() ) : ?>
			<div class="lk-course-grid">
				<?php
				$lk_card_file = learnkit_locate_course_partial( 'course-card.php' );
				while ( $course_query->have_posts() ) : $course_query->the_post();
					if ( $lk_card_file ) include $lk_card_file;
				endwhile;
				wp_reset_postdata();
				?>
			</div>

			<!-- Pagination -->
			<?php if ( $num_pages > 1 ) : ?>
			<div class="lk-pagination lk-pagination--center">
				<?php echo wp_kses_post( paginate_links( [
					'base'      => add_query_arg( 'learnkit_page', '%#%', remove_query_arg( 'pg' ) ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $num_pages,
					'prev_text' => '&laquo; ' . __( 'Prev', 'learnkit' ),
					'next_text' => __( 'Next', 'learnkit' ) . ' &raquo;',
				] ) ); ?>
			</div>
			<?php endif; ?>

			<?php else : ?>
			<div class="lk-empty-state lk-empty-state--courses">
				<span class="dashicons dashicons-welcome-learn-more"></span>
				<h3><?php esc_html_e( 'No courses found', 'learnkit' ); ?></h3>
				<p><?php esc_html_e( 'Try adjusting your search or filter to find what you\'re looking for.', 'learnkit' ); ?></p>
				<a href="<?php echo esc_url( $base_url ); ?>" class="lk-btn lk-btn--primary">
					<?php esc_html_e( 'View All Courses', 'learnkit' ); ?>
				</a>
			</div>
			<?php endif; ?>

		</div><!-- .lk-archive-content -->
	</div><!-- .lk-archive-layout -->
</div><!-- .lk-course-archive -->
