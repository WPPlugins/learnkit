<?php

/**
 * Tools Hub — central access point for all module management pages.
 *
 * Shows a card grid grouped by category. Only cards for active (or always-on)
 * modules are rendered. Inactive-module cards are hidden so the hub stays clean.
 *
 * @package LearnKit
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Same gate as the admin menu: toggled on, licensed and code present.
$is = static fn( string $m ): bool => \LearnKit\Core\ModuleRegistry::is_active( $m );
/**
 * Sections → tools.
 * Each tool: label, url, desc, icon (inline SVG path), condition (bool).
 * SVG paths use a 24×24 viewBox (Feather icon set).
 */
$learnkit_tool_sections = null;
if ( null === $learnkit_tool_sections ) {
    $learnkit_tool_sections = [
        [
            'title' => __( 'Course Tools', 'learnkit' ),
            'color' => '#6366f1',
            'tools' => [[
                'label'     => __( 'Categories', 'learnkit' ),
                'desc'      => __( 'Course categories, tags and difficulty levels', 'learnkit' ),
                'url'       => admin_url( 'admin.php?page=learnkit-categories' ),
                'condition' => true,
                'module'    => '',
                'svg'       => '<path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/>',
            ]],
        ],
        [
            'title' => __( 'Quiz & Assessment', 'learnkit' ),
            'color' => '#8b5cf6',
            'tools' => [[
                'label'     => __( 'Question Banks', 'learnkit' ),
                'desc'      => __( 'Build and organise your question library', 'learnkit' ),
                'url'       => \LearnKit\Admin\Screens::url( 'learnkit-quizzes', [
                    'action' => 'question-bank',
                ] ),
                'condition' => true,
                'module'    => '',
                'svg'       => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>',
            ], [
                'label'     => __( 'Quiz Attempts', 'learnkit' ),
                'desc'      => __( 'Review and grade all student quiz attempts', 'learnkit' ),
                'url'       => admin_url( 'admin.php?page=learnkit-quiz-attempts' ),
                'condition' => true,
                'module'    => '',
                'svg'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
            ]],
        ],
        [
            'title' => __( 'Commerce', 'learnkit' ),
            'color' => '#059669',
            'tools' => [[
                'label'     => __( 'Enrollments', 'learnkit' ),
                'desc'      => __( 'View and manage all course enrollments', 'learnkit' ),
                'url'       => admin_url( 'admin.php?page=learnkit-orders' ),
                'condition' => true,
                'module'    => '',
                'svg'       => '<circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/>',
            ], [
                'label'     => __( 'Offline Payments', 'learnkit' ),
                'desc'      => __( 'Bank transfer payment records', 'learnkit' ),
                'url'       => admin_url( 'admin.php?page=learnkit-offline-payments' ),
                'condition' => $is( 'offline-payment' ),
                'module'    => 'offline-payment',
                'svg'       => '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
            ], [
                'label'     => __( 'Payment Confirmations', 'learnkit' ),
                'desc'      => __( 'Verify and approve submitted receipts', 'learnkit' ),
                'url'       => admin_url( 'admin.php?page=learnkit-payment-confirmations' ),
                'condition' => $is( 'payment-verification' ),
                'module'    => 'payment-verification',
                'svg'       => '<polyline points="20 6 9 17 4 12"/>',
            ]],
        ],
        [
            'title' => __( 'Engagement', 'learnkit' ),
            'color' => '#db2777',
            'tools' => [[
                'label'     => __( 'Notifications', 'learnkit' ),
                'desc'      => __( 'View notification log and delivery status', 'learnkit' ),
                'url'       => admin_url( 'admin.php?page=learnkit-notifications' ),
                'condition' => true,
                'module'    => '',
                'svg'       => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>',
            ]],
        ]
    ];
}
$sections = $learnkit_tool_sections;
// Pre-filter: remove sections where no tools are active.
$sections = array_filter( $sections, function ( $section ) {
    foreach ( $section['tools'] as $tool ) {
        if ( $tool['condition'] ) {
            return true;
        }
    }
    return false;
} );
?>

<div class="wrap learnkit-page lk-tools-page">

	<div class="lk-tools-header">
		<h1 class="lk-tools-title"><?php 
esc_html_e( 'Tools', 'learnkit' );
?></h1>
		<p class="lk-tools-subtitle"><?php 
esc_html_e( 'Quick access to all active module management pages.', 'learnkit' );
?></p>
	</div>

	<?php 
if ( empty( $sections ) ) {
    ?>
		<div class="lk-tools-empty">
			<svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#9ca3af" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
			<p><?php 
    esc_html_e( 'No add-on modules are active yet.', 'learnkit' );
    ?></p>
			<a href="<?php 
    echo esc_url( admin_url( 'admin.php?page=learnkit-addons' ) );
    ?>" class="button button-primary">
				<?php 
    esc_html_e( 'Go to Add-ons', 'learnkit' );
    ?>
			</a>
		</div>
	<?php 
}
?>

	<?php 
foreach ( $sections as $section ) {
    ?>
	<div class="lk-tools-section">
		<h2 class="lk-tools-section-title" style="border-left-color:<?php 
    echo esc_attr( $section['color'] );
    ?>">
			<?php 
    echo esc_html( $section['title'] );
    ?>
		</h2>
		<div class="lk-tools-grid">
			<?php 
    foreach ( $section['tools'] as $tool ) {
        if ( !$tool['condition'] ) {
            continue;
        }
        ?>
			<a href="<?php 
        echo esc_url( $tool['url'] );
        ?>" class="lk-tool-card">
				<div class="lk-tool-card__icon" style="background:<?php 
        echo esc_attr( $section['color'] );
        ?>15; color:<?php 
        echo esc_attr( $section['color'] );
        ?>;">
					<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
						<?php 
        echo wp_kses( $tool['svg'], learnkit_allowed_svg_html() );
        ?>
					</svg>
				</div>
				<div class="lk-tool-card__body">
					<span class="lk-tool-card__name"><?php 
        echo esc_html( $tool['label'] );
        ?></span>
					<span class="lk-tool-card__desc"><?php 
        echo esc_html( $tool['desc'] );
        ?></span>
				</div>
				<svg class="lk-tool-card__arrow" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
			</a>
			<?php 
    }
    ?>
		</div>
	</div>
	<?php 
}
?>

	<?php 
\LearnKit\Core\SchemaStatus::render_tools_section();
?>

</div><!-- .lk-tools-page -->

