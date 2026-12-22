<?php
/**
 * Tests for the embed (iframe) blocker and the stylesheet blocker.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Blocking\PageBlocker;
use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Services\Templates;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class EmbedBlockerTest extends WP_UnitTestCase {

	private function blocker(): PageBlocker {
		return new PageBlocker(
			array(
				array(
					'category' => 'external',
					'service'  => 'youtube',
					'hosts'    => array( 'youtube.com/embed/', 'youtube-nocookie.com/embed/' ),
				),
				array(
					'category' => 'external',
					'hosts'    => array( 'maps.google.com' ),
				),
			),
			'example.org'
		);
	}

	/**
	 * Attributes of the first iframe.
	 *
	 * @return array<string, string|true|null>
	 */
	private function iframe_attributes( string $html ): array {
		$processor = new \WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'IFRAME' );

		$attributes = array();
		foreach ( (array) $processor->get_attribute_names_with_prefix( '' ) as $name ) {
			$attributes[ $name ] = $processor->get_attribute( $name );
		}

		return $attributes;
	}

	public function test_matching_iframe_is_neutralized(): void {
		$html       = $this->blocker()->process( '<iframe class="video" width="560" height="315" src="https://www.youtube.com/embed/abc?feature=oembed&amp;x=1" allowfullscreen></iframe>' );
		$attributes = $this->iframe_attributes( $html );

		$this->assertArrayNotHasKey( 'src', $attributes );
		$this->assertSame( 'https://www.youtube.com/embed/abc?feature=oembed&x=1', $attributes['data-graphek-cc-src'] );
		$this->assertTrue( $attributes['data-graphek-cc-embed'] );
		$this->assertSame( 'external', $attributes['data-category'] );
		$this->assertSame( 'youtube', $attributes['data-service'] );
		// Everything else stays, so theme CSS keeps sizing the element.
		$this->assertSame( 'video', $attributes['class'] );
		$this->assertSame( '560', $attributes['width'] );
		$this->assertTrue( $attributes['allowfullscreen'] );
	}

	public function test_privacy_enhanced_and_protocol_relative_urls_match(): void {
		$this->assertStringContainsString( 'data-service="youtube"', $this->blocker()->process( '<iframe src="https://www.youtube-nocookie.com/embed/abc"></iframe>' ) );
		$this->assertStringContainsString( 'data-service="youtube"', $this->blocker()->process( '<iframe src="//www.youtube.com/embed/abc"></iframe>' ) );
	}

	public function test_rule_without_service_sets_only_category(): void {
		$attributes = $this->iframe_attributes( $this->blocker()->process( '<iframe loading="lazy" src="https://maps.google.com/maps?q=Berlin&amp;output=embed"></iframe>' ) );

		$this->assertSame( 'external', $attributes['data-category'] );
		$this->assertArrayNotHasKey( 'data-service', $attributes );
		$this->assertSame( 'lazy', $attributes['loading'] );
	}

	public function test_lazy_loader_attributes_are_stashed(): void {
		// Elementor (data-lazy-load) and WP Rocket (data-lazy-src with a placeholder src).
		$elementor = $this->iframe_attributes( $this->blocker()->process( '<iframe class="elementor-video-iframe" data-lazy-load="https://www.youtube.com/embed/abc"></iframe>' ) );
		$rocket    = $this->iframe_attributes( $this->blocker()->process( '<iframe src="about:blank" data-lazy-src="https://www.youtube.com/embed/abc"></iframe>' ) );

		$this->assertArrayNotHasKey( 'data-lazy-load', $elementor );
		$this->assertSame( 'https://www.youtube.com/embed/abc', $elementor['data-graphek-cc-data-lazy-load'] );
		$this->assertArrayNotHasKey( 'src', $rocket );
		$this->assertArrayNotHasKey( 'data-lazy-src', $rocket );
		$this->assertSame( 'about:blank', $rocket['data-graphek-cc-src'] );
		$this->assertSame( 'https://www.youtube.com/embed/abc', $rocket['data-graphek-cc-data-lazy-src'] );
	}

	public function test_other_iframes_stay_untouched(): void {
		$cases = array(
			'<iframe src="https://www.youtube.com/watch?v=abc"></iframe>',
			'<iframe src="https://player.vimeo.com/video/1"></iframe>',
			'<iframe src="/wp-embed/"></iframe>',
			'<iframe></iframe>',
			'<iframe data-graphek-cc-ignore src="https://www.youtube.com/embed/abc"></iframe>',
			'<iframe srcdoc="<p>x</p>" src="https://www.youtube.com/embed/abc"></iframe>',
		);

		foreach ( $cases as $html ) {
			$this->assertSame( $html, $this->blocker()->process( $html ) );
		}
	}

	public function test_category_set_by_the_site_owner_takes_precedence(): void {
		$matching = $this->iframe_attributes( $this->blocker()->process( '<iframe data-category="marketing" src="https://www.youtube.com/embed/abc"></iframe>' ) );
		$other    = $this->iframe_attributes( $this->blocker()->process( '<iframe data-category="marketing" data-service="promo" src="https://video.example.com/1"></iframe>' ) );

		$this->assertSame( 'marketing', $matching['data-category'] );
		$this->assertArrayNotHasKey( 'data-service', $matching );
		$this->assertSame( 'https://www.youtube.com/embed/abc', $matching['data-graphek-cc-src'] );
		// Blocked without a matching rule.
		$this->assertSame( 'promo', $other['data-service'] );
		$this->assertSame( 'https://video.example.com/1', $other['data-graphek-cc-src'] );
		$this->assertArrayNotHasKey( 'src', $other );
	}

	public function test_already_blocked_iframe_is_not_processed_twice(): void {
		$once = $this->blocker()->process( '<iframe src="https://www.youtube.com/embed/abc"></iframe>' );

		$this->assertSame( $once, $this->blocker()->process( $once ) );
	}

	public function test_iframes_in_templates_and_next_to_scripts_are_blocked(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'external',
					'service'  => 'youtube',
					'hosts'    => array( 'youtube.com/embed/', 'www.youtube.com/iframe_api' ),
				),
			)
		);
		$html    = $blocker->process( '<template><iframe src="https://www.youtube.com/embed/abc"></iframe></template><script src="https://www.youtube.com/iframe_api"></script>' );

		$this->assertStringNotContainsString( ' src="https://www.youtube.com/embed/abc"', $html );
		$this->assertStringContainsString( 'data-graphek-cc-src="https://www.youtube.com/embed/abc"', $html );
		$this->assertStringContainsString( 'type="text/plain"', $html );
	}

	/**
	 * Blocker with services made from templates, in the given order.
	 *
	 * @param array<int, string> $ids Template IDs.
	 */
	private function template_blocker( array $ids ): PageBlocker {
		remove_all_filters( 'graphek_cc_service_templates' );
		$services = array();

		foreach ( $ids as $id ) {
			$services[] = array_merge(
				Templates::get( $id ),
				array(
					'template' => $id,
					'enabled'  => true,
				)
			);
		}

		return new PageBlocker( Services::rules( ( new Settings() )->sanitize( array( 'services' => $services ) ) ), 'example.org' );
	}

	public function test_templates_recognize_the_code_of_their_provider(): void {
		// One service at a time and all together: no template may claim the code of another.
		$expected = array(
			'microsoft-advertising' => array( '<script src="https://bat.bing.com/bat.js"></script>', '<script>(function(w,d,t,r,u){})(window,document,"script","//bat.bing.com/bat.js","uetq");</script>' ),
			'etracker'              => array( '<script id="_etLoader" src="//code.etracker.com/code/e.js"></script>' ),
			'mouseflow'             => array( '<script src="//cdn.mouseflow.com/projects/abc.js"></script>', '<script>var mf=document.createElement("script");mf.src="//cdn.mouseflow.com/projects/abc.js";</script>' ),
			'brevo'                 => array( '<script src="https://cdn.brevo.com/js/sdk-loader.js" async></script>', '<script src="https://conversations-widget.brevo.com/brevo-conversations.js"></script>', '<iframe src="https://abc.sibforms.com/serve/x"></iframe>', '<script>window.Brevo.push(["init", {}]);</script>', '<script>j.src="https://conversations-widget.brevo.com/brevo-conversations.js";</script>' ),
			'mailchimp'             => array( '<script src="https://chimpstatic.com/mcjs-connected/js/users/a/b.js"></script>' ),
			'activecampaign'        => array( '<script src="https://diffuser-cdn.app-us1.com/diffuser/diffuser.js"></script>', '<script src="https://account.activehosted.com/f/embed.php?id=1"></script>' ),
			'facebook-embeds'       => array( '<iframe src="https://www.facebook.com/plugins/page.php?href=x"></iframe>', '<iframe src="https://www.facebook.com/v27.0/plugins/post.php?href=x"></iframe>', '<script src="https://connect.facebook.net/de_DE/sdk.js#xfbml=1&amp;version=v27.0"></script>', '<script>js.src = "https://connect.facebook.net/ru_RU/sdk.js#xfbml=1&version=v2.5";</script>', '<script>js.id = "facebook-jssdk";</script>' ),
			'meta-pixel'            => array( '<script src="https://connect.facebook.net/en_US/fbevents.js"></script>' ),
			'x-embeds'              => array( '<script async src="https://platform.twitter.com/widgets.js"></script>', '<script async src="https://platform.x.com/widgets.js"></script>' ),
			'tiktok-embeds'         => array( '<script async src="https://www.tiktok.com/embed.js"></script>', '<iframe src="https://www.tiktok.com/player/v1/123"></iframe>' ),
			'dailymotion'           => array( '<iframe src="https://geo.dailymotion.com/player.html?video=x"></iframe>', '<iframe src="https://www.dailymotion.com/embed/video/x"></iframe>' ),
			'wistia'                => array( '<script src="https://fast.wistia.com/assets/external/E-v1.js"></script>', '<iframe src="https://fast.wistia.net/embed/iframe/x"></iframe>' ),
			'issuu'                 => array( '<iframe src="https://e.issuu.com/embed.html?d=x&amp;u=y"></iframe>' ),
			'matterport'            => array( '<iframe src="https://my.matterport.com/show/?m=x"></iframe>' ),
			'google-calendar'       => array( '<iframe src="https://calendar.google.com/calendar/embed?src=x"></iframe>' ),
			'google-forms'          => array( '<iframe src="https://docs.google.com/forms/d/e/x/viewform?embedded=true"></iframe>' ),
			'trustpilot'            => array( '<script src="//widget.trustpilot.com/bootstrap/v5/tp.widget.bootstrap.min.js"></script>' ),
			'trusted-shops'         => array( '<script src="https://widgets.trustedshops.com/js/X.js"></script>', '<script src="https://integrations.etrusted.com/applications/widget.js/v2"></script>', '<script>_ts.src = "//widgets.trustedshops.com/js/X.js";</script>' ),
			'elfsight'              => array( '<script src="https://elfsightcdn.com/platform.js"></script>', '<script src="https://static.elfsight.com/platform/platform.js"></script>' ),
			'userlike'              => array( '<script src="https://userlike-cdn-widgets.s3-eu-west-1.amazonaws.com/x.js"></script>' ),
			'tawk-to'               => array( '<script>s1.src="https://embed.tawk.to/a/b";</script>' ),
			'intercom'              => array( '<script src="https://widget.intercom.io/widget/abc"></script>' ),
			'zendesk'               => array( '<script id="ze-snippet" src="https://static.zdassets.com/ekr/snippet.js?key=x"></script>' ),
		);
		$ids      = array_keys( Templates::all() );
		$all      = $this->template_blocker( $ids );
		$reversed = $this->template_blocker( array_reverse( $ids ) );

		foreach ( $expected as $id => $codes ) {
			$single = $this->template_blocker( array( $id ) );

			foreach ( $codes as $code ) {
				$this->assertStringContainsString( 'data-service="' . $id . '"', $single->process( $code ), $code );
				$this->assertStringContainsString( 'data-service="' . $id . '"', $all->process( $code ), $code );
				$this->assertStringContainsString( 'data-service="' . $id . '"', $reversed->process( $code ), $code );
			}
		}
	}

	public function test_new_templates_leave_other_content_of_the_same_providers_alone(): void {
		$blocker = $this->template_blocker( array( 'facebook-embeds', 'google-forms', 'google-calendar', 'userlike', 'friendly-captcha' ) );

		foreach (
			array(
				'<script src="https://connect.facebook.net/en_US/fbevents.js"></script>',
				'<iframe src="https://docs.google.com/document/d/e/x/pub?embedded=true"></iframe>',
				'<script src="https://s3-eu-west-1.amazonaws.com/other-bucket/x.js"></script>',
				'<script src="https://cdn.jsdelivr.net/npm/@friendlycaptcha/sdk@0.1/site.min.js"></script>',
			) as $code
		) {
			$this->assertStringNotContainsString( 'data-category', $blocker->process( $code ), $code );
		}
	}

	public function test_templates_block_their_embeds(): void {
		remove_all_filters( 'graphek_cc_service_templates' );
		$services = array();
		foreach ( array( 'youtube', 'vimeo', 'google-maps', 'calendly', 'instagram', 'openstreetmap' ) as $id ) {
			$services[] = array_merge(
				Templates::get( $id ),
				array(
					'template' => $id,
					'enabled'  => true,
				)
			);
		}
		$settings = ( new Settings() )->sanitize( array( 'services' => $services ) );
		$blocker  = new PageBlocker( Services::rules( $settings ), 'example.org' );

		$expected = array(
			'https://www.youtube.com/embed/abc'          => 'youtube',
			'https://www.youtube-nocookie.com/embed/abc' => 'youtube',
			'https://player.vimeo.com/video/123#t='      => 'vimeo',
			'https://www.google.com/maps/embed?pb=!1m18' => 'google-maps',
			'https://maps.google.com/maps?q=Berlin&amp;output=embed' => 'google-maps',
			'https://www.google.com/maps?q=Berlin&amp;output=embed' => 'google-maps',
			'https://www.google.com/maps/d/embed?mid=x'  => 'google-maps',
			'https://maps.google.de/maps?q=Berlin&amp;output=embed' => 'google-maps',
			'https://calendly.com/someone/30min?embed_type=Inline' => 'calendly',
			'https://www.instagram.com/p/ABC/embed/'     => 'instagram',
			'https://www.openstreetmap.org/export/embed.html?bbox=1' => 'openstreetmap',
		);

		foreach ( $expected as $url => $service ) {
			$this->assertStringContainsString( 'data-service="' . $service . '"', $blocker->process( '<iframe src="' . $url . '"></iframe>' ), $url );
		}

		// Plain links to the provider sites are not embeds.
		$this->assertStringNotContainsString( 'data-service', $blocker->process( '<iframe src="https://www.google.com/search?q=maps"></iframe>' ) );
		// The maps rule must not reach other services on the same host.
		$this->assertStringNotContainsString( 'data-service', $blocker->process( '<iframe src="https://www.google.com/recaptcha/api2/anchor"></iframe>' ) );
	}

	private function style_blocker(): PageBlocker {
		return new PageBlocker(
			array(
				array(
					'category' => 'external',
					'service'  => 'fonts',
					'hosts'    => array( 'fonts.example.com', 'cdn.example.net/fonts/' ),
				),
				array(
					'category' => 'external',
					'service'  => 'local',
					'hosts'    => array( 'example.org/matomo/' ),
					'paths'    => array( '/matomo/' ),
				),
			),
			'example.org'
		);
	}

	public function test_external_links_of_a_service_are_held_back(): void {
		foreach ( array(
			'<link rel="stylesheet" href="https://fonts.example.com/css?a=1&amp;b=2" media="print" onload="this.media=\'all\'">',
			'<link rel="preload" as="style" href="//fonts.example.com/css?a=1&amp;b=2">',
			'<link rel="preconnect" href="https://fonts.example.com" crossorigin>',
			'<link rel="dns-prefetch" href="//cdn.example.net">',
			'<link rel="modulepreload" href="https://cdn.example.net/fonts/a.js">',
			'<noscript><link rel="stylesheet" href="https://fonts.example.com/css"></noscript>',
		) as $html ) {
			$processor = new \WP_HTML_Tag_Processor( $this->style_blocker()->process( $html ) );
			$original  = new \WP_HTML_Tag_Processor( $html );
			$this->assertTrue( $processor->next_tag( 'LINK' ) );
			$original->next_tag( 'LINK' );

			$this->assertNull( $processor->get_attribute( 'href' ), $html );
			$this->assertSame( $original->get_attribute( 'href' ), $processor->get_attribute( 'data-graphek-cc-url' ), $html );
			$this->assertSame( 'external', $processor->get_attribute( 'data-category' ) );
			$this->assertSame( 'fonts', $processor->get_attribute( 'data-service' ) );
			$this->assertSame( $original->get_attribute( 'onload' ), $processor->get_attribute( 'onload' ) );
			$this->assertSame( $original->get_attribute( 'rel' ), $processor->get_attribute( 'rel' ) );
			// Optimization plugins must neither find an URL nor drop the tag.
			$this->assertStringNotContainsString( 'href=', $processor->get_updated_html() );
			$this->assertSame( '1', $processor->get_attribute( 'data-noptimize' ) );
			$this->assertSame( '1', $processor->get_attribute( 'data-no-optimize' ) );
		}
	}

	public function test_own_and_other_links_stay_untouched(): void {
		foreach ( array(
			'<link rel="stylesheet" href="/matomo/style.css">',
			'<link rel="stylesheet" href="https://example.org/matomo/style.css">',
			'<link rel="stylesheet" href="https://cdn.example.net/other/a.css">',
			'<link rel="stylesheet" href="https://notfonts.example.com.example.net/a.css">',
			'<link rel="icon" href="https://fonts.example.com/icon.png">',
			'<link rel="canonical" href="https://fonts.example.com/">',
			'<link rel="stylesheet" href="https://fonts.example.com/css" data-graphek-cc-ignore>',
			'<link rel="stylesheet">',
			'<style>.a{background:url(https://fonts.example.com/a.png)}</style>',
			// Only valid before other rules, so browsers ignore these.
			'<style>.a{color:red} @import url(https://fonts.example.com/css);</style>',
			'<style>/* @import url(https://fonts.example.com/css); */ .a{color:red}</style>',
			'<style data-graphek-cc-ignore>@import url(https://fonts.example.com/css);</style>',
			'<style>@import "/matomo/style.css";</style>',
		) as $html ) {
			$this->assertSame( $html, $this->style_blocker()->process( $html ) );
		}
	}

	public function test_the_owner_can_hold_back_a_link(): void {
		$html = $this->style_blocker()->process( '<link rel="stylesheet" href="/maps.css" data-category="marketing">' );

		$this->assertStringContainsString( 'data-graphek-cc-url="/maps.css"', $html );
		$this->assertStringNotContainsString( ' href=', $html );
		$this->assertStringContainsString( 'data-category="marketing"', $html );
	}

	public function test_blocking_links_twice_changes_nothing(): void {
		$once = $this->style_blocker()->process( '<link rel="stylesheet" href="https://fonts.example.com/css"><style>@import "https://fonts.example.com/css";</style>' );

		$this->assertStringContainsString( 'data-graphek-cc-url', $once );
		$this->assertSame( $once, $this->style_blocker()->process( $once ) );
	}

	public function test_imports_are_held_back_in_place(): void {
		if ( ! method_exists( \WP_HTML_Tag_Processor::class, 'set_modifiable_text' ) ) {
			$this->markTestSkipped( 'Needs WordPress 6.7.' );
		}

		$css  = '@charset "utf-8"; /* a; */ @layer base, theme;'
			. '@import url("https://fonts.example.com/css2?family=A:wght@400;700&display=swap") layer(base) screen;'
			. '@import url(https://other.example.net/b.css);'
			. "@IMPORT 'https://fonts.example.com/ä.css';"
			. '@import url( https://fonts.example.com/c.css );'
			. '@import url(" https://fonts.example.com/d.css");'
			. '.a>.b{content:"@import"}';
		$html = $this->style_blocker()->process( '<style id="x">' . $css . '</style><p>after</p><link rel="stylesheet" href="https://fonts.example.com/css">' );

		$processor = new \WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'STYLE' );

		$this->assertSame(
			'@charset "utf-8"; /* a; */ @layer base, theme;'
			. '@import url("data:text/css,graphek-cc-import-0") layer(base) screen;'
			. '@import url(https://other.example.net/b.css);'
			. "@IMPORT 'data:text/css,graphek-cc-import-1';"
			. '@import url( data:text/css,graphek-cc-import-2 );'
			. '@import url("data:text/css,graphek-cc-import-3");'
			. '.a>.b{content:"@import"}',
			$processor->get_modifiable_text()
		);

		$imports = json_decode( $processor->get_attribute( 'data-graphek-cc-imports' ), true );
		$this->assertSame(
			array( 'https://fonts.example.com/css2?family=A:wght@400;700&display=swap', 'https://fonts.example.com/ä.css', 'https://fonts.example.com/c.css', 'https://fonts.example.com/d.css' ),
			array_column( $imports, 'url' )
		);
		$this->assertSame( array( 'fonts', 'fonts', 'fonts', 'fonts' ), array_column( $imports, 'service' ) );
		$this->assertStringContainsString( '<p>after</p><link', $html );
		$this->assertStringContainsString( 'data-graphek-cc-url="https://fonts.example.com/css"', $html );
	}
}
