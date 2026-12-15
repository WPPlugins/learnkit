<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$pattern_title = __( 'Instructor Showcase', 'learnkit' );
$pattern_keywords = [
    'instructor',
    'teacher',
    'team',
    'profile'
];
$learnkit_leaderboard_block = '';
$pattern_content = '<!-- wp:group {"className":"lk-wrap","layout":{"type":"constrained"}} -->
<div class="wp-block-group lk-wrap">

<!-- wp:heading {"textAlign":"center"} -->
<h2 class="wp-block-heading has-text-align-center">' . esc_html__( 'Meet Your Instructor', 'learnkit' ) . '</h2>
<!-- /wp:heading -->

<!-- wp:learnkit/instructor-card {"showBio":true,"showStats":true,"avatarSize":96} /-->

<!-- wp:separator -->
<hr class="wp-block-separator has-alpha-channel-opacity"/>
<!-- /wp:separator -->

<!-- wp:learnkit/reviews {"showSummary":true,"limit":3} /-->

' . $learnkit_leaderboard_block . '</div>
<!-- /wp:group -->';