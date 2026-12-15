<?php

/**
 * Public — Course Player (lesson viewer).
 *
 * Loaded by class-lesson-manager.php template_include hook
 * when viewing a learnkit_lesson that the user can access.
 *
 * Available: $post (learnkit_lesson), $course_id, $user_id
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$lesson_id = get_the_ID();
$course_id = (int) get_post_meta( $lesson_id, '_learnkit_course_id', true );
$user_id = get_current_user_id();
$is_enrolled = ( $user_id ? learnkit_is_enrolled( $user_id, $course_id ) : false );
$can_manage = \LearnKit\Core\Access::can_manage_course( $course_id );
// Feature toggles (admin-wide)
$notes_enabled = (bool) get_option( 'learnkit_lesson_notes_enabled' );
$qa_enabled = (bool) get_option( 'learnkit_lesson_qa_enabled' );
// Meta
$lesson_type = ( get_post_meta( $lesson_id, '_learnkit_type', true ) ?: 'text' );
$video_url = get_post_meta( $lesson_id, '_learnkit_video_url', true );
$lk_type_url_keys = [
    'audio'  => '_learnkit_audio_url',
    'pdf'    => '_learnkit_pdf_url',
    'iframe' => '_learnkit_iframe_url',
    'embed'  => '_learnkit_iframe_url',
];
if ( !$video_url && isset( $lk_type_url_keys[$lesson_type] ) ) {
    $video_url = get_post_meta( $lesson_id, $lk_type_url_keys[$lesson_type], true );
}
$duration = get_post_meta( $lesson_id, '_learnkit_duration', true );
$is_free = get_post_meta( $lesson_id, '_learnkit_is_free_preview', true );
$saved_pos = 0;
if ( $user_id ) {
    global $wpdb;
    $saved_pos = (int) $wpdb->get_var( $wpdb->prepare(
        "SELECT video_position FROM {$wpdb->prefix}learnkit_progress WHERE user_id = %d AND lesson_id = %d AND course_id = %d AND item_type = 'lesson' LIMIT 1",
        $user_id,
        $lesson_id,
        $course_id
    ) );
}
// Completed items of this course as "{kind}:{id}" keys: lesson post N, quiz N and assignment N
// are different items, so the lesson is complete only by its own (lesson) progress row.
$learnkit_completed_keys = ( $user_id && $course_id ? \LearnKit\Modules\ProgressTracker::get_completed_items( $user_id, $course_id ) : [] );
$is_completed = isset( $learnkit_completed_keys[learnkit_item_key( 'lesson', $lesson_id )] );
// Curriculum for sidebar
$curriculum = ( $course_id ? \LearnKit\Modules\CurriculumBuilder::get_visible_curriculum( $course_id ) : [] );
$drip_map = [];
// Prev / next navigation — flatten all curriculum items into an ordered list
// Quizzes/assignments use learnkit_item_url() since they have no WP permalink.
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
    if ( $fi['lesson_id'] === $lesson_id && !in_array( $fi['lesson_type'], ['quiz', 'assignment'], true ) ) {
        $current_pos = $idx;
        break;
    }
}
$prev_url = ( false !== $current_pos && $current_pos > 0 ? $flat_items[$current_pos - 1]['url'] : '' );
$next_url = ( false !== $current_pos && $current_pos < count( $flat_items ) - 1 ? $flat_items[$current_pos + 1]['url'] : '' );
// Course progress percentage
$progress_pct = 0;
if ( $user_id && $course_id && count( $flat_items ) ) {
    $done = \LearnKit\Data\Databases\ProgressDB::instance()->count_completed( $user_id, $course_id );
    $progress_pct = (int) round( min( $done, count( $flat_items ) ) / count( $flat_items ) * 100 );
}
$course = get_post( $course_id );
// public/css/learnkit-course-player.css (+ inline content width): already enqueued on
// lesson pages; this covers other routes. Before the header, so it prints in <head>.
wp_enqueue_style( 'learnkit-course-player' );
learnkit_get_header();
?>
<div class="lk-player" id="lk-player"
     data-lesson-id="<?php 
echo (int) $lesson_id;
?>"
     data-course-id="<?php 
echo (int) $course_id;
?>"
     data-nonce="<?php 
echo esc_attr( wp_create_nonce( 'wp_rest' ) );
?>"
     data-api="<?php 
echo esc_url( rest_url( 'learnkit/v1' ) );
?>"
     data-saved-pos="<?php 
echo (int) $saved_pos;
?>"
     data-completed="<?php 
echo ( $is_completed ? '1' : '0' );
?>">

	<!-- ── Top bar ────────────────────────────────────────────────────────── -->
	<div class="lk-player__topbar">
		<a href="<?php 
echo ( $course_id ? esc_url( get_permalink( $course_id ) ) : esc_url( learnkit_courses_url() ) );
?>"
		   class="lk-player__back">
			<span class="dashicons dashicons-arrow-left-alt"></span>
			<?php 
echo ( $course ? esc_html( $course->post_title ) : esc_html__( 'Back to Courses', 'learnkit' ) );
?>
		</a>

		<div class="lk-player__progress-bar-wrap" title="<?php 
/* translators: %d: percentage */
echo esc_attr( sprintf( __( '%d%% complete', 'learnkit' ), $progress_pct ) );
?>">
			<div class="lk-player__progress-bar">
				<div class="lk-player__progress-fill" style="width:<?php 
