<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$pattern_title    = __( 'Course Catalog Page', 'learnkit' );
$pattern_keywords = [ 'courses', 'catalog', 'grid', 'lms' ];
$pattern_content  = '<!-- wp:group {"className":"lk-wrap","layout":{"type":"constrained"}} -->
<div class="wp-block-group lk-wrap">

<!-- wp:heading {"level":1,"textAlign":"center"} -->
<h1 class="wp-block-heading has-text-align-center">' . esc_html__( 'All Courses', 'learnkit' ) . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","className":"lk-hero-sub"} -->
<p class="has-text-align-center lk-hero-sub">' . esc_html__( 'Browse our full catalogue and start learning today.', 'learnkit' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:learnkit/course-grid {"postsPerPage":9,"columns":3,"showPagination":true} /-->

</div>
<!-- /wp:group -->';
