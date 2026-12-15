<?php

/**
 * Settings section: Brand & Style
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
learnkit_heading( __( 'Brand', 'learnkit' ) );
learnkit_color_row( 'learnkit_color_primary', __( 'Primary Color', 'learnkit' ), '#7b68ee' );
learnkit_color_row( 'learnkit_color_secondary', __( 'Secondary Color', 'learnkit' ), '#eae8fa' );
learnkit_color_row( 'learnkit_color_text', __( 'Text Color', 'learnkit' ), '#111111' );
learnkit_color_row( 'learnkit_color_gray', __( 'Gray Color', 'learnkit' ), '#f6f7f9' );
learnkit_color_row( 'learnkit_color_border', __( 'Border Color', 'learnkit' ), '#E5E4E6' );
learnkit_heading( __( 'Style', 'learnkit' ) );
?>
<div class="lk-style-cards">
	<?php 
$style_links = [
    [
        'icon'  => '⚙️',
        'title' => __( 'Course Archive Style', 'learnkit' ),
        'desc'  => __( 'Sorting or hide filter and manage query settings.', 'learnkit' ),
        'url'   => \LearnKit\Admin\Screens::url( 'learnkit-settings', [
            'section' => 'pages',
            'sub'     => 'course',
        ] ),
    ],
    [
        'icon'  => '🛍️',
        'title' => __( 'Course Single Styles', 'learnkit' ),
        'desc'  => __( 'Set course single page spacing and colors.', 'learnkit' ),
        'url'   => \LearnKit\Admin\Screens::url( 'learnkit-settings', [
            'section' => 'pages',
            'sub'     => 'course',
        ] ),
    ],
    [
        'icon'  => '📖',
        'title' => __( 'Learn Page Styles', 'learnkit' ),
        'desc'  => __( 'Set learn page spacing and colors.', 'learnkit' ),
        'url'   => \LearnKit\Admin\Screens::url( 'learnkit-settings', [
            'section' => 'pages',
            'sub'     => 'learn',
        ] ),
    ],
    [
        'icon'  => '🖥️',
        'title' => __( 'Frontend Dashboard Styles', 'learnkit' ),
        'desc'  => __( 'Set frontend dashboard spacing and colors.', 'learnkit' ),
        'url'   => \LearnKit\Admin\Screens::url( 'learnkit-settings', [
            'section' => 'pages',
            'sub'     => 'dashboard',
        ] ),
    ]
];
foreach ( $style_links as $card ) {
    ?>
	<div class="lk-style-card">
		<div class="lk-style-card-icon"><?php 
    echo esc_html( $card['icon'] );
    ?></div>
		<h4><?php 
    echo esc_html( $card['title'] );
    ?></h4>
		<p><?php 
    echo esc_html( $card['desc'] );
    ?></p>
		<a href="<?php 
    echo esc_url( $card['url'] );
    ?>">
			<?php 
    esc_html_e( 'Go To Option', 'learnkit' );
    ?> →
		</a>
	</div>
	<?php 
}
?>
</div>
