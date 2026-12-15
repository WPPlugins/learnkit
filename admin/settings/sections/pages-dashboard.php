<?php
/**
 * Settings section: Pages → Dashboard Page
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'Dashboard Page', 'learnkit' ) );
learnkit_page_row(   'learnkit_page_dashboard',           __( 'Frontend Dashboard Page', 'learnkit' ),   __( 'The student frontend dashboard page.', 'learnkit' ) );
learnkit_toggle_row( 'learnkit_enable_become_instructor',  __( 'Enable Become an Instructor', 'learnkit' ), __( 'Enable or disable the option for students to become instructors from their dashboard.', 'learnkit' ) );