echo (int) $progress_pct;
?>%"></div>
			</div>
			<span class="lk-player__progress-label"><?php 
echo (int) $progress_pct;
?>%</span>
		</div>

		<div class="lk-player__topbar-actions">
			<?php 
if ( !$is_completed && ($is_enrolled || $can_manage) ) {
    ?>
			<button type="button" id="lk-mark-complete" class="lk-btn lk-btn--sm lk-btn--success">
				<span class="dashicons dashicons-yes"></span>
				<?php 
    esc_html_e( 'Mark Complete', 'learnkit' );
    ?>
			</button>
			<?php 
} elseif ( $is_completed ) {
    ?>
			<span class="lk-btn lk-btn--sm lk-btn--success lk-btn--completed">
				<span class="dashicons dashicons-yes-alt"></span>
				<?php 
    esc_html_e( 'Completed', 'learnkit' );
    ?>
			</span>
			<?php 
}
?>
		</div>
	</div>

	<!-- ── Main layout ────────────────────────────────────────────────────── -->
	<div class="lk-player__layout">

		<!-- Content area -->
		<main class="lk-player__main">

			<!-- Video / Media -->
			<?php 
if ( in_array( $lesson_type, [
    'video',
    'audio',
    'iframe',
    'embed'
], true ) && $video_url ) {
    ?>
			<div class="lk-player__media" id="lk-player-media">
				<?php 
    // Validated again at render time: a stored value that does not parse shows a neutral notice only.
    $lk_media = \LearnKit\Modules\MediaEmbed::parse( $video_url );
    if ( is_wp_error( $lk_media ) ) {
        \LearnKit\Modules\MediaEmbed::output_unavailable();
    } elseif ( 'iframe' === $lk_media['kind'] ) {
        echo '<div class="lk-player__iframe-wrap">';
        \LearnKit\Modules\MediaEmbed::output( $lk_media, [
            'id'    => 'lk-video-player',
            'title' => get_the_title( $lesson_id ),
            'start' => $saved_pos,
            'jsapi' => true,
        ] );
        echo '</div>';
    } else {
        \LearnKit\Modules\MediaEmbed::output( $lk_media, [
            'id'       => 'lk-video-player',
            'class'    => ( 'video' === $lk_media['kind'] ? 'lk-player__video' : 'lk-player__audio' ),
            'autoplay' => 'video' === $lk_media['kind'] && get_option( 'learnkit_autoplay_html5', 0 ),
            'data'     => [
                'data-start' => (int) $saved_pos,
            ],
        ] );
    }
    ?>
			</div>
			<?php 
} elseif ( 'pdf' === $lesson_type && $video_url ) {
    ?>
			<div class="lk-player__pdf">
				<?php 
    \LearnKit\Modules\MediaEmbed::output_pdf( $video_url );
    ?>
			</div>
			<?php 
}
?>

			<!-- Lesson content tabs -->
			<div class="lk-player__content-area">
				<div class="lk-player__content-tabs">
					<button class="lk-player__tab lk-player__tab--active" data-tab="overview">
						<?php 
esc_html_e( 'Overview', 'learnkit' );
?>
					</button>
					<?php 
if ( $qa_enabled ) {
    ?>
					<button class="lk-player__tab" data-tab="qa">
						<?php 
    esc_html_e( 'Q&amp;A', 'learnkit' );
    ?>
					</button>
					<?php 
}
?>
					<?php 
