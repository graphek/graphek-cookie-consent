<?php
/**
 * Blocking for Elementor widgets that create embeds in JavaScript.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Marks Elementor markup whose embeds are created by JavaScript, so the frontend can block
 * them (src/frontend/elementor.js).
 *
 * Verified against Elementor 3.x sources:
 *
 * - Video widget with YouTube: the server renders an empty div.elementor-video; the handler
 *   loads the YouTube IFrame API and creates the player. The widget wrapper is marked with
 *   data-graphek-cc-placeholder, the frontend shows a placeholder in it and holds back the
 *   API until consent.
 * - Lightbox videos (video widget, Pro media carousel, action links): the lightbox creates the
 *   iframe on click from data attributes. These attributes are stashed as
 *   data-graphek-cc-<attribute> (listed in data-graphek-cc-gate), so Elementor does not
 *   react to the click until the frontend restores them after consent.
 *
 * Background videos need no markup changes: they only use the video APIs, which the frontend
 * holds back.
 */
final class ElementorAdapter {

	/**
	 * Attributes that make Elementor open a video lightbox. Sources: Elementor
	 * includes/widgets/video.php (image overlay), Pro modules/carousel/widgets/media-carousel.php,
	 * assets/js/frontend.js (LightboxManager::isLightboxLink, UrlActions).
	 */
	private const LIGHTBOX_ATTRIBUTES = array(
		'data-elementor-lightbox',
		'data-elementor-lightbox-video',
		'data-elementor-open-lightbox',
		'data-e-action-hash',
	);

	/**
	 * URLs that identify the services of Elementor's video APIs: the API script as returned
	 * by getApiURL() of Elementor's YoutubeLoader / VimeoLoader (assets/js/frontend.js), then
	 * the players the API creates. The first matching rule applies.
	 */
	private const API_URLS = array(
		'youtube' => array(
			'https://www.youtube.com/iframe_api',
			'https://www.youtube.com/embed/',
			'https://www.youtube-nocookie.com/embed/',
		),
		'vimeo'   => array(
			'https://player.vimeo.com/api/player.js',
			'https://player.vimeo.com/video/',
		),
	);

	/**
	 * YouTube video ID in a URL, the expression of Elementor's YoutubeLoader::getURLRegex().
	 */
	private const YOUTUBE_ID = '~^(?:https?://)?(?:www\.)?(?:m\.)?(?:youtu\.be/|youtube\.com/(?:(?:watch)?\?(?:.*&)?vi?=|(?:embed|v|vi|user|shorts)/))([^?&"\'>]+)~';

	/**
	 * Constructor.
	 *
	 * @param Rules $rules Blocking rules.
	 */
	public function __construct( private readonly Rules $rules ) {}

