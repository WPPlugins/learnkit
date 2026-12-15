<?php
/**
 * Settings section: Pages → Password Reset Page
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

learnkit_heading( __( 'Password Reset Page', 'learnkit' ) );
learnkit_page_row( 'learnkit_lostpassword_page_id', __( 'Password Reset Page', 'learnkit' ), __( 'Page with the [learnkit_forgot_password] shortcode for frontend password reset.', 'learnkit' ) );
