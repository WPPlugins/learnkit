<?php
/**
 * Admin dashboard page template.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="wrap">
	<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
	<p><?php esc_html_e( 'Welcome to LearnKit!', 'learnkit' ); ?></p>
</div>
