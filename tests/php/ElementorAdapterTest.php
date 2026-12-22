<?php
/**
 * Tests for the Elementor adapter.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Blocking\ElementorAdapter;
use Graphek\CookieConsent\Blocking\PageBlocker;
use Graphek\CookieConsent\Blocking\Rules;
use WP_UnitTestCase;

final class ElementorAdapterTest extends WP_UnitTestCase {

	private const RULES = array(
		array(
			'category' => 'external',
			'service'  => 'youtube',
			'hosts'    => array( 'youtube.com/embed/', 'youtube-nocookie.com/embed/', 'www.youtube.com/iframe_api' ),
		),
	);

	private function process( string $html ): string {
		return ( new PageBlocker( self::RULES ) )->process( $html );
	}

	/**
	 * Attributes of the first tag.
	 *
	 * @return array<string, string|true|null>
	 */
	private function attributes( string $html ): array {
		$processor = new \WP_HTML_Tag_Processor( $html );
		$processor->next_tag();

		$attributes = array();
		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
			$attributes[ $name ] = $processor->get_attribute( $name );
		}

		return $attributes;
	}

	private function video_widget( array $settings ): string {
		return '<div class="elementor-widget-video" data-widget_type="video.default" data-settings="' . esc_attr( wp_json_encode( $settings ) ) . '"><div class="elementor-wrapper"><div class="elementor-video"></div></div></div>';
	}

	public function test_youtube_video_widget_is_marked(): void {
		$attributes = $this->attributes(
			$this->process(
				$this->video_widget(
					array(
						'video_type'  => 'youtube',
						'youtube_url' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
					)
				)
			)
		);

		$this->assertSame( 'elementor-video', $attributes['data-graphek-cc-placeholder'] );
		$this->assertSame( 'external', $attributes['data-graphek-cc-category'] );
		$this->assertSame( 'youtube', $attributes['data-graphek-cc-service'] );
		// Settings stay intact; Elementor's handler still reads them.
		$this->assertStringContainsString( 'youtube_url', (string) $attributes['data-settings'] );
	}

	public function test_video_widget_is_left_alone_when_not_youtube_or_in_lightbox_mode(): void {
		$cases = array(
			$this->video_widget(
				array(
					'video_type' => 'vimeo',
					'vimeo_url'  => 'https://vimeo.com/1',
				)
			),
			$this->video_widget(
				array(
					'video_type'  => 'youtube',
					'youtube_url' => 'https://www.youtube.com/watch?v=abc',
					'lightbox'    => 'yes',
				)
			),
			$this->video_widget(
				array(
					'video_type'  => 'youtube',
					'youtube_url' => 'https://example.org/no-video',
				)
			),
		);

		foreach ( $cases as $html ) {
			$this->assertStringNotContainsString( 'data-graphek-cc-placeholder', $this->process( $html ) );
		}
	}

	public function test_widget_is_not_marked_without_a_youtube_rule(): void {
		$html = $this->video_widget(
			array(
				'video_type'  => 'youtube',
				'youtube_url' => 'https://youtu.be/abc',
			)
		);

		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'hosts'    => array( 'stats.example.com' ),
				),
			)
		);

		$this->assertStringNotContainsString( 'data-graphek-cc', $blocker->process( $html ) );
	}

	public function test_lightbox_overlay_attributes_are_stashed(): void {
		$options = array(
			'type'      => 'video',
			'videoType' => 'youtube',
			'url'       => 'https://www.youtube.com/embed/abc?feature=oembed',
		);
		$hash    = '#' . rawurlencode( 'elementor-action:action=lightbox&settings=' . base64_encode( wp_json_encode( $options ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Builds Elementor's link format.
		$html    = '<div class="elementor-custom-embed-image-overlay" data-elementor-open-lightbox="yes" data-elementor-lightbox="' . esc_attr( wp_json_encode( $options ) ) . '" data-e-action-hash="' . esc_attr( $hash ) . '"></div>';

		$attributes = $this->attributes( $this->process( $html ) );

		$this->assertArrayNotHasKey( 'data-elementor-lightbox', $attributes );
		$this->assertArrayNotHasKey( 'data-elementor-open-lightbox', $attributes );
		$this->assertArrayNotHasKey( 'data-e-action-hash', $attributes );
		$this->assertSame( wp_json_encode( $options ), $attributes['data-graphek-cc-data-elementor-lightbox'] );
		$this->assertSame( 'yes', $attributes['data-graphek-cc-data-elementor-open-lightbox'] );
		$this->assertSame( $hash, $attributes['data-graphek-cc-data-e-action-hash'] );
		$this->assertSame( 'data-elementor-lightbox data-elementor-open-lightbox data-e-action-hash', $attributes['data-graphek-cc-gate'] );
		$this->assertSame( 'youtube', $attributes['data-graphek-cc-service'] );
	}

	public function test_media_carousel_and_action_links_are_gated(): void {
		$carousel = $this->attributes( $this->process( '<a href="https://www.youtube.com/watch?v=abc" data-elementor-open-lightbox="yes" data-elementor-lightbox-video="https://www.youtube.com/embed/abc"></a>' ) );

		$this->assertSame( 'data-elementor-lightbox-video data-elementor-open-lightbox', $carousel['data-graphek-cc-gate'] );
		$this->assertSame( 'https://www.youtube.com/watch?v=abc', $carousel['href'] );

		// Base64 with "+" and "/" must survive the parsing.
		$options = array(
			'type' => 'video',
			'url'  => 'https://www.youtube.com/embed/abc?x=>>>???',
		);
		$hash    = '#' . rawurlencode( 'elementor-action:action=lightbox&settings=' . base64_encode( wp_json_encode( $options ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Builds Elementor's link format.
		$link    = $this->attributes( $this->process( '<a class="button" href="' . esc_attr( $hash ) . '">Play</a>' ) );

		$this->assertMatchesRegularExpression( '/[+\/]/', base64_encode( wp_json_encode( $options ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Test precondition.
		$this->assertSame( '#', $link['href'] );
		$this->assertSame( $hash, $link['data-graphek-cc-href'] );
		$this->assertSame( 'href', $link['data-graphek-cc-gate'] );
	}

	public function test_lightboxes_of_other_content_stay_untouched(): void {
		$cases = array(
			'<a href="/image.jpg" data-elementor-open-lightbox="yes" data-elementor-lightbox-slideshow="1"></a>',
			'<div data-elementor-open-lightbox="yes" data-elementor-lightbox="' . esc_attr(
				wp_json_encode(
					array(
						'type' => 'image',
						'url'  => 'https://www.youtube.com/embed/abc',
					)
				)
			) . '"></div>',
			'<div data-elementor-lightbox="' . esc_attr(
				wp_json_encode(
					array(
						'type' => 'video',
						'url'  => 'https://example.org/video.mp4',
					)
				)
			) . '"></div>',
			'<div data-graphek-cc-ignore data-elementor-lightbox-video="https://www.youtube.com/embed/abc"></div>',
		);

		foreach ( $cases as $html ) {
			$this->assertSame( $html, $this->process( $html ) );
		}
	}

	public function test_api_rule_prefers_the_api_script_then_the_players(): void {
		$rules = new Rules(
			array(
				array(
					'category' => 'marketing',
					'service'  => 'vimeo-pro',
					'hosts'    => array( 'player.vimeo.com/video/' ),
				),
			)
		);

		$this->assertSame( 'vimeo-pro', ElementorAdapter::api_rule( $rules, 'vimeo' )['service'] );
		$this->assertNull( ElementorAdapter::api_rule( $rules, 'youtube' ) );
		$this->assertNull( ElementorAdapter::api_rule( $rules, 'unknown' ) );
	}
}
