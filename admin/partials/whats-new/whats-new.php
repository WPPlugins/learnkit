<?php
/**
 * Admin partial: What's New
 *
 * @package LearnKit
 */
if ( ! defined( 'ABSPATH' ) ) exit;

$changelog = [
	[
		'version' => '1.0.0',
		'date'    => '2025-04-01',
		'items'   => [
			[ 'type' => 'new',      'text' => __( 'Initial release — 34 LMS modules', 'learnkit' ) ],
			[ 'type' => 'new',      'text' => __( 'MemberPress, PMP, RCP, SureMembers integrations', 'learnkit' ) ],
			[ 'type' => 'new',      'text' => __( 'EDD, Groundhogg, SendGrid, Jitsi integrations', 'learnkit' ) ],
			[ 'type' => 'new',      'text' => __( 'Physical Institute & Branch Management modules', 'learnkit' ) ],
			[ 'type' => 'new',      'text' => __( 'Fluent Community, DashPress, Divi, Loco Translate integrations', 'learnkit' ) ],
			[ 'type' => 'improved', 'text' => __( 'Revamped admin menu with collapsible groups', 'learnkit' ) ],
			[ 'type' => 'improved', 'text' => __( 'Add-ons page now shows Settings & Manage buttons per module', 'learnkit' ) ],
		],
	],
];
?>
<div class="wrap learnkit-wrap">
	<h1><?php esc_html_e( "What's New in LearnKit", 'learnkit' ); ?></h1>
	<p class="description"><?php
		/* translators: %s: value */
		echo esc_html( sprintf( __( 'Current version: %s', 'learnkit' ), esc_html( LEARNKIT_VERSION ) ) );
		?></p>


	<div class="lk-changelog">
	<?php foreach ( $changelog as $release ) : ?>
		<div class="lk-changelog__version">
			<h2><?php
				/* translators: %s: value */
				echo esc_html( sprintf( __( 'Version %s', 'learnkit' ), esc_html( $release['version'] ) ) );
				?></h2>
			<p class="lk-changelog__date"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $release['date'] ) ) ); ?></p>
			<ul class="lk-changelog__items">
			<?php foreach ( $release['items'] as $item ) : ?>
				<li>
					<span class="lk-badge lk-badge--<?php echo esc_attr( $item['type'] ); ?>"><?php echo esc_html( $item['type'] ); ?></span>
					<span><?php echo esc_html( $item['text'] ); ?></span>
				</li>
			<?php endforeach; ?>
			</ul>
		</div>
	<?php endforeach; ?>
	</div>
</div>
