<?php
/**
 * Settings section: General
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'General', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_load_font',            __( 'Load LearnKit Font', 'learnkit' ),            __( 'Enable to load the built-in LearnKit font from Google Fonts. Off (default) inherits your theme font and makes no external request.', 'learnkit' ), 0 );
learnkit_toggle_row( 'learnkit_custom_login',         __( 'Enable LearnKit Login', 'learnkit' ),         __( 'Replace the default WordPress login page with the LearnKit branded login.', 'learnkit' ), 1 );
learnkit_toggle_row( 'learnkit_auto_enroll',          __( 'Enable Auto Enroll After Registration', 'learnkit' ), __( 'When on, newly registered students are automatically enrolled in the courses you select below.', 'learnkit' ) );
echo '<div class="lk-ae-children" data-show-when="learnkit_auto_enroll">';
$lk_ae_courses = get_posts( [
	'post_type'        => 'learnkit_course',
	'post_status'      => 'publish',
	'numberposts'      => -1,
	'orderby'          => 'title',
	'order'            => 'ASC',
	'suppress_filters' => false,
] );
$lk_ae_options = [];
foreach ( $lk_ae_courses as $lk_c ) {
	$lk_ae_options[ $lk_c->ID ] = $lk_c->post_title;
}
learnkit_checklist_row(
	'learnkit_auto_enroll_courses',
	__( 'Courses to Auto-Enroll', 'learnkit' ),
	$lk_ae_options,
	__( 'New students will be automatically enrolled in every course you check here.', 'learnkit' )
);
echo '</div>';
?>
<?php wp_enqueue_script( 'learnkit-settings-auto-enroll' ); ?>
<?php

learnkit_heading( __( 'Menu Login Icon', 'learnkit' ) );
learnkit_toggle_row(
	'learnkit_menu_login_icon',
	__( 'Menu Login Icon', 'learnkit' ),
	__( 'Show a login icon on the right side of your theme\'s primary menu. Logged-out users see a login/register popup; logged-in users go to the dashboard.', 'learnkit' )
);
echo '<div class="lk-mli-children" data-show-when="learnkit_menu_login_icon">';
learnkit_number_row(
	'learnkit_menu_login_icon_size',
	__( 'Icon Size (px)', 'learnkit' ),
	__( 'Diameter of the icon circle. Default 32. Smaller scales nicely on mobile.', 'learnkit' ),
	20, 64, 1
);
learnkit_color_row( 'learnkit_menu_login_circle_border', __( 'Circle Border Color', 'learnkit' ), '#4F46E5', __( 'Border color of the icon circle.', 'learnkit' ) );
learnkit_color_row( 'learnkit_menu_login_circle_bg',     __( 'Circle Background Color', 'learnkit' ), '#FFFFFF', __( 'Fill color of the icon circle.', 'learnkit' ) );
learnkit_color_row( 'learnkit_menu_login_icon_color',    __( 'Icon Color', 'learnkit' ), '#4F46E5', __( 'Color of the user/login glyph.', 'learnkit' ) );
echo '</div>';
?>
<?php wp_enqueue_script( 'learnkit-settings-menu-login' ); ?>
<?php

learnkit_heading( __( 'Instructors', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_allow_instructor_registration',   __( 'Allow Instructor Registration', 'learnkit' ), __( 'Show a "Register as Instructor" option on the registration page so visitors can sign up as instructors.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_instructor_course_auto_publish',  __( 'Auto-publish Instructor Courses', 'learnkit' ), __( 'Publish new courses created by instructors immediately. When off, instructor courses are saved as Pending and require admin approval.', 'learnkit' ) );

learnkit_heading( __( 'Lessons', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_lesson_notes_enabled', __( 'Enable Notes in Lessons', 'learnkit' ),    __( 'Show a private Notes panel on each lesson so students can take personal notes while learning.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_lesson_qa_enabled',    __( 'Enable Questions in Lessons', 'learnkit' ), __( 'Show a Questions & Answers section under each lesson where students can ask questions and instructors can reply.', 'learnkit' ) );

learnkit_heading( __( 'Site Configuration', 'learnkit' ) );
learnkit_select_row( 'learnkit_currency', __( 'Currency', 'learnkit' ), [
	'USD' => 'USD — US Dollar',     'EUR' => 'EUR — Euro',           'GBP' => 'GBP — British Pound',
	'INR' => 'INR — Indian Rupee',  'PKR' => 'PKR — Pakistani Rupee','BDT' => 'BDT — Bangladeshi Taka',
	'AUD' => 'AUD — Australian Dollar', 'CAD' => 'CAD — Canadian Dollar',
	'AED' => 'AED — UAE Dirham',    'NGN' => 'NGN — Nigerian Naira', 'ZAR' => 'ZAR — South African Rand',
	'BRL' => 'BRL — Brazilian Real','JPY' => 'JPY — Japanese Yen',
] );
learnkit_select_row( 'learnkit_currency_position', __( 'Currency Position', 'learnkit' ), [
	'before' => __( 'Before amount ($99)', 'learnkit' ),
	'after'  => __( 'After amount (99$)', 'learnkit' ),
] );
learnkit_select_row( 'learnkit_enrollment_mode', __( 'Default Enrollment Mode', 'learnkit' ), [
	'open'   => __( 'Open (anyone can enroll)', 'learnkit' ),
	'closed' => __( 'Closed (manual only)', 'learnkit' ),
	'invite' => __( 'Invite only', 'learnkit' ),
] );
learnkit_text_row( 'learnkit_course_slug',  __( 'Course URL Slug', 'learnkit' ),  __( 'e.g. "courses" → yoursite.com/courses/course-name', 'learnkit' ), 'courses' );
learnkit_text_row( 'learnkit_lesson_slug',  __( 'Lesson URL Slug', 'learnkit' ),  '', 'lessons' );
