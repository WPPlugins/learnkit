<?php
/**
 * Settings section: Pages → Instructor Page
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'Instructor Page', 'learnkit' ) );
// Instructor registration uses the shared Register page (Pages → Student) gated
// by the "Allow Instructor Registration" toggle (General) — no separate page key.
learnkit_toggle_row( 'learnkit_instructor_public_profile', __( 'Public Profile', 'learnkit' ),    __( 'Enable instructor public profile pages.', 'learnkit' ), 1 );
learnkit_toggle_row( 'learnkit_instructor_update_price',  __( 'Allow Update Course Price', 'learnkit' ), __( 'Enable instructors to update their own course price.', 'learnkit' ), 1 );
learnkit_toggle_row( 'learnkit_instructor_reviewed',      __( 'Verified Instructor Badge', 'learnkit' ), __( 'Show a "Verified Instructor" badge next to the instructor on every course page.', 'learnkit' ) );