if ( $notes_enabled ) {
    ?>
					<button class="lk-player__tab" data-tab="notes">
						<?php 
    esc_html_e( 'My Notes', 'learnkit' );
    ?>
					</button>
					<?php 
}
?>
					<?php 
?>
				</div>

				<!-- Overview -->
				<div class="lk-player__tab-panel lk-player__tab-panel--active" id="lk-tab-overview">
					<?php 
if ( get_option( 'learnkit_enable_lesson_title', 1 ) ) {
    ?>
					<h1 class="lk-player__lesson-title"><?php 
    the_title();
    ?></h1>
					<?php 
}
?>
					<?php 
if ( $duration ) {
    ?>
					<p class="lk-player__lesson-meta">
						<span class="dashicons dashicons-clock"></span>
						<?php 
    echo esc_html( $duration );
    ?>
					</p>
					<?php 
}
?>
					<div class="lk-player__lesson-body">
						<?php 
the_content();
?>
					</div>
				</div>

				<!-- Q&A -->
				<?php 
if ( $qa_enabled ) {
    ?>
				<div class="lk-player__tab-panel" id="lk-tab-qa" hidden>
					<div class="lk-qa-wrap" data-lesson-id="<?php 
    echo (int) $lesson_id;
    ?>">
						<?php 
    if ( $user_id ) {
        ?>
						<form class="lk-qa-ask" style="margin-bottom:14px;">
							<textarea class="lk-qa-input lk-input lk-w-full" rows="3" placeholder="<?php 
        esc_attr_e( 'Ask a question about this lesson…', 'learnkit' );
        ?>"></textarea>
							<div style="display:flex;justify-content:flex-end;margin-top:6px;">
								<button type="submit" class="lk-btn lk-btn--primary lk-btn--sm"><?php 
        esc_html_e( 'Post Question', 'learnkit' );
        ?></button>
							</div>
						</form>
						<?php 
    } else {
        ?>
						<p class="lk-qa-login"><?php 
        esc_html_e( 'Please log in to ask a question.', 'learnkit' );
        ?></p>
						<?php 
    }
    ?>

						<div class="lk-qa-list" aria-live="polite">
							<div class="lk-qa-loading" style="color:#6b7280;font-size:13px;"><?php 
    esc_html_e( 'Loading questions…', 'learnkit' );
    ?></div>
						</div>
					</div>
				</div>
				<?php 
}
?>

				<!-- Notes -->
				<?php 
if ( $notes_enabled ) {
    ?>
				<div class="lk-player__tab-panel" id="lk-tab-notes" hidden>
					<?php 
    if ( $user_id ) {
        ?>
					<div class="lk-notes-wrap">
						<textarea id="lk-notes-editor" rows="6" placeholder="<?php 
        esc_attr_e( 'Write your notes for this lesson…', 'learnkit' );
        ?>" class="lk-input lk-w-full"></textarea>
						<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;gap:10px;">
							<span id="lk-notes-status" class="lk-notes-status" style="font-size:12px;color:#6b7280;"></span>
							<div style="display:flex;gap:8px;">
								<button type="button" id="lk-notes-delete" class="lk-btn lk-btn--ghost lk-btn--sm" style="display:none;">
									<?php 
        esc_html_e( 'Delete', 'learnkit' );
        ?>
								</button>
								<button type="button" id="lk-notes-save" class="lk-btn lk-btn--primary lk-btn--sm">
									<?php 
        esc_html_e( 'Save', 'learnkit' );
        ?>
								</button>
							</div>
						</div>
					</div>
					<?php 
    } else {
        ?>
					<p><?php 
        esc_html_e( 'Please log in to use notes.', 'learnkit' );
        ?></p>
					<?php 
    }
    ?>
				</div>
				<?php 
}
?>

				<?php 
?>
			</div>

			<!-- Prev / Next nav -->
			<div class="lk-player__lesson-nav">
				<?php 
if ( $prev_url ) {
    ?>
				<a href="<?php 
    echo esc_url( $prev_url );
    ?>" class="lk-btn lk-btn--secondary">
					<span class="dashicons dashicons-arrow-left-alt2"></span>
					<?php 
    esc_html_e( 'Previous Lesson', 'learnkit' );
    ?>
				</a>
				<?php 
} else {
    ?>
				<span></span>
				<?php 
}
?>

				<?php 
