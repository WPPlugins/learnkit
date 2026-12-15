<?php

/**
 * Global sticky admin header — rendered on every LearnKit admin page.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$_lk_page = \LearnKit\Admin\Screens::current();
$_lk_action = (string) \LearnKit\Admin\Screens::arg( 'action' );
$_lk_labels = [
    'learnkit'                  => __( 'Dashboard', 'learnkit' ),
    'learnkit-courses'          => __( 'Courses', 'learnkit' ),
    'learnkit-course-new'       => __( 'Add New Course', 'learnkit' ),
    'learnkit-lessons'          => __( 'Lessons', 'learnkit' ),
    'learnkit-categories'       => __( 'Categories', 'learnkit' ),
    'learnkit-students'         => __( 'Students', 'learnkit' ),
    'learnkit-enrollments'      => __( 'Enrollments', 'learnkit' ),
    'learnkit-quizzes'          => __( 'Quizzes', 'learnkit' ),
    'learnkit-quiz-attempts'    => __( 'Quiz Attempts', 'learnkit' ),
    'learnkit-question-banks'   => __( 'Question Banks', 'learnkit' ),
    'learnkit-assignments'      => __( 'Assignments', 'learnkit' ),
    'learnkit-instructors'      => __( 'Instructors', 'learnkit' ),
    'learnkit-orders'           => __( 'Orders', 'learnkit' ),
    'learnkit-offline-payments' => __( 'Offline Payments', 'learnkit' ),
    'learnkit-notifications'    => __( 'Notifications', 'learnkit' ),
    'learnkit-addons'           => __( 'Add-ons', 'learnkit' ),
    'learnkit-settings'         => __( 'Settings', 'learnkit' ),
    'learnkit-setup'            => __( 'Setup Wizard', 'learnkit' ),
];
// Refine label for the categories page based on active tab
if ( 'learnkit-categories' === $_lk_page ) {
    $_lk_tab_labels = [
        'categories' => __( 'Categories', 'learnkit' ),
        'tags'       => __( 'Tags', 'learnkit' ),
    ];
    $_lk_active_tab = (string) \LearnKit\Admin\Screens::arg( 'tab' );
    $_lk_current_label = $_lk_tab_labels[$_lk_active_tab] ?? __( 'Categories', 'learnkit' );
} elseif ( 'learnkit-courses' === $_lk_page && 'edit' === $_lk_action ) {
    $_lk_current_label = __( 'Edit Course', 'learnkit' );
} elseif ( 'learnkit-quizzes' === $_lk_page && 'edit' === $_lk_action ) {
    $_lk_current_label = __( 'Edit Quiz', 'learnkit' );
} elseif ( 'learnkit-assignments' === $_lk_page && 'edit' === $_lk_action ) {
    $_lk_current_label = __( 'Edit Assignment', 'learnkit' );
} elseif ( 'learnkit-batches' === $_lk_page && ('edit' === $_lk_action || 'new' === $_lk_action) ) {
    $_lk_current_label = ( 'new' === $_lk_action ? __( 'New Batch', 'learnkit' ) : __( 'Edit Batch', 'learnkit' ) );
} else {
    $_lk_current_label = $_lk_labels[$_lk_page] ?? __( 'LearnKit', 'learnkit' );
}
// Nav links — highlight active based on current page
$_lk_is_addons = 'learnkit-addons' === $_lk_page;
$_lk_is_settings = 'learnkit-settings' === $_lk_page;
$_lk_is_dash = 'learnkit' === $_lk_page;
$_lk_is_setup = 'learnkit-setup' === $_lk_page;
?>
<div id="lk-global-header">
	<div id="lk-global-header__inner">
		<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit' ) );
?>" class="lk-global-header__logo" title="<?php 
esc_attr_e( 'LearnKit Dashboard', 'learnkit' );
?>">
			<img src="<?php 
echo esc_url( LEARNKIT_PLUGIN_URL . 'admin/images/logo.svg' );
?>" alt="LearnKit" height="28">
		</a>
		<span class="lk-global-header__sep" aria-hidden="true"></span>
		<span class="lk-global-header__label"><?php 
echo esc_html( $_lk_current_label );
?></span>

		<nav class="lk-global-header__nav" aria-label="<?php 
esc_attr_e( 'LearnKit navigation', 'learnkit' );
?>">
			<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit' ) );
?>"
			   class="lk-global-header__nav-link<?php 
echo ( $_lk_is_dash ? ' active' : '' );
?>">
				<?php 
esc_html_e( 'Dashboard', 'learnkit' );
?>
			</a>
			<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-addons' ) );
?>"
			   class="lk-global-header__nav-link<?php 
echo ( $_lk_is_addons ? ' active' : '' );
?>">
				<?php 
esc_html_e( 'Add-ons', 'learnkit' );
?>
			</a>
			<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-settings' ) );
?>"
			   class="lk-global-header__nav-link<?php 
echo ( $_lk_is_settings ? ' active' : '' );
?>">
				<?php 
esc_html_e( 'Settings', 'learnkit' );
?>
			</a>
			<a href="<?php 
echo esc_url( admin_url( 'admin.php?page=learnkit-setup' ) );
?>"
			   class="lk-global-header__nav-link<?php 
echo ( $_lk_is_setup ? ' active' : '' );
?>">
				<?php 
esc_html_e( 'Setup Wizard', 'learnkit' );
?>
			</a>
		</nav>
	</div>
</div>
