<?php
/**
 * Course Listing — LearnKit Course 1 variant (modern card layout).
 * Used by the [learnkit_courses] shortcode and archive-course.php
 * when `learnkit_course_template = learnkit-course-1`.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$lk_args = isset( $lk_args ) ? $lk_args : [];

// ── Filters ───────────────────────────────────────────────────────────────
// Public query vars, see CourseManager::register_listing_query_vars(). learnkit_cat / learnkit_level may be arrays.
$learnkit_qv_s     = get_query_var( 's' );
$learnkit_qv_cat   = get_query_var( 'learnkit_cat' );
$learnkit_qv_level = get_query_var( 'learnkit_level' );
$learnkit_qv_price = get_query_var( 'learnkit_price' );
$learnkit_qv_sort  = get_query_var( 'learnkit_sort' );
$search       = is_string( $learnkit_qv_s ) ? sanitize_text_field( wp_unslash( $learnkit_qv_s ) ) : '';
$cat_slugs    = '' !== $learnkit_qv_cat ? array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) wp_unslash( $learnkit_qv_cat ), 'is_string' ) ) ) ) : [];
$level_slugs  = '' !== $learnkit_qv_level ? array_values( array_filter( array_map( 'sanitize_key', array_filter( (array) wp_unslash( $learnkit_qv_level ), 'is_string' ) ) ) ) : [];
$price_filter = is_string( $learnkit_qv_price ) ? sanitize_key( $learnkit_qv_price ) : '';
$price_max    = absint( get_query_var( 'learnkit_pmax' ) );
$learnkit_sort_set = is_string( $learnkit_qv_sort ) && '' !== $learnkit_qv_sort;
$sort_by      = $learnkit_sort_set ? sanitize_key( $learnkit_qv_sort ) : learnkit_get_option( 'learnkit_course_archive_order', 'default' );
$view_mode    = 'list' === get_query_var( 'learnkit_view' ) ? 'list' : 'grid';
// learnkit_page (pagination links) wins over core paged (pretty /page/N/ URLs).
$paged        = max( 1, absint( get_query_var( 'learnkit_page' ) ) ?: absint( get_query_var( 'paged' ) ) );

// ── Query ─────────────────────────────────────────────────────────────────
$query_args = array_merge( [
	'post_type'      => 'learnkit_course',
	'post_status'    => 'publish',
	'posts_per_page' => (int) learnkit_get_option( 'learnkit_courses_per_page', 12 ),
	'paged'          => $paged,
], $lk_args );

if ( $search ) $query_args['s'] = $search;

$tax_query = [];
if ( $cat_slugs )   $tax_query[] = [ 'taxonomy' => 'learnkit_course_cat', 'field' => 'slug', 'terms' => $cat_slugs,   'operator' => 'IN' ];
if ( $level_slugs ) $tax_query[] = [ 'taxonomy' => 'learnkit_difficulty', 'field' => 'slug', 'terms' => $level_slugs, 'operator' => 'IN' ];
if ( $tax_query )   $query_args['tax_query'] = $tax_query;

if ( 'free' === $price_filter ) {
	$query_args['meta_query'][] = [ 'key' => '_learnkit_price_type', 'value' => 'free' ];
} elseif ( 'paid' === $price_filter ) {
	$query_args['meta_query'][] = [ 'key' => '_learnkit_price_type', 'value' => 'paid' ];
}
if ( $price_max > 0 ) {
	$query_args['meta_query'][] = [
		'key'     => '_learnkit_price',
		'value'   => $price_max,
		'compare' => '<=',
		'type'    => 'NUMERIC',
	];
}

switch ( $sort_by ) {
	case 'popular':
		$query_args['meta_key'] = '_learnkit_enrollment_count';
		$query_args['orderby']  = 'meta_value_num'; $query_args['order'] = 'DESC';
		break;
	case 'rating':
		$query_args['meta_key'] = '_learnkit_avg_rating';
		$query_args['orderby']  = 'meta_value_num'; $query_args['order'] = 'DESC';
		break;
	case 'price_asc':
		$query_args['meta_key'] = '_learnkit_price';
		$query_args['orderby']  = 'meta_value_num'; $query_args['order'] = 'ASC';
		break;
	case 'oldest':
		$query_args['orderby'] = 'date'; $query_args['order'] = 'ASC';
		break;
	case 'title_asc':
		$query_args['orderby'] = 'title'; $query_args['order'] = 'ASC';
		break;
	default: // default / newest
		$query_args['orderby'] = 'date'; $query_args['order'] = 'DESC';
}

$course_query = new WP_Query( $query_args );
$total        = (int) $course_query->found_posts;
$num_pages    = (int) $course_query->max_num_pages;
$first        = $total ? ( ( $paged - 1 ) * $course_query->query_vars['posts_per_page'] + 1 ) : 0;
$last         = min( $total, $first + $course_query->query_vars['posts_per_page'] - 1 );

$categories = get_terms( [ 'taxonomy' => 'learnkit_course_cat', 'hide_empty' => false ] );
$levels     = get_terms( [ 'taxonomy' => 'learnkit_difficulty',  'hide_empty' => false ] );

$base_url = learnkit_courses_url();

// Card partial (already resolved against theme overrides).
$card_file = learnkit_locate_course_partial( 'course-card-1.php' );
if ( ! $card_file ) $card_file = learnkit_locate_course_partial( 'course-card.php' );

// Helper: build checkbox-style GET toggle URL.
// Only the sanitized filter values above are carried over, URL-encoded.
$lk_filter_qs = array_filter( [
	's'              => $search,
	'learnkit_cat'   => array_values( $cat_slugs ),
	'learnkit_level' => array_values( $level_slugs ),
	'learnkit_price' => $price_filter,
	'learnkit_pmax'  => $price_max ?: '',
	'learnkit_sort'  => $learnkit_sort_set ? $sort_by : '',
	'learnkit_view'  => 'list' === $view_mode ? 'list' : '',
] );
$toggle_url = function( $key, $val ) use ( $base_url, $lk_filter_qs ) {
	$qs      = $lk_filter_qs;
	$current = isset( $qs[ $key ] ) ? (array) $qs[ $key ] : [];
	if ( in_array( $val, $current, true ) ) {
		$qs[ $key ] = array_values( array_diff( $current, [ $val ] ) );
	} else {
		$qs[ $key ] = array_merge( $current, [ $val ] );
	}
	if ( empty( $qs[ $key ] ) ) unset( $qs[ $key ] );
	unset( $qs['learnkit_page'] );
	return add_query_arg( urlencode_deep( $qs ), $base_url );
};
?>
<?php
$lk_sb = learnkit_get_option( 'learnkit_course_archive_sidebar', 'left' );
if ( ! in_array( $lk_sb, [ 'none', 'left', 'right' ], true ) ) {
	$lk_sb = 'left';
}
// Sidebar position and courses-per-row rules: public/css/learnkit-course-listing-1.css
// (+ inline columns), enqueued in <head> on detected archive views; enqueued here
// when the listing renders elsewhere.
wp_enqueue_style( 'learnkit-course-listing-1' );
?>
<div class="lkc1-wrap lkc1-wrap--sidebar-<?php echo esc_attr( $lk_sb ); ?>">

	<?php if ( 'none' !== $lk_sb ) : ?>
	<aside class="lkc1-sidebar">

		<form method="get" action="<?php echo esc_url( $base_url ); ?>" class="lkc1-block">
			<h4><?php esc_html_e( 'Search', 'learnkit' ); ?></h4>
			<div class="lkc1-search">
				<span class="dashicons dashicons-search"></span>
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
				       placeholder="<?php esc_attr_e( 'Search courses…', 'learnkit' ); ?>">
			</div>
		</form>

		<?php if ( $categories && ! is_wp_error( $categories ) ) : ?>
		<div class="lkc1-block">
			<h4><?php esc_html_e( 'Categories', 'learnkit' ); ?></h4>
			<ul class="lkc1-check-list">
				<?php foreach ( $categories as $cat ) :
					$checked = in_array( $cat->slug, $cat_slugs, true );
				?>
				<li>
					<a href="<?php echo esc_url( $toggle_url( 'learnkit_cat', $cat->slug ) ); ?>" class="lkc1-check <?php echo $checked ? 'is-checked' : ''; ?>">
						<span class="lkc1-check-box"></span>
						<span class="lkc1-check-label"><?php echo esc_html( $cat->name ); ?></span>
						<span class="lkc1-check-count"><?php echo esc_html( sprintf( '(%02d)', (int) $cat->count ) ); ?></span>
					</a>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php endif; ?>

		<div class="lkc1-block">
			<h4><?php esc_html_e( 'Price', 'learnkit' ); ?></h4>
			<ul class="lkc1-check-list">
				<?php foreach ( [ '' => __( 'All', 'learnkit' ), 'free' => __( 'Free', 'learnkit' ), 'paid' => __( 'Paid', 'learnkit' ) ] as $val => $label ) :
					$url = $val
						? add_query_arg( 'learnkit_price', $val, remove_query_arg( 'learnkit_page', $base_url ) )
						: remove_query_arg( [ 'learnkit_price', 'learnkit_page' ], $base_url );
					$checked = ( $price_filter === $val );
				?>
				<li>
					<a href="<?php echo esc_url( $url ); ?>" class="lkc1-check <?php echo $checked ? 'is-checked' : ''; ?>">
						<span class="lkc1-check-box"></span>
						<span class="lkc1-check-label"><?php echo esc_html( $label ); ?></span>
					</a>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<?php if ( $levels && ! is_wp_error( $levels ) ) : ?>
		<div class="lkc1-block">
			<h4><?php esc_html_e( 'Levels', 'learnkit' ); ?></h4>
			<ul class="lkc1-check-list">
				<?php foreach ( $levels as $lvl ) :
					$checked = in_array( $lvl->slug, $level_slugs, true );
				?>
				<li>
					<a href="<?php echo esc_url( $toggle_url( 'learnkit_level', $lvl->slug ) ); ?>" class="lkc1-check <?php echo $checked ? 'is-checked' : ''; ?>">
						<span class="lkc1-check-box"></span>
						<span class="lkc1-check-label"><?php echo esc_html( $lvl->name ); ?></span>
						<span class="lkc1-check-count"><?php echo esc_html( sprintf( '(%02d)', (int) $lvl->count ) ); ?></span>
					</a>
				</li>
				<?php endforeach; ?>
			</ul>
		</div>
		<?php endif; ?>

	</aside>
	<?php endif; // sidebar !== none ?>

	<div class="lkc1-main">

		<div class="lkc1-toolbar">
			<div class="lkc1-results">
				<?php
				/* translators: 1: first item, 2: last item, 3: total */
				printf( esc_html__( 'Showing %1$d–%2$d of %3$d results', 'learnkit' ),
					(int) $first, (int) $last, (int) $total
				);
				?>
			</div>

			<div class="lkc1-toolbar__right">
				<div class="lkc1-sort">
					<select onchange="location.href=this.value">
						<?php
						$sort_options = [
							'newest'    => __( 'Default Sorting', 'learnkit' ),
							'popular'   => __( 'Most Popular', 'learnkit' ),
							'rating'    => __( 'Highest Rated', 'learnkit' ),
							'price_asc' => __( 'Price: Low to High', 'learnkit' ),
						];
						foreach ( $sort_options as $val => $label ) :
							$url = add_query_arg( 'learnkit_sort', $val, remove_query_arg( 'learnkit_page', $base_url ) );
						?>
						<option value="<?php echo esc_url( $url ); ?>" <?php selected( $sort_by, $val ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="lkc1-view" role="tablist" aria-label="<?php esc_attr_e( 'View', 'learnkit' ); ?>">
					<a href="<?php echo esc_url( add_query_arg( 'learnkit_view', 'list', $base_url ) ); ?>"
					   class="lkc1-view__btn <?php echo 'list' === $view_mode ? 'is-active' : ''; ?>"
					   aria-label="<?php esc_attr_e( 'List view', 'learnkit' ); ?>">
						<span class="dashicons dashicons-list-view"></span>
					</a>
					<a href="<?php echo esc_url( remove_query_arg( 'learnkit_view', $base_url ) ); ?>"
					   class="lkc1-view__btn <?php echo 'grid' === $view_mode ? 'is-active' : ''; ?>"
					   aria-label="<?php esc_attr_e( 'Grid view', 'learnkit' ); ?>">
						<span class="dashicons dashicons-grid-view"></span>
					</a>
				</div>
			</div>
		</div>

		<?php if ( $course_query->have_posts() ) : ?>
			<div class="lkc1-grid lkc1-grid--<?php echo esc_attr( $view_mode ); ?>">
				<?php while ( $course_query->have_posts() ) : $course_query->the_post();
					if ( $card_file ) include $card_file;
				endwhile;
				wp_reset_postdata();
				?>
			</div>

			<?php if ( $num_pages > 1 ) : ?>
			<div class="lkc1-pagination">
				<?php echo wp_kses_post( paginate_links( [
					'base'      => add_query_arg( 'learnkit_page', '%#%', remove_query_arg( 'pg' ) ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $num_pages,
					'prev_text' => esc_html__( 'Previous', 'learnkit' ),
					'next_text' => esc_html__( 'Next', 'learnkit' ),
				] ) ); ?>
			</div>
			<?php endif; ?>

		<?php else : ?>
			<div class="lkc1-empty">
				<span class="dashicons dashicons-welcome-learn-more"></span>
				<h3><?php esc_html_e( 'No courses found', 'learnkit' ); ?></h3>
				<p><?php esc_html_e( 'Try adjusting your filters.', 'learnkit' ); ?></p>
				<a class="lk-btn lk-btn-primary" href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'View All Courses', 'learnkit' ); ?></a>
			</div>
		<?php endif; ?>

	</div>
</div>