if ( $next_url ) {
    ?>
				<a href="<?php 
    echo esc_url( $next_url );
    ?>" class="lk-btn lk-btn--primary" id="lk-next-lesson">
					<?php 
    esc_html_e( 'Next Lesson', 'learnkit' );
    ?>
					<span class="dashicons dashicons-arrow-right-alt2"></span>
				</a>
				<?php 
} else {
    ?>
				<a href="<?php 
    echo ( $course_id ? esc_url( get_permalink( $course_id ) ) : '#' );
    ?>"
				   class="lk-btn lk-btn--success">
					<span class="dashicons dashicons-yes-alt"></span>
					<?php 
    esc_html_e( 'Finish Course', 'learnkit' );
    ?>
				</a>
				<?php 
}
?>
			</div>

		</main><!-- .lk-player__main -->

		<!-- Curriculum sidebar -->
		<aside class="lk-player__sidebar" id="lk-player-sidebar">
			<div class="lk-player__sidebar-header">
				<h3><?php 
esc_html_e( 'Course Content', 'learnkit' );
?></h3>
				<span class="lk-player__sidebar-progress">
					<?php 
/* translators: %d: percentage */
echo esc_html( sprintf( __( '%d%% complete', 'learnkit' ), $progress_pct ) );
?>
				</span>
				<button type="button" id="lk-sidebar-toggle" class="lk-player__sidebar-close" aria-label="<?php 
esc_attr_e( 'Close sidebar', 'learnkit' );
?>">
					<span class="dashicons dashicons-no-alt"></span>
				</button>
			</div>

			<div class="lk-player__sidebar-body">
				<?php 
foreach ( $curriculum as $section ) {
    $has_active = false;
    foreach ( $section['items'] as $item ) {
        if ( $item['lesson_id'] === $lesson_id && 'lesson' === learnkit_item_kind( $item['lesson_type'] ) ) {
            $has_active = true;
            break;
        }
    }
    ?>
				<div class="lk-ps-section<?php 
    echo ( $has_active ? ' lk-ps-section--open' : '' );
    ?>">
					<button type="button" class="lk-ps-section-header">
						<span class="lk-ps-section-title"><?php 
    echo esc_html( $section['title'] );
    ?></span>
						<span class="dashicons dashicons-arrow-down-alt2 lk-ps-chevron"></span>
					</button>
					<div class="lk-ps-items">
						<?php 
    foreach ( $section['items'] as $item ) {
        $lid = $item['lesson_id'];
        $learnkit_ikey = learnkit_item_key( $item['lesson_type'], $lid );
        $available = true;
        $active_cls = ( learnkit_item_key( 'lesson', $lesson_id ) === $learnkit_ikey ? ' lk-ps-item--active' : '' );
        $prog = ( isset( $learnkit_completed_keys[$learnkit_ikey] ) ? 'completed' : '' );
        $done_cls = ( 'completed' === $prog ? ' lk-ps-item--done' : '' );
        $type_icons = [
            'video'      => 'dashicons-video-alt3',
            'text'       => 'dashicons-text-page',
            'audio'      => 'dashicons-format-audio',
            'pdf'        => 'dashicons-media-document',
            'iframe'     => 'dashicons-embed-generic',
            'quiz'       => 'dashicons-feedback',
            'assignment' => 'dashicons-portfolio',
        ];
        $icon = $type_icons[$item['lesson_type']] ?? 'dashicons-text-page';
        // Curriculum title length: 0 = no limit (full title).
        $lk_ct_len = (int) get_option( 'learnkit_curriculum_title_length', 0 );
        $lk_item_ttl = $item['lesson_title'];
        if ( $lk_ct_len > 0 && mb_strlen( $lk_item_ttl ) > $lk_ct_len ) {
            $lk_item_ttl = rtrim( mb_substr( $lk_item_ttl, 0, $lk_ct_len ) ) . '…';
        }
        ?>
						<?php 
        // Resolve human-readable lock reason for locked items.
        // Date-based gates surface their unlock_date (drip map);
        // sequential / prerequisites / lock_after gates fall back
        // to a static reason string. Always visible — not hover-
        // only — per the UX brief.
        $lk_lock_text = '';
        ?>
						<div class="lk-ps-item<?php 
        echo esc_attr( $active_cls . $done_cls );
        ?> <?php 
        echo ( !$available ? 'lk-ps-item--locked' : '' );
        ?>" data-lesson-id="<?php 
        echo (int) $lid;
        ?>" data-item-key="<?php 
        echo esc_attr( $learnkit_ikey );
        ?>">
							<?php 
        if ( 'completed' === ($prog ?? '') ) {
            ?>
							<span class="dashicons dashicons-yes-alt lk-ps-check lk-ps-check--done lk-lesson-icon"></span>
							<?php 
        } else {
            ?>
							<span class="dashicons dashicons-marker lk-ps-check lk-lesson-icon"></span>
							<?php 
        }
        ?>
							<?php 
        if ( $available && ($is_enrolled || $item['is_free_preview'] || $can_manage) ) {
            ?>
							<a href="<?php 
            echo esc_url( learnkit_item_url( $item, $course_id ) );
            ?>" class="lk-ps-item-title" title="<?php 
            echo esc_attr( $item['lesson_title'] );
            ?>">
								<span class="dashicons <?php 
            echo esc_attr( $icon );
            ?> lk-ps-type-icon"></span>
								<?php 
            echo esc_html( $lk_item_ttl );
            ?>
							</a>
							<?php 
        } else {
            ?>
							<span class="lk-ps-item-title lk-ps-item-title--locked" title="<?php 
            echo esc_attr( $item['lesson_title'] );
            ?>">
								<span class="dashicons <?php 
            echo esc_attr( $icon );
            ?> lk-ps-type-icon"></span>
								<?php 
            echo esc_html( $lk_item_ttl );
            ?>
								<span class="dashicons dashicons-lock"></span>
							</span>
							<?php 
        }
        ?>
							<?php 
        if ( $item['duration'] ) {
            ?>
							<span class="lk-ps-duration"><?php 
            echo esc_html( $item['duration'] );
            ?></span>
							<?php 
        }
        ?>
							<?php 
        if ( $lk_lock_text ) {
            ?>
							<div class="lk-ps-lock-note" data-locked="1"><?php 
            echo esc_html( $lk_lock_text );
            ?></div>
							<?php 
        }
        ?>
						</div>
						<?php 
    }
    ?>
					</div>
				</div>
				<?php 
}
?>
			</div>
		</aside>

	</div><!-- .lk-player__layout -->