	/**
	 * Rule of an Elementor video API ("youtube" or "vimeo"), or null if it is not blocked.
	 *
	 * The frontend holds back the API with this rule, and the video widget placeholder uses
	 * it too, so both always agree.
	 *
	 * @param Rules  $rules Rules.
	 * @param string $api   API name.
	 * @return array{category: string, service: string}|null
	 */
	public static function api_rule( Rules $rules, string $api ): ?array {
		foreach ( self::API_URLS[ $api ] ?? array() as $url ) {
			$rule = $rules->match_url( $url );

			if ( null !== $rule ) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * Marks the current tag if it belongs to an Elementor embed that needs consent.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on a tag.
	 */
	public function block( WP_HTML_Tag_Processor $processor ): void {
		if ( null !== $processor->get_attribute( 'data-graphek-cc-ignore' ) ) {
			return;
		}

		if ( 'video.default' === $processor->get_attribute( 'data-widget_type' ) ) {
			$this->block_video_widget( $processor );
		}

		$this->block_lightbox( $processor );
	}

	/**
	 * Video widget playing YouTube inline.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor positioned on the widget wrapper.
	 */
	private function block_video_widget( WP_HTML_Tag_Processor $processor ): void {
		$settings = self::json( $processor->get_attribute( 'data-settings' ) );

		if ( 'youtube' !== ( $settings['video_type'] ?? '' ) || ! empty( $settings['lightbox'] ) ) {
			return;
		}

		$url = is_string( $settings['youtube_url'] ?? null ) ? $settings['youtube_url'] : '';

		// Elementor creates no player without a video ID.
		if ( 1 !== preg_match( self::YOUTUBE_ID, $url ) ) {
			return;
		}

		$rule = self::api_rule( $this->rules, 'youtube' );

		if ( null !== $rule ) {
			$processor->set_attribute( 'data-graphek-cc-placeholder', 'elementor-video' );
			self::set_target( $processor, $rule );
		}
	}

	/**
	 * Elements that open a video in Elementor's lightbox.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 */
	private function block_lightbox( WP_HTML_Tag_Processor $processor ): void {
		$url = $this->lightbox_url( $processor );

		if ( '' === $url ) {
			return;
		}

		$rule = $this->rules->match_url( $url );

		if ( null === $rule ) {
			return;
		}

		$stashed = array();

		foreach ( self::LIGHTBOX_ATTRIBUTES as $attribute ) {
			$value = $processor->get_attribute( $attribute );

			if ( is_string( $value ) ) {
				$processor->remove_attribute( $attribute );
				$processor->set_attribute( EmbedBlocker::STASH_PREFIX . $attribute, $value );
				$stashed[] = $attribute;
			}
		}

		// Action links carry the lightbox settings in href.
		$href = $processor->get_attribute( 'href' );

		if ( is_string( $href ) && self::is_action_link( $href ) ) {
			$processor->set_attribute( 'href', '#' );
			$processor->set_attribute( EmbedBlocker::STASH_PREFIX . 'href', $href );
			$stashed[] = 'href';
		}

		$processor->set_attribute( 'data-graphek-cc-gate', implode( ' ', $stashed ) );
		self::set_target( $processor, $rule );
	}

	/**
	 * URL of the video the element opens in the lightbox, or "".
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor.
	 */
	private function lightbox_url( WP_HTML_Tag_Processor $processor ): string {
		$video = $processor->get_attribute( 'data-elementor-lightbox-video' );

		if ( is_string( $video ) && '' !== trim( $video ) ) {
			return trim( $video );
		}

		$options = self::json( $processor->get_attribute( 'data-elementor-lightbox' ) );

		if ( array() === $options ) {
			$href    = $processor->get_attribute( 'href' );
			$options = is_string( $href ) && self::is_action_link( $href ) ? self::action_settings( $href ) : array();
		}

		if ( 'video' !== ( $options['type'] ?? '' ) || ! is_string( $options['url'] ?? null ) ) {
			return '';
		}

		return trim( $options['url'] );
	}

	/**
	 * Whether a link runs an Elementor URL action ("#elementor-action:action=lightbox&…").
	 *
	 * @param string $href Link target.
	 */
	private static function is_action_link( string $href ): bool {
		$href = rawurldecode( $href );

		return str_starts_with( $href, '#elementor-action' ) && str_contains( $href, 'action=lightbox' );
	}

	/**
	 * Settings of an action link: base64 encoded JSON in the "settings" parameter (Elementor
	 * Frontend::create_action_hash()).
	 *
	 * @param string $href Link target.
	 * @return array<string, mixed>
	 */
	private static function action_settings( string $href ): array {
		// Not parse_str(): it would turn "+" of the base64 value into a space.
		if ( 1 !== preg_match( '/[:&]settings=([A-Za-z0-9+\/=]+)/', rawurldecode( $href ), $matches ) ) {
			return array();
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decodes Elementor's own link format to read the video URL.
		$json = base64_decode( $matches[1], true );

		return false === $json ? array() : self::json( $json );
	}

	/**
	 * Decodes a JSON object.
	 *
	 * @param mixed $json JSON string.
	 * @return array<string, mixed>
	 */
	private static function json( $json ): array {
		if ( ! is_string( $json ) || '' === $json ) {
			return array();
		}

		$data = json_decode( $json, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * Sets category and service on a marked element. Prefixed attributes avoid clashes with
	 * theme or plugin code that reads data-category/data-service on arbitrary elements.
	 *
	 * @param WP_HTML_Tag_Processor                    $processor Processor.
	 * @param array{category: string, service: string} $rule      Matching rule.
	 */
	private static function set_target( WP_HTML_Tag_Processor $processor, array $rule ): void {
		$processor->set_attribute( 'data-graphek-cc-category', $rule['category'] );

		if ( '' !== $rule['service'] ) {
			$processor->set_attribute( 'data-graphek-cc-service', $rule['service'] );
		}
	}
}
