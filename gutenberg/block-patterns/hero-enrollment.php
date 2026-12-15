<?php
if ( ! defined( 'ABSPATH' ) ) exit;
$pattern_title    = __( 'Hero Section with Enrollment CTA', 'learnkit' );
$pattern_keywords = [ 'hero', 'enroll', 'cta', 'banner' ];
$pattern_content  = '<!-- wp:cover {"dimRatio":60,"style":{"spacing":{"padding":{"top":"80px","bottom":"80px"}}}} -->
<div class="wp-block-cover" style="padding-top:80px;padding-bottom:80px;">
<span aria-hidden="true" class="wp-block-cover__background has-background-dim-60 has-background-dim"></span>
<div class="wp-block-cover__inner-container">

<!-- wp:heading {"level":1,"textAlign":"center","style":{"color":{"text":"#ffffff"}}} -->
<h1 class="wp-block-heading has-text-align-center has-text-color" style="color:#ffffff">' . esc_html__( 'Start Your Learning Journey', 'learnkit' ) . '</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","style":{"color":{"text":"#ffffffcc"}}} -->
<p class="has-text-align-center has-text-color" style="color:#ffffffcc">' . esc_html__( 'Join thousands of students and master new skills today.', 'learnkit' ) . '</p>
<!-- /wp:paragraph -->

<!-- wp:learnkit/countdown {"showLabels":true} /-->

<!-- wp:learnkit/enrollment-button {"visibility":"all"} /-->

</div>
</div>
<!-- /wp:cover -->';
