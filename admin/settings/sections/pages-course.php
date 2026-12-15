<?php

/**
 * Settings section: Pages → Course Page
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_heading( __( 'Course Page', 'learnkit' ) );
learnkit_page_row( 'learnkit_courses_page_id', __( 'Course Page', 'learnkit' ), __( 'Page that displays the course archive.', 'learnkit' ) );
learnkit_toggle_row(
    'learnkit_course_expire_enrollment',
    __( 'Expire Enrollment', 'learnkit' ),
    __( 'Allow setting an expiration date on student enrollments. When off, expired enrollments are not auto-revoked.', 'learnkit' ),
    1
);
learnkit_toggle_row( 'learnkit_review_moderation', __( 'Moderate Reviews', 'learnkit' ), __( 'Hold new course reviews for admin approval before they appear. Off = reviews publish immediately.', 'learnkit' ) );
learnkit_number_row(
    'learnkit_course_minimum_completion',
    __( 'Minimum Completion to Review (%)', 'learnkit' ),
    __( 'Students must complete at least this percentage to review.', 'learnkit' ),
    0,
    100,
    5
);
learnkit_toggle_row( 'learnkit_course_share', __( 'Course Share', 'learnkit' ), __( 'Enable this option to show the Course Share action.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_reset_progress_on_reenroll', __( 'Reset Course Progress on Re-enrollment', 'learnkit' ), __( 'When enabled, progress is cleared if a student re-enrolls.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_prelaunch_timer', __( 'Course Pre Launch Timer', 'learnkit' ), __( 'Show a countdown timer on courses that have a scheduled start date.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_course_excerpt', __( 'Course Excerpt', 'learnkit' ), __( 'Enable to show course excerpt on course cards.', 'learnkit' ) );
learnkit_heading( __( 'Course Archive Per Page', 'learnkit' ) );
learnkit_number_row(
    'learnkit_courses_per_page',
    __( 'Course Archive Per Page', 'learnkit' ),
    __( 'Number of courses to show per page.', 'learnkit' ),
    1,
    100,
    1,
    12
);
learnkit_number_row(
    'learnkit_courses_per_row_desktop',
    __( 'Course Archive Per Row (Desktop)', 'learnkit' ),
    __( 'Set the number of columns to show on desktop view.', 'learnkit' ),
    1,
    6,
    1,
    3
);
learnkit_number_row(
    'learnkit_courses_per_row_tablet',
    __( 'Course Archive Per Row (Tablet)', 'learnkit' ),
    __( 'Set the number of columns to show on tablet view.', 'learnkit' ),
    1,
    4,
    1,
    2
);
learnkit_number_row(
    'learnkit_courses_per_row_mobile',
    __( 'Course Archive Per Row (Mobile)', 'learnkit' ),
    __( 'Set the number of columns to show on mobile view.', 'learnkit' ),
    1,
    2,
    1,
    1
);
learnkit_heading( __( 'Course Archive', 'learnkit' ) );
learnkit_select_row( 'learnkit_course_archive_sidebar', __( 'Course Archive Sidebar', 'learnkit' ), [
    'none'  => __( 'None', 'learnkit' ),
    'left'  => __( 'Left Sidebar', 'learnkit' ),
    'right' => __( 'Right Sidebar', 'learnkit' ),
] );
learnkit_select_row( 'learnkit_course_archive_order', __( 'Course Archive Order', 'learnkit' ), [
    'default'   => __( 'Default Sorting', 'learnkit' ),
    'newest'    => __( 'Newest First', 'learnkit' ),
    'oldest'    => __( 'Oldest First', 'learnkit' ),
    'title_asc' => __( 'Title A → Z', 'learnkit' ),
    'popular'   => __( 'Most Popular', 'learnkit' ),
] );
learnkit_heading( __( 'Course Details', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_show_enrolled_count', __( 'Total Enrolled Count', 'learnkit' ), __( 'Enable to show total enrolled count to students.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_topics_first_open', __( 'Topics First Item Open', 'learnkit' ), __( 'Enable to have the first topic item open by default.', 'learnkit' ) );