</div><!-- .lk-player -->

<?php 
wp_enqueue_script( 'learnkit-course-player' );
wp_add_inline_script( 'learnkit-course-player', 'var learnkitCoursePlayer = ' . wp_json_encode( [
    'autoCompleteTopic'  => (bool) get_option( 'learnkit_auto_complete_topic', 1 ),
    'autoLoadNextLesson' => (bool) get_option( 'learnkit_auto_load_next_lesson', 1 ),
    'notesEnabled'       => (bool) ($notes_enabled && $user_id),
    'notesRestUrl'       => rest_url( 'learnkit/v1/notes/' . $lesson_id ),
    'restNonce'          => wp_create_nonce( 'wp_rest' ),
    'qaEnabled'          => (bool) $qa_enabled,
    'qaRestUrl'          => rest_url( 'learnkit/v1/qa' ),
    'lessonId'           => (string) (int) $lesson_id,
    'canManage'          => (bool) $can_manage,
    'i18n'               => [
        'completed'             => __( 'Completed', 'learnkit' ),
        'complete'              => __( 'complete', 'learnkit' ),
        'noChanges'             => __( 'No changes.', 'learnkit' ),
        'saving'                => __( 'Saving…', 'learnkit' ),
        'saved'                 => __( 'Saved ✓', 'learnkit' ),
        'couldNotSaveTry'       => __( 'Could not save. Try again.', 'learnkit' ),
        'editing'               => __( 'Editing…', 'learnkit' ),
        'deleteNotesForThis'    => __( 'Delete notes for this lesson?', 'learnkit' ),
        'deleted'               => __( 'Deleted.', 'learnkit' ),
        'noQuestionsYetBe'      => __( 'No questions yet. Be the first to ask.', 'learnkit' ),
        'instructor'            => __( 'Instructor', 'learnkit' ),
        'student'               => __( 'Student', 'learnkit' ),
        'reply'                 => __( 'Reply', 'learnkit' ),
        'reopen'                => __( 'Reopen', 'learnkit' ),
        'markResolved'          => __( 'Mark resolved', 'learnkit' ),
        'delete'                => __( 'Delete', 'learnkit' ),
        'writeAReply'           => __( 'Write a reply…', 'learnkit' ),
        'failedToLoadQuestions' => __( 'Failed to load questions.', 'learnkit' ),
        'deleteThis'            => __( 'Delete this?', 'learnkit' ),
    ],
] ) . ';', 'before' );
?>

<?php 
learnkit_get_footer();