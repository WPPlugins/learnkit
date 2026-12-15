<?php
/**
 * Media embed — the one place a stored media URL becomes player markup.
 *
 * parse() accepts only the providers the lesson editor offers (YouTube, Vimeo,
 * BunnyCDN Stream) and direct audio/video files. Provider URLs are matched by
 * exact host, path pattern and ID pattern, and the embed URL is rebuilt from the
 * ID: the user's string never reaches a src attribute. Everything else is
 * rejected with a WP_Error. output() / render() print the result: providers in a
 * sandboxed iframe, files in <video> / <audio>, never an iframe.
 *
 * @package LearnKit\Modules
 */

namespace LearnKit\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MediaEmbed {

	/** Exact hosts per provider. */
	const HOSTS = [
		'youtube' => [ 'youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com' ],
		'vimeo'   => [ 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com' ],
		'bunny'   => [ 'iframe.mediadelivery.net', 'player.mediadelivery.net', 'video.bunnycdn.com' ],
	];

	/** Direct file extensions and the element they play in. */
	const FILE_KINDS = [
		'mp4'  => 'video',
		'webm' => 'video',
		'ogv'  => 'video',
		'm4v'  => 'video',
		'mp3'  => 'audio',
		'ogg'  => 'audio',
		'wav'  => 'audio',
		'm4a'  => 'audio',
	];

	/** Never allowed in a media URL: anything outside printable ASCII, backslash, quotes, angle brackets, backtick. */
	const BAD_CHARS = '/[^\x21-\x7e]|[\\\\"\'<>`]/';

	const IFRAME_SANDBOX ='allow-scripts allow-same-origin allow-presentation allow-popups allow-popups-to-escape-sandbox';
	const IFRAME_ALLOW   = 'accelerometer; autoplay; encrypted-media; picture-in-picture; fullscreen';
	const IFRAME_REFERER = 'strict-origin-when-cross-origin';

	/** Lesson and course meta keys that hold a media URL. */
	const LESSON_URL_KEYS = [ 'video_url', 'audio_url', 'iframe_url' ];
	const COURSE_URL_KEYS = [ 'intro_url', 'trailer_url' ];

	/**
	 * Message shown when a URL is refused.
	 */
	public static function error_message(): string {
		return __( 'Unsupported video URL. Use YouTube, Vimeo, BunnyCDN or a direct .mp4/.webm/.mp3 link.', 'learnkit' );
	}

	/**
	 * Hint shown under media URL fields.
	 */
	public static function hint(): string {
		return __( 'Supported: YouTube, Vimeo, BunnyCDN Stream, or a direct .mp4, .webm, .ogv, .m4v, .mp3, .ogg, .wav or .m4a file link.', 'learnkit' );
	}

	/**
	 * Message students see when stored media does not validate.
	 */
	public static function unavailable_message(): string {
		return __( 'This lesson media is unavailable.', 'learnkit' );
	}

	/**
	 * Parse a media URL (or a pasted provider <iframe> embed code).
	 *
	 * @param mixed $input URL or embed code.
	 * @return array|\WP_Error {provider, id, kind: iframe|video|audio, embed_url, start}
	 */
	public static function parse( $input ) {
		if ( ! is_string( $input ) ) {
			return self::refuse();
		}
		$url = trim( $input, " " );
		if ( '' === $url ) {
			return new \WP_Error( 'learnkit_media_empty', self::error_message() );
		}

		// Pasted embed code: a single provider <iframe>. Only its src is used, and it is parsed like any URL.
		if ( 0 === stripos( $url, '<iframe' ) ) {
			if ( ! preg_match( '/^<iframe\b[^>]*?\ssrc\s*=\s*(["\'])([^"\'<>]*)\1[^>]*>\s*(?:<\/iframe>)?$/i', $url, $m ) ) {
				return self::refuse();
			}
			$url = html_entity_decode( $m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}

		// Printable ASCII only: no whitespace, control characters, backslashes or non-ASCII look-alikes.
		if ( strlen( $url ) > 2048 || preg_match( self::BAD_CHARS, $url ) ) {
			return self::refuse();
		}

		// Lower-case http(s) scheme, an authority, then path / query / fragment.
		if ( ! preg_match( '#^(https?)://([^/?\#]*)([^?\#]*)(?:\?([^\#]*))?(?:\#(.*))?$#', $url, $m ) ) {
			return self::refuse();
		}
		$scheme = $m[1];
		$host   = $m[2];
		$path   = '' === $m[3] ? '/' : $m[3];
		$query  = $m[4] ?? '';

		// An explicit port is accepted only when the whole authority is this site's own (a site served on a port
		// links its own uploads with that port); it then serves direct files only, never a provider embed.
		$port = '';
		if ( false !== strpos( $host, ':' ) && '' !== self::site_authority() && $host === self::site_authority() ) {
			[ $host, $port ] = explode( ':', $host, 2 );
		}

		// A plain lower-case DNS name: rejects userinfo (@), ports (:), IP-literal brackets, %-escapes, upper case and a trailing dot.
		if ( ! preg_match( '/^(?=.{1,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $host ) ) {
			return self::refuse();
		}
		if ( false !== strpos( $path, '//' ) || preg_match( '#(^|/)\.\.?(/|$)#', $path ) ) {
			return self::refuse();
		}

		$params = [];
		if ( '' !== $query ) {
			if ( ! preg_match( '/^[A-Za-z0-9._~%=&+-]*$/', $query ) ) {
				return self::refuse();
			}
			parse_str( $query, $params );
		}

		foreach ( self::HOSTS as $provider => $hosts ) {
			if ( '' === $port && in_array( $host, $hosts, true ) ) {
				$method = 'parse_' . $provider;
				return self::$method( $host, $path, $params );
			}
		}

		return self::parse_file( $scheme, '' === $port ? $host : $host . ':' . $port, $path, $query );
	}

	/**
	 * Whether a value is a usable media URL.
	 *
	 * @param mixed $input URL.
	 */
	public static function is_valid( $input ): bool {
		return ! is_wp_error( self::parse( $input ) );
	}

	/**
	 * Validate a submitted media URL: '' (cleared) and valid URLs pass, anything else is a WP_Error.
	 *
	 * @param mixed $input Submitted value.
	 * @return string|\WP_Error The value to store.
	 */
	public static function validate_input( $input ) {
		$value = is_string( $input ) ? trim( $input, " " ) : '';
		if ( '' === $value ) {
			return '';
		}
		$media = self::parse( $value );
		if ( is_wp_error( $media ) ) {
			return new \WP_Error( 'learnkit_media_unsupported', self::error_message(), [ 'status' => 400 ] );
		}
		// Embed code is stored as the canonical URL; plain URLs as typed (sanitized).
		if ( 0 === stripos( $value, '<iframe' ) ) {
			return $media['embed_url'];
		}
		$clean = esc_url_raw( $value, [ 'http', 'https' ] );
		return self::is_valid( $clean ) ? $clean : $media['embed_url'];
	}

	/**
	 * Meta sanitize callback: a valid media URL, or '' for anything else.
	 *
	 * @param mixed $value Meta value.
	 */
	public static function sanitize_meta( $value ): string {
		$clean = self::validate_input( $value );
		// PDF lessons keep their (uploaded) PDF in the same field.
		return is_wp_error( $clean ) ? self::local_pdf_url( $value ) : $clean;
	}

	/**
	 * Validate a submitted lesson URL for a lesson type: PDF lessons take an uploaded PDF, the rest a media URL.
	 *
	 * @param mixed  $input Submitted value.
	 * @param string $type  Lesson type.
	 * @return string|\WP_Error The value to store.
	 */
	public static function validate_lesson_url( $input, string $type ) {
		if ( 'pdf' !== $type ) {
			return self::validate_input( $input );
		}
		$value = is_string( $input ) ? trim( $input, ' ' ) : '';
		if ( '' === $value ) {
			return '';
		}
		$pdf = self::local_pdf_url( $value );
		return '' === $pdf ? new \WP_Error( 'learnkit_media_unsupported', self::pdf_error_message(), [ 'status' => 400 ] ) : $pdf;
	}

	/**
	 * Message shown when a PDF URL is refused.
	 */
	public static function pdf_error_message(): string {
		return __( 'Unsupported PDF link. Choose a PDF from the Media Library.', 'learnkit' );
	}

	/**
	 * Meta sanitize callback for PDF lessons: an uploaded PDF URL, or ''.
	 *
	 * @param mixed $value Meta value.
	 */
	public static function sanitize_pdf_meta( $value ): string {
		return self::local_pdf_url( $value );
	}

	/**
	 * Media status of a lesson's stored URL: 'none', 'ok' or 'invalid'.
	 *
	 * @param int $lesson_id Lesson ID.
	 */
	public static function lesson_media_status( int $lesson_id ): string {
		$url = (string) get_post_meta( $lesson_id, '_learnkit_video_url', true );
		if ( '' === trim( $url, ' ' ) ) {
			return 'none';
		}
		$type = (string) get_post_meta( $lesson_id, '_learnkit_type', true );
		return ! is_wp_error( self::validate_lesson_url( $url, $type ) ) ? 'ok' : 'invalid';
	}

	/**
	 * Output a parsed media item. Every attribute is escaped here, at output.
	 *
	 * @param array $media parse() result.
	 * @param array $args  id, class, title, start (seconds), jsapi (bool), autoplay (bool), data (data-* => value).
	 */
	public static function output( array $media, array $args = [] ): void {
		$kind  = $media['kind'] ?? '';
		$start = max( 0, (int) ( $args['start'] ?? ( $media['start'] ?? 0 ) ) );
		$attrs = [];
		foreach ( [ 'id', 'class' ] as $name ) {
			if ( ! empty( $args[ $name ] ) ) {
				$attrs[ $name ] = (string) $args[ $name ];
			}
		}
		foreach ( (array) ( $args['data'] ?? [] ) as $name => $value ) {
			if ( preg_match( '/^data-[a-z0-9-]+$/', (string) $name ) ) {
				$attrs[ $name ] = (string) $value;
			}
		}

		if ( 'iframe' === $kind ) {
			$src = self::player_url( $media, $start, ! empty( $args['jsapi'] ), ! empty( $args['autoplay'] ) );
			if ( '' === $src ) {
				return;
			}
			$attrs = [
				'src'            => $src,
				'title'          => (string) ( $args['title'] ?? __( 'Lesson video', 'learnkit' ) ),
				'sandbox'        => self::IFRAME_SANDBOX,
				'allow'          => self::IFRAME_ALLOW,
				'allowfullscreen' => '',
				'loading'        => 'lazy',
				'referrerpolicy' => self::IFRAME_REFERER,
			] + $attrs;
			echo '<iframe';
			self::output_attrs( $attrs );
			echo '></iframe>';
			return;
		}

		if ( 'video' === $kind || 'audio' === $kind ) {
			$attrs = [ 'src' => $media['embed_url'] ] + $attrs + [ 'controls' => '', 'preload' => 'metadata' ];
			if ( 'video' === $kind ) {
				$attrs['playsinline'] = '';
				if ( ! empty( $args['autoplay'] ) ) {
					$attrs['autoplay'] = '';
					$attrs['muted']    = '';
				}
				echo '<video';
				self::output_attrs( $attrs );
				echo '>' . esc_html__( 'Your browser does not support the video tag.', 'learnkit' ) . '</video>';
				return;
			}
			echo '<audio';
			self::output_attrs( $attrs );
			echo '></audio>';
		}
	}

	/**
	 * output() into a string (for REST/JSON responses and shortcode returns).
	 *
	 * @param array $media parse() result.
	 * @param array $args  See output().
	 */
	public static function render( array $media, array $args = [] ): string {
		ob_start();
		self::output( $media, $args );
		return (string) ob_get_clean();
	}

	/**
	 * Parse and output a stored URL, or the neutral "unavailable" notice when it does not validate.
	 *
	 * @param string $url  Stored URL.
	 * @param array  $args See output().
	 * @return bool Whether media was printed.
	 */
	public static function output_url( $url, array $args = [] ): bool {
		$media = self::parse( $url );
		if ( is_wp_error( $media ) ) {
			self::output_unavailable();
			return false;
		}
		self::output( $media, $args );
		return true;
	}

	/**
	 * The neutral notice for media that cannot be shown.
	 */
	public static function output_unavailable(): void {
		echo '<p class="lk-media-unavailable">' . esc_html( self::unavailable_message() ) . '</p>';
	}

	/**
	 * A PDF on this site's uploads URL (the only documents a PDF lesson may show).
	 *
	 * @param mixed $input URL.
	 * @return string The URL, or '' when it is not an uploaded PDF.
	 */
	public static function local_pdf_url( $input ): string {
		$url = is_string( $input ) ? trim( $input, " " ) : '';
		if ( '' === $url || preg_match( self::BAD_CHARS, $url ) ) {
			return '';
		}
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( set_url_scheme( $uploads['baseurl'] ) );
		$url     = set_url_scheme( $url );
		if ( 0 !== strpos( $url, $base ) ) {
			return '';
		}
		$rest = substr( $url, strlen( $base ) );
		if ( ! preg_match( '#^(?:[A-Za-z0-9._~%-]+/)*[A-Za-z0-9._~%-]+\.pdf$#i', $rest ) || preg_match( '#(^|/)\.\.?(/|$)#', $rest ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * Output an uploaded PDF (an <object> of type application/pdf with a download link fallback).
	 *
	 * @param string $url Stored URL.
	 * @return bool Whether the PDF was printed.
	 */
	public static function output_pdf( $url ): bool {
		$pdf = self::local_pdf_url( $url );
		if ( '' === $pdf ) {
			self::output_unavailable();
			return false;
		}
		echo '<object class="lk-player__pdf-embed" type="application/pdf" data="' . esc_url( $pdf ) . '">';
		echo '<a href="' . esc_url( $pdf ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open the PDF', 'learnkit' ) . '</a>';
		echo '</object>';
		return true;
	}

	/**
	 * Output an iframe for a URL the plugin built itself on this site's uploads URL (a SCORM package entry point).
	 *
	 * @param string $url  Package URL.
	 * @param array  $args id, class, title.
	 * @return bool Whether the iframe was printed.
	 */
	public static function output_local_package( $url, array $args = [] ): bool {
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( set_url_scheme( $uploads['baseurl'] ) );
		$url     = set_url_scheme( (string) $url );
		$rest    = 0 === strpos( $url, $base ) ? substr( $url, strlen( $base ) ) : '';
		if ( '' === $rest || preg_match( self::BAD_CHARS, $rest ) || preg_match( '#(^|/)\.\.?(/|$)#', $rest ) || ! preg_match( '#^[A-Za-z0-9._~%/-]+\.html?(\?[A-Za-z0-9._~%=&+-]*)?$#i', $rest ) ) {
			self::output_unavailable();
			return false;
		}
		$attrs = [
			'src'             => $url,
			'title'           => (string) ( $args['title'] ?? __( 'Course package', 'learnkit' ) ),
			'sandbox'         => self::IFRAME_SANDBOX . ' allow-forms',
			'allow'           => self::IFRAME_ALLOW,
			'allowfullscreen' => '',
			'referrerpolicy'  => self::IFRAME_REFERER,
		];
		foreach ( [ 'id', 'class' ] as $name ) {
			if ( ! empty( $args[ $name ] ) ) {
				$attrs[ $name ] = (string) $args[ $name ];
			}
		}
		// Fixed sizing set by the caller (plain declarations only).
		if ( ! empty( $args['style'] ) && preg_match( '/^(?:[a-z-]+:[a-z0-9.%# -]+;)+$/i', (string) $args['style'] ) ) {
			$attrs['style'] = (string) $args['style'];
		}
		echo '<iframe';
		self::output_attrs( $attrs );
		echo '></iframe>';
		return true;
	}

	// ── Providers ─────────────────────────────────────────────────────────

	/**
	 * @param string $host   Host.
	 * @param string $path   Path.
	 * @param array  $params Query parameters.
	 * @return array|\WP_Error
	 */
	private static function parse_youtube( $host, $path, array $params ) {
		$id = '';
		if ( 'youtu.be' === $host ) {
			if ( preg_match( '#^/([A-Za-z0-9_-]{11})/?$#', $path, $m ) ) {
				$id = $m[1];
			}
		} elseif ( false !== strpos( $host, 'youtube-nocookie.com' ) ) {
			if ( preg_match( '#^/embed/([A-Za-z0-9_-]{11})/?$#', $path, $m ) ) {
				$id = $m[1];
			}
		} elseif ( preg_match( '#^/watch/?$#', $path ) ) {
			$v  = $params['v'] ?? '';
			$id = ( is_string( $v ) && preg_match( '/^[A-Za-z0-9_-]{11}$/', $v ) ) ? $v : '';
		} elseif ( preg_match( '#^/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{11})/?$#', $path, $m ) ) {
			$id = $m[1];
		}
		if ( '' === $id ) {
			return self::refuse();
		}
		return [
			'provider'  => 'youtube',
			'id'        => $id,
			'kind'      => 'iframe',
			'embed_url' => 'https://www.youtube-nocookie.com/embed/' . $id,
			'start'     => self::start_seconds( $params['start'] ?? ( $params['t'] ?? '' ) ),
		];
	}

	/**
	 * @param string $host   Host.
	 * @param string $path   Path.
	 * @param array  $params Query parameters.
	 * @return array|\WP_Error
	 */
	private static function parse_vimeo( $host, $path, array $params ) {
		$pattern = 'player.vimeo.com' === $host ? '#^/video/(\d{1,12})/?$#' : '#^/(\d{1,12})(?:/([0-9a-f]{6,20}))?/?$#';
		if ( ! preg_match( $pattern, $path, $m ) ) {
			return self::refuse();
		}
		$hash = $m[2] ?? '';
		if ( '' === $hash && isset( $params['h'] ) ) {
			if ( ! is_string( $params['h'] ) || ! preg_match( '/^[0-9a-f]{6,20}$/', $params['h'] ) ) {
				return self::refuse();
			}
			$hash = $params['h'];
		}
		return [
			'provider'  => 'vimeo',
			'id'        => $m[1],
			'hash'      => $hash,
			'kind'      => 'iframe',
			'embed_url' => 'https://player.vimeo.com/video/' . $m[1] . ( '' !== $hash ? '?h=' . $hash : '' ),
			'start'     => 0,
		];
	}

	/**
	 * BunnyCDN Stream: /embed|play/{library id}/{video GUID}.
	 *
	 * @param string $host   Host.
	 * @param string $path   Path.
	 * @param array  $params Query parameters.
	 * @return array|\WP_Error
	 */
	private static function parse_bunny( $host, $path, array $params ) {
		unset( $host, $params );
		if ( ! preg_match( '#^/(?:embed|play)/(\d{1,10})/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/?$#', $path, $m ) ) {
			return self::refuse();
		}
		return [
			'provider'  => 'bunny',
			'id'        => $m[1] . '/' . $m[2],
			'kind'      => 'iframe',
			'embed_url' => 'https://iframe.mediadelivery.net/embed/' . $m[1] . '/' . $m[2],
			'start'     => 0,
		];
	}

	/**
	 * A direct audio/video file on any host: rebuilt from scheme, host, path and a plain query.
	 *
	 * @return array|\WP_Error
	 */
	private static function parse_file( $scheme, $host, $path, $query ) {
		if ( ! preg_match( '#^(?:/[A-Za-z0-9._~%+-]+)+$#', $path ) || ! preg_match( '/\.([A-Za-z0-9]{2,4})$/', $path, $m ) ) {
			return self::refuse();
		}
		$ext = strtolower( $m[1] );
		if ( ! isset( self::FILE_KINDS[ $ext ] ) ) {
			return self::refuse();
		}
		return [
			'provider'  => 'file',
			'id'        => '',
			'kind'      => self::FILE_KINDS[ $ext ],
			'embed_url' => $scheme . '://' . $host . $path . ( '' !== $query ? '?' . $query : '' ),
			'start'     => 0,
		];
	}

	// ── Internals ─────────────────────────────────────────────────────────

	/**
	 * This site's "host:port" when its home URL carries an explicit port, else ''.
	 */
	private static function site_authority(): string {
		$home = wp_parse_url( home_url() );
		return ( ! empty( $home['host'] ) && ! empty( $home['port'] ) ) ? strtolower( $home['host'] ) . ':' . (int) $home['port'] : '';
	}

	/**
	 * The iframe src: the canonical embed URL plus the few player parameters the plugin sets itself.
	 */
	private static function player_url( array $media, int $start, bool $jsapi, bool $autoplay ): string {
		$base = (string) ( $media['embed_url'] ?? '' );
		switch ( $media['provider'] ?? '' ) {
			case 'youtube':
				$q = [ 'rel' => 0 ];
				if ( $start ) {
					$q['start'] = $start;
				}
				if ( $jsapi ) {
					$q['enablejsapi'] = 1;
				}
				if ( $autoplay ) {
					$q['autoplay'] = 1;
				}
				return add_query_arg( $q, $base );
			case 'vimeo':
				return ( $autoplay ? add_query_arg( 'autoplay', 1, $base ) : $base ) . ( $start ? '#t=' . $start . 's' : '' );
			case 'bunny':
				return add_query_arg( [ 'autoplay' => $autoplay ? 'true' : 'false', 'preload' => 'false' ], $base );
		}
		return '';
	}

	/**
	 * Output attributes, each escaped for its context.
	 *
	 * @param array $attrs name => value ('' prints a boolean attribute).
	 */
	private static function output_attrs( array $attrs ): void {
		foreach ( $attrs as $name => $value ) {
			if ( ! preg_match( '/^[a-z][a-z0-9-]*$/', (string) $name ) ) {
				continue;
			}
			if ( '' === $value && in_array( $name, [ 'allowfullscreen', 'controls', 'playsinline', 'autoplay', 'muted' ], true ) ) {
				echo ' ' . esc_attr( $name );
				continue;
			}
			echo ' ' . esc_attr( $name ) . '="' . ( 'src' === $name ? esc_url( $value ) : esc_attr( $value ) ) . '"';
		}
	}

	/**
	 * Seconds from "90", "90s" or "1m30s"; 0 for anything else.
	 *
	 * @param mixed $value Start value.
	 */
	private static function start_seconds( $value ): int {
		if ( ! is_string( $value ) || ! preg_match( '/^(?:(\d{1,3})h)?(?:(\d{1,4})m)?(?:(\d{1,6})s?)?$/', $value, $m ) ) {
			return 0;
		}
		return min( 86400, (int) ( $m[1] ?? 0 ) * 3600 + (int) ( $m[2] ?? 0 ) * 60 + (int) ( $m[3] ?? 0 ) );
	}

	private static function refuse(): \WP_Error {
		return new \WP_Error( 'learnkit_media_unsupported', self::error_message() );
	}
}
