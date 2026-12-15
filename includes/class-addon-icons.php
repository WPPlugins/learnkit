<?php
/**
 * SVG icon renderer for add-on cards.
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return an inline SVG icon for an add-on card.
 *
 * Most icon paths come from Feather Icons (https://feathericons.com/), (c) Cole Bemis, MIT License.
 *
 * @param string $icon  Icon slug.
 * @param string $color Stroke/fill colour.
 * @return string  Safe HTML string.
 */
function learnkit_addon_icon( $icon, $color = 'currentColor' ) {
	$c = esc_attr( $color );

	$icons = [
		'certificate'     => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='8' r='4'/><path d='M6 20v-2a6 6 0 0 1 12 0v2'/><path d='M9 20l3 3 3-3'/></svg>",
		'preview'         => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z'/><circle cx='12' cy='12' r='3'/></svg>",
		'quiz'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='10'/><path d='M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3'/><line x1='12' y1='17' x2='12.01' y2='17'/></svg>",
		'assignment'      => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z'/><polyline points='14 2 14 8 20 8'/><line x1='16' y1='13' x2='8' y2='13'/><line x1='16' y1='17' x2='8' y2='17'/></svg>",
		'bundle'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='2' y='7' width='20' height='14' rx='2'/><path d='M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2'/><line x1='12' y1='12' x2='12' y2='16'/><line x1='10' y1='14' x2='14' y2='14'/></svg>",
		'drip'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z'/></svg>",
		'prerequisite'    => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polyline points='22 12 18 12 15 21 9 3 6 12 2 12'/></svg>",
		'notification'    => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9'/><path d='M13.73 21a2 2 0 0 1-3.46 0'/></svg>",
		'scorm'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M4 19.5A2.5 2.5 0 0 1 6.5 17H20'/><path d='M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z'/></svg>",
		'calendar'        => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='4' width='18' height='18' rx='2'/><line x1='16' y1='2' x2='16' y2='6'/><line x1='8' y1='2' x2='8' y2='6'/><line x1='3' y1='10' x2='21' y2='10'/></svg>",
		'attachment'      => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48'/></svg>",
		'gradebook'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><line x1='18' y1='20' x2='18' y2='10'/><line x1='12' y1='20' x2='12' y2='4'/><line x1='6' y1='20' x2='6' y2='14'/></svg>",
		'wishlist'        => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z'/></svg>",
		'batch'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/></svg>",
		'live'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='23 7 16 12 23 17 23 7'/><rect x='1' y='5' width='15' height='14' rx='2'/></svg>",
		'stripe'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='1' y='4' width='22' height='16' rx='2'/><line x1='1' y1='10' x2='23' y2='10'/></svg>",
		'paypal'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M7 11l1-8h8a4 4 0 0 1 4 4c0 3-2 4-5 4H9l-1 8H5L7 3'/></svg>",
		'razorpay'        => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='13 2 3 14 12 14 11 22 21 10 12 10 13 2'/></svg>",
		'edd'             => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='9' cy='21' r='1'/><circle cx='20' cy='21' r='1'/><path d='M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6'/></svg>",
		'woocommerce'     => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z'/><line x1='3' y1='6' x2='21' y2='6'/><path d='M16 10a4 4 0 0 1-8 0'/></svg>",
		'subscription'    => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M23 12a11.05 11.05 0 0 0-22 0zm-5 7a3 3 0 0 1-6 0v-7'/></svg>",
		'offline'         => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='2' y='5' width='20' height='14' rx='2'/><line x1='2' y1='10' x2='22' y2='10'/></svg>",
		'coupon'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z'/><line x1='7' y1='7' x2='7.01' y2='7'/></svg>",
		'affiliate'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='18' cy='5' r='3'/><circle cx='6' cy='12' r='3'/><circle cx='18' cy='19' r='3'/><line x1='8.59' y1='13.51' x2='15.42' y2='17.49'/><line x1='15.41' y1='6.51' x2='8.59' y2='10.49'/></svg>",
		'multi-instructor'=> "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/></svg>",
		'analytics'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><line x1='18' y1='20' x2='18' y2='10'/><line x1='12' y1='20' x2='12' y2='4'/><line x1='6' y1='20' x2='6' y2='14'/><line x1='2' y1='20' x2='22' y2='20'/></svg>",
		'group'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/></svg>",
		'manual'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polyline points='20 6 9 17 4 12'/></svg>",
		'attendance'      => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><polyline points='16 11 18 13 22 9'/></svg>",
		'social-login'    => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M20.317 4.37a19.791 19.791 0 0 0-4.885-1.515.074.074 0 0 0-.079.037c-.21.375-.444.864-.608 1.25a18.27 18.27 0 0 0-5.487 0 12.64 12.64 0 0 0-.617-1.25.077.077 0 0 0-.079-.037A19.736 19.736 0 0 0 3.677 4.37'/><circle cx='12' cy='12' r='10'/></svg>",
		'portfolio'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='2' y='7' width='20' height='14' rx='2'/><path d='M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2'/></svg>",
		'restrict'        => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='11' width='18' height='11' rx='2' ry='2'/><path d='M7 11V7a5 5 0 0 1 10 0v4'/></svg>",
		'paid-membership' => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z'/></svg>",
		'sure-members'    => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z'/></svg>",
		'memberpress'     => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2'/><circle cx='12' cy='7' r='4'/></svg>",
		'migration'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polyline points='16 3 21 3 21 8'/><line x1='4' y1='20' x2='21' y2='3'/><polyline points='21 16 21 21 16 21'/><line x1='15' y1='15' x2='21' y2='21'/></svg>",
		'white-label'     => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='3'/><path d='M19.07 4.93l-1.41 1.41M5.34 17.66l-1.41 1.41M22 12h-2M4 12H2M19.07 19.07l-1.41-1.41M5.34 6.34 3.93 4.93M12 22v-2M12 4V2'/></svg>",
		'crm'             => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'/></svg>",
		'cert-verify'     => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M9 11l3 3L22 4'/><path d='M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11'/></svg>",
		'fluentcrm'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z'/><polyline points='22,6 12,13 2,6'/></svg>",
		'mailchimp'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z'/><polyline points='22,6 12,13 2,6'/></svg>",
		'sendfox'         => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><line x1='22' y1='2' x2='11' y2='13'/><polygon points='22 2 15 22 11 13 2 9 22 2'/></svg>",
		'whatsapp'        => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z'/></svg>",
		'elementor'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='3' width='18' height='18' rx='2'/><line x1='9' y1='3' x2='9' y2='21'/></svg>",
		'elementor-addon' => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='3' width='18' height='18' rx='2'/><line x1='9' y1='3' x2='9' y2='21'/><line x1='3' y1='9' x2='21' y2='9'/></svg>",
		'divi'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='3' width='7' height='7' rx='1'/><rect x='14' y='3' width='7' height='7' rx='1'/><rect x='3' y='14' width='7' height='7' rx='1'/><rect x='14' y='14' width='7' height='7' rx='1'/></svg>",
		'gutenberg'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='3' width='18' height='18' rx='2'/><line x1='3' y1='12' x2='21' y2='12'/></svg>",
		'google-meet'     => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='23 7 16 12 23 17 23 7'/><rect x='1' y='5' width='15' height='14' rx='2'/></svg>",
		'zoom'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='23 7 16 12 23 17 23 7'/><rect x='1' y='5' width='15' height='14' rx='2'/></svg>",
		'community'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/></svg>",
		'dashpress'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='3' width='7' height='9' rx='1'/><rect x='14' y='3' width='7' height='5' rx='1'/><rect x='14' y='12' width='7' height='9' rx='1'/><rect x='3' y='16' width='7' height='5' rx='1'/></svg>",
		'gamification'    => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2'/></svg>",
		'buddypress'      => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'/></svg>",
		'buddyboss'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z'/></svg>",
		'fluentcommunity' => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><path d='M23 21v-2a4 4 0 0 0-3-3.87'/><path d='M16 3.13a4 4 0 0 1 0 7.75'/></svg>",
		'social-security' => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z'/></svg>",
		'piracy'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='11' width='18' height='11' rx='2'/><path d='M7 11V7a5 5 0 0 1 10 0v4'/><line x1='8' y1='8' x2='16' y2='16'/></svg>",
		'ai'              => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M12 2a2 2 0 0 1 2 2c0 .74-.4 1.39-1 1.73V7h1a7 7 0 0 1 7 7h1a1 1 0 0 1 1 1v3a1 1 0 0 1-1 1h-1v1a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-1H2a1 1 0 0 1-1-1v-3a1 1 0 0 1 1-1h1a7 7 0 0 1 7-7h1V5.73c-.6-.34-1-.99-1-1.73a2 2 0 0 1 2-2z'/></svg>",
		'webhook'         => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polyline points='22 12 18 12 15 21 9 3 6 12 2 12'/></svg>",
		'booking'         => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='3' y='4' width='18' height='18' rx='2'/><line x1='16' y1='2' x2='16' y2='6'/><line x1='8' y1='2' x2='8' y2='6'/><line x1='3' y1='10' x2='21' y2='10'/><polyline points='9 16 11 18 15 14'/></svg>",
		'jitsi'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='23 7 16 12 23 17 23 7'/><rect x='1' y='5' width='15' height='14' rx='2'/></svg>",
		'wpml'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='10'/><line x1='2' y1='12' x2='22' y2='12'/><path d='M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z'/></svg>",
		'loco'            => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='10'/><line x1='2' y1='12' x2='22' y2='12'/><path d='M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10'/></svg>",
		'content-manager' => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M4 19.5A2.5 2.5 0 0 1 6.5 17H20'/><path d='M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z'/></svg>",
		'video'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polygon points='23 7 16 12 23 17 23 7'/><rect x='1' y='5' width='15' height='14' rx='2'/></svg>",
		'media'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><rect x='2' y='2' width='20' height='20' rx='2.18'/><line x1='7' y1='2' x2='7' y2='22'/><line x1='17' y1='2' x2='17' y2='22'/><line x1='2' y1='12' x2='22' y2='12'/><line x1='2' y1='7' x2='7' y2='7'/><line x1='2' y1='17' x2='7' y2='17'/><line x1='17' y1='17' x2='22' y2='17'/><line x1='17' y1='7' x2='22' y2='7'/></svg>",
		'cache'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><polyline points='23 4 23 10 17 10'/><polyline points='1 20 1 14 7 14'/><path d='M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15'/></svg>",
		'theme'           => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='3'/><path d='M19.07 4.93l-1.41 1.41M5.34 17.66l-1.41 1.41M22 12h-2M4 12H2M19.07 19.07l-1.41-1.41M5.34 6.34 3.93 4.93M12 22v-2M12 4V2'/></svg>",
		'rtl'             => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='10'/><line x1='2' y1='12' x2='22' y2='12'/><path d='M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z'/></svg>",
		'currency'        => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><circle cx='12' cy='12' r='10'/><path d='M16 8h-6a2 2 0 0 0 0 4h4a2 2 0 0 1 0 4H8'/><line x1='12' y1='6' x2='12' y2='8'/><line x1='12' y1='16' x2='12' y2='18'/></svg>",
		'refund'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M3 12a9 9 0 1 0 3-6.7'/><polyline points='3 4 3 10 9 10'/><path d='M12 8v5l3 2'/></svg>",

		'success'         => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M22 11.08V12a10 10 0 1 1-5.93-9.14'/><polyline points='22 4 12 14.01 9 11.01'/></svg>",

		// Physical Institute icons
		'institute'       => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z'/><polyline points='9 22 9 12 15 12 15 22'/></svg>",
		'branch'          => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z'/><circle cx='12' cy='10' r='3'/></svg>",
		'attendance'      => "<svg viewBox='0 0 24 24' fill='none' stroke='$c' stroke-width='1.8'><path d='M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2'/><circle cx='9' cy='7' r='4'/><polyline points='16 11 18 13 22 9'/></svg>",
	];

	$svg = $icons[ $icon ] ?? $icons['quiz'];
	return $svg; // Already safe — no user input touches these strings.
}
