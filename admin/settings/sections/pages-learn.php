<?php
/**
 * Settings section: Pages → Learn Page
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'Learn Page', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_learn_page_header_footer',__( 'Enable Page Header & Footer', 'learnkit' ), __( 'Turn on to show your website\'s default page header & footer on the learn page.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_autoplay_html5',         __( 'Auto Play HTML5 Videos', 'learnkit' ),        __( 'Enable to automatically play HTML5 lesson videos when a lesson loads.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_enable_lesson_title',    __( 'Enable Lesson Title', 'learnkit' ),            __( 'Turn on this option if you want to show lesson title within lesson.', 'learnkit' ), 1 );

learnkit_heading( __( 'Layout', 'learnkit' ) );
learnkit_number_row( 'learnkit_curriculum_title_length', __( 'Curriculum Title Length', 'learnkit' ), __( 'Max characters to show in full title.', 'learnkit' ), 0, 200, 5 );
learnkit_number_row( 'learnkit_content_width',           __( 'Content Width', 'learnkit' ),           __( 'Max width of the lesson content area. 0 = full width.', 'learnkit' ), 0, 2000, 10, 0 );
learnkit_select_row(  'learnkit_content_width_unit',     __( 'Content Width Unit', 'learnkit' ), [
	'px' => 'px', '%' => '%', 'vw' => 'vw',
] );

learnkit_heading( __( 'Behaviour', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_disable_right_click',    __( 'Disable Right Click', 'learnkit' ),           __( 'Turn on if you want to disable right-click on lesson pages.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_auto_load_next_lesson',  __( 'Auto Load Next Lesson', 'learnkit' ),        __( 'Auto load the next lesson once the current one is completed.', 'learnkit' ), 1 );
learnkit_toggle_row( 'learnkit_auto_complete_topic',    __( 'Auto Complete Topic', 'learnkit' ),           __( 'Turn on this feature to automatically complete topics.', 'learnkit' ), 1 );
