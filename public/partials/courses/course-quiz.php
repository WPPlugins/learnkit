<?php
/**
 * Public — Quiz Player page (accessed via /quiz/{id}/ rewrite rule).
 *
 * Renders the quiz inside the full course-player layout with the sidebar.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) exit;

$quiz_id = absint( get_query_var( 'learnkit_quiz_id' ) );
$quiz    = $quiz_id ? \LearnKit\Modules\QuizManager::get( $quiz_id ) : null;

if ( ! $quiz ) {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	include get_404_template();
	exit;
}

$user_id = get_current_user_id();

// Resolve $course_id with this precedence:
//   1. URL query var (set by /quiz/{id}/course/{cid}/ rewrite) — always wins
//      because the URL reflects which course context the student is in.
//   2. The quiz's own stored course_id — fallback for the legacy /quiz/{id}/
//      URL shape and for direct quiz-id loads.
//   3. The FIRST curriculum row that references this quiz — last-ditch
//      fallback for orphaned data.
//
// NOTE: the previous "persist back to learnkit_quizzes" fallback was REMOVED.
// It silently corrupted the quiz row's stored course_id every time a user
// from a non-primary course opened a shared quiz — flipping the row to the
// wrong course for everyone else next time. With the URL-carries-course-id
// scheme, the per-request resolution is correct and persistent storage is
// no longer needed.
$course_id = absint( get_query_var( 'learnkit_course_id' ) );
if ( ! $course_id ) {
	$course_id = (int) $quiz->course_id;
}
if ( ! $course_id ) {
	global $wpdb;
	$course_id = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT course_id FROM {$wpdb->prefix}learnkit_curriculum WHERE lesson_id = %d AND lesson_type = 'quiz' LIMIT 1",
		$quiz_id
	) );
}

// The quiz must belong to the course in the URL, the viewer must be able to see that course's
// content, and must be enrolled, a course manager, or on a free-preview item.
$learnkit_item_access = \LearnKit\Core\Access::course_item_access( 'quiz', $quiz, (int) $course_id );
if ( 'not_found' === $learnkit_item_access ) {
	global $wp_query;
	$wp_query->set_404();
	status_header( 404 );
	nocache_headers();
	include get_404_template();
	exit;
}
if ( 'redirect' === $learnkit_item_access ) {
	wp_safe_redirect( get_permalink( $course_id ) );
	exit;
}

$is_enrolled = $user_id ? learnkit_is_enrolled( $user_id, $course_id ) : false;
$can_manage  = \LearnKit\Core\Access::can_manage_course( (int) $course_id );

// Curriculum for sidebar
$curriculum = $course_id ? \LearnKit\Modules\CurriculumBuilder::get_visible_curriculum( $course_id ) : [];

// Flat item list for prev/next
$flat_items = [];
foreach ( $curriculum as $section ) {
	foreach ( $section['items'] as $item ) {
		$flat_items[] = [
			'lesson_id'   => $item['lesson_id'],
			'lesson_type' => $item['lesson_type'],
			'url'         => learnkit_item_url( $item, $course_id ),
		];
	}
}
$current_pos = false;
foreach ( $flat_items as $idx => $fi ) {
	if ( $fi['lesson_id'] === $quiz_id && 'quiz' === $fi['lesson_type'] ) {
		$current_pos = $idx;
		break;
	}
}
$prev_url = ( false !== $current_pos && $current_pos > 0 )
	? $flat_items[ $current_pos - 1 ]['url'] : '';
$next_url = ( false !== $current_pos && $current_pos < count( $flat_items ) - 1 )
	? $flat_items[ $current_pos + 1 ]['url'] : '';

// Course progress — completed items are "{kind}:{id}" keys: lesson post N, quiz N and
// assignment N are different items.
$progress_pct   = 0;
$learnkit_completed_keys = ( $user_id && $course_id ) ? \LearnKit\Modules\ProgressTracker::get_completed_items( $user_id, $course_id ) : [];
if ( $user_id && $course_id && count( $flat_items ) ) {
	$done = \LearnKit\Data\Databases\ProgressDB::instance()->count_completed( $user_id, $course_id );
	$progress_pct = (int) round( min( $done, count( $flat_items ) ) / count( $flat_items ) * 100 );
}

$course = $course_id ? get_post( $course_id ) : null;

learnkit_get_header();
?>
<div class="lk-player" id="lk-player"
     data-course-id="<?php echo (int) $course_id; ?>"
     data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
     data-api="<?php echo esc_url( rest_url( 'learnkit/v1' ) ); ?>">

	<!-- ── Top bar ────────────────────────────────────────────────────────── -->
	<div class="lk-player__topbar">
		<a href="<?php echo $course ? esc_url( get_permalink( $course_id ) ) : esc_url( learnkit_courses_url() ); ?>"
		   class="lk-player__back">
			<span class="dashicons dashicons-arrow-left-alt"></span>
			<?php echo $course ? esc_html( $course->post_title ) : esc_html__( 'Back to Courses', 'learnkit' ); ?>
		</a>

		<div class="lk-player__progress-bar-wrap" title="<?php
			/* translators: %d: percentage */
			echo esc_attr( sprintf( __( '%d%% complete', 'learnkit' ), $progress_pct ) );
			?>">
			<div class="lk-player__progress-bar">
				<div class="lk-player__progress-fill" style="width:<?php echo (int) $progress_pct; ?>%"></div>
			</div>
			<span class="lk-player__progress-label"><?php echo (int) $progress_pct; ?>%</span>
		</div>

		<div class="lk-player__topbar-actions"></div>
	</div>

	<!-- ── Main layout ────────────────────────────────────────────────────── -->
	<div class="lk-player__layout">

		<!-- Content area -->
		<main class="lk-player__main">

			<?php
			// Render the quiz player partial — sets up $quiz in scope
			include LEARNKIT_PLUGIN_DIR . 'public/partials/quiz/quiz-player.php';
			?>

			<!-- Prev / Next nav -->
			<div class="lk-player__lesson-nav">
				<?php if ( $prev_url ) : ?>
				<a href="<?php echo esc_url( $prev_url ); ?>" class="lk-btn lk-btn--secondary">
					<span class="dashicons dashicons-arrow-left-alt2"></span>
					<?php esc_html_e( 'Previous', 'learnkit' ); ?>
				</a>
				<?php else : ?>
				<span></span>
				<?php endif; ?>

				<?php if ( $next_url ) : ?>
				<a href="<?php echo esc_url( $next_url ); ?>" class="lk-btn lk-btn--primary">
					<?php esc_html_e( 'Next', 'learnkit' ); ?>
					<span class="dashicons dashicons-arrow-right-alt2"></span>
				</a>
				<?php else : ?>
				<a href="<?php echo $course_id ? esc_url( get_permalink( $course_id ) ) : '#'; ?>"
				   class="lk-btn lk-btn--success">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php esc_html_e( 'Finish Course', 'learnkit' ); ?>
				</a>
				<?php endif; ?>
			</div>

		</main><!-- .lk-player__main -->

		<!-- Curriculum sidebar -->
		<aside class="lk-player__sidebar" id="lk-player-sidebar">
			<div class="lk-player__sidebar-header">
				<h3><?php esc_html_e( 'Course Content', 'learnkit' ); ?></h3>
				<span class="lk-player__sidebar-progress">
					<?php
					/* translators: %d: percentage */
					echo esc_html( sprintf( __( '%d%% complete', 'learnkit' ), $progress_pct ) );
					?>
				</span>
				<button type="button" id="lk-sidebar-toggle" class="lk-player__sidebar-close" aria-label="<?php esc_attr_e( 'Close sidebar', 'learnkit' ); ?>">
					<span class="dashicons dashicons-no-alt"></span>
				</button>
			</div>

			<div class="lk-player__sidebar-body">
				<?php foreach ( $curriculum as $section ) :
					$has_active = false;
					foreach ( $section['items'] as $item ) {
						if ( $item['lesson_id'] === $quiz_id && 'quiz' === $item['lesson_type'] ) {
							$has_active = true; break;
						}
					}
				?>
				<div class="lk-ps-section<?php echo $has_active ? ' lk-ps-section--open' : ''; ?>">
					<button type="button" class="lk-ps-section-header">
						<span class="lk-ps-section-title"><?php echo esc_html( $section['title'] ); ?></span>
						<span class="dashicons dashicons-arrow-down-alt2 lk-ps-chevron"></span>
					</button>
					<div class="lk-ps-items">
						<?php foreach ( $section['items'] as $item ) :
							$lid        = $item['lesson_id'];
							$itype      = $item['lesson_type'];
							$active_cls = ( $lid === $quiz_id && 'quiz' === $itype ) ? ' lk-ps-item--active' : '';
							$learnkit_ikey       = learnkit_item_key( $itype, $lid );
							$prog       = isset( $learnkit_completed_keys[ $learnkit_ikey ] ) ? 'completed' : '';
							$done_cls   = 'completed' === $prog ? ' lk-ps-item--done' : '';
							$type_icons = [
								'video'     => 'dashicons-video-alt3',
								'text'      => 'dashicons-text-page',
								'audio'     => 'dashicons-format-audio',
								'pdf'       => 'dashicons-media-document',
								'iframe'    => 'dashicons-embed-generic',
								'quiz'      => 'dashicons-feedback',
								'assignment'=> 'dashicons-portfolio',
							];
							$icon = $type_icons[ $itype ] ?? 'dashicons-text-page';
							$item_url = learnkit_item_url( $item, $course_id );
						?>
						<div class="lk-ps-item<?php echo esc_attr( $active_cls . $done_cls ); ?>" data-lesson-id="<?php echo (int) $lid; ?>" data-item-key="<?php echo esc_attr( $learnkit_ikey ); ?>">
							<?php if ( 'completed' === ( $prog ?? '' ) ) : ?>
							<span class="dashicons dashicons-yes-alt lk-ps-check lk-ps-check--done"></span>
							<?php else : ?>
							<span class="dashicons dashicons-marker lk-ps-check"></span>
							<?php endif; ?>
							<?php if ( $is_enrolled || $item['is_free_preview'] || $can_manage ) : ?>
							<a href="<?php echo esc_url( $item_url ); ?>" class="lk-ps-item-title">
								<span class="dashicons <?php echo esc_attr( $icon ); ?> lk-ps-type-icon"></span>
								<?php echo esc_html( $item['lesson_title'] ); ?>
							</a>
							<?php else : ?>
							<span class="lk-ps-item-title lk-ps-item-title--locked">
								<span class="dashicons <?php echo esc_attr( $icon ); ?> lk-ps-type-icon"></span>
								<?php echo esc_html( $item['lesson_title'] ); ?>
								<span class="dashicons dashicons-lock"></span>
							</span>
							<?php endif; ?>
							<?php if ( $item['duration'] ) : ?>
							<span class="lk-ps-duration"><?php echo esc_html( $item['duration'] ); ?></span>
							<?php endif; ?>
						</div>
						<?php endforeach; ?>
					</div>
				</div>
				<?php endforeach; ?>
			</div>
		</aside>

	</div><!-- .lk-player__layout -->
</div><!-- .lk-player -->

<?php wp_enqueue_script( 'learnkit-learn-sidebar' ); ?>

<?php learnkit_get_footer();
