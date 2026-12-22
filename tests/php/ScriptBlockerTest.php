<?php
/**
 * Tests for the script blocker.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Blocking\PageBlocker;
use WP_UnitTestCase;

final class ScriptBlockerTest extends WP_UnitTestCase {

	private function blocker(): PageBlocker {
		return new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'hosts'    => array( 'googletagmanager.com', 'https://example.org/tracker/' ),
					'inline'   => array( 'gtag(' ),
				),
				array(
					'category' => 'marketing',
					'hosts'    => array( 'connect.facebook.net' ),
					'inline'   => array( 'fbq(' ),
				),
			)
		);
	}

	/**
	 * Attributes of the first script tag (attribute order is up to the HTML API).
	 *
	 * @return array<string, string|true|null>
	 */
	private function script_attributes( string $html ): array {
		$processor = new \WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'SCRIPT' );

		$attributes = array();
		foreach ( array( 'type', 'src', 'async', 'data-category', 'data-src', 'data-type' ) as $name ) {
			$attributes[ $name ] = $processor->get_attribute( $name );
		}

		return $attributes;
	}

	public function test_blocks_external_script_by_host_and_subdomain(): void {
		$html = $this->blocker()->process( '<script async src="https://www.googletagmanager.com/gtag/js?id=G-1&amp;l=x"></script>' );

		$this->assertSame(
			array(
				'type'          => 'text/plain',
				'src'           => null,
				'async'         => true,
				'data-category' => 'analytics',
				'data-src'      => 'https://www.googletagmanager.com/gtag/js?id=G-1&l=x',
				'data-type'     => null,
			),
			$this->script_attributes( $html )
		);
		$this->assertStringContainsString( 'data-src="https://www.googletagmanager.com/gtag/js?id=G-1&amp;l=x"', $html );
	}

	public function test_does_not_match_lookalike_hosts(): void {
		$html = '<script src="https://googletagmanager.com.evil.test/x.js"></script><script src="https://notgoogletagmanager.com/x.js"></script>';

		$this->assertSame( $html, $this->blocker()->process( $html ) );
	}

	public function test_host_rule_with_path_requires_path(): void {
		$blocker = $this->blocker();

		$this->assertStringContainsString( 'data-category="analytics"', $blocker->process( '<script src="https://example.org/tracker/t.js"></script>' ) );
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="https://example.org/other/t.js"></script>' ) );
	}

	public function test_protocol_relative_urls_are_matched(): void {
		$this->assertStringContainsString(
			'data-category="marketing"',
			$this->blocker()->process( '<script src="//connect.facebook.net/en_US/fbevents.js"></script>' )
		);
	}

	public function test_blocks_inline_script_and_keeps_its_content(): void {
		$code = "window.dataLayer = window.dataLayer || [];\nfunction gtag(){dataLayer.push(arguments);}\ngtag('config', 'G-1');";
		$html = $this->blocker()->process( '<script>' . $code . '</script>' );

		$this->assertSame( 'text/plain', $this->script_attributes( $html )['type'] );
		$this->assertSame( 'analytics', $this->script_attributes( $html )['data-category'] );
		$this->assertStringEndsWith( '>' . $code . '</script>', $html );
	}

	public function test_preserves_module_type(): void {
		$html = $this->blocker()->process( '<script type="module" src="https://connect.facebook.net/m.js"></script>' );

		$this->assertStringContainsString( 'type="text/plain"', $html );
		$this->assertStringContainsString( 'data-type="module"', $html );
	}

	public function test_leaves_non_javascript_and_marked_scripts_alone(): void {
		$html = implode(
			'',
			array(
				'<script type="application/ld+json">{"gtag(":1}</script>',
				'<script type="text/template">gtag(</script>',
				'<script type="text/plain" data-category="marketing">gtag(</script>',
				'<script data-category="analytics" src="https://www.googletagmanager.com/a.js"></script>',
				'<script data-graphek-cc-ignore src="https://www.googletagmanager.com/b.js"></script>',
				'<script id="graphek-cookie-consent-js-before">window.x = "gtag(";</script>',
				'<script src="/wp-includes/js/jquery.js"></script>',
				'<script>console.log("unrelated");</script>',
			)
		);

		$this->assertSame( $html, $this->blocker()->process( $html ) );
	}

	public function test_does_not_touch_script_like_text_outside_script_tags(): void {
		$html = '<p>Use &lt;script src="https://www.googletagmanager.com/x.js"&gt;</p><textarea><script src="https://www.googletagmanager.com/y.js"></script></textarea>';

		$this->assertSame( $html, $this->blocker()->process( $html ) );
	}

	public function test_invalid_rules_are_ignored(): void {
		$blocker = new PageBlocker(
			array(
				'nope',
				array( 'hosts' => array( 'example.com' ) ),
				array(
					'category' => 'analytics',
					'hosts'    => array( '' ),
					'inline'   => array( '  ' ),
				),
			)
		);

		$this->assertFalse( $blocker->has_rules() );
		$this->assertSame( '<script src="https://example.com/a.js"></script>', $blocker->process( '<script src="https://example.com/a.js"></script>' ) );
	}

	public function test_full_document_keeps_everything_else_byte_identical(): void {
		$doc  = "<!DOCTYPE html>\n<html lang=\"de\"><head><meta charset=\"utf-8\"><script src=\"https://www.googletagmanager.com/gtm.js\"></script></head>\n<body class=\"x\">Ä &amp; <b>ö</b><script>var a = 1 < 2;</script></body></html>";
		$html = $this->blocker()->process( $doc );

		// Everything except the blocked tag itself stays byte-identical.
		$blocked_tag = substr( $html, strpos( $html, '<script' ), strpos( $html, '</script>' ) - strpos( $html, '<script' ) );
		$this->assertSame( 'analytics', $this->script_attributes( $blocked_tag . '</script>' )['data-category'] );
		$this->assertSame(
			str_replace( '<script src="https://www.googletagmanager.com/gtm.js">', $blocked_tag, $doc ),
			$html
		);
	}

	public function test_matches_explicit_javascript_type_case_insensitively(): void {
		$html = $this->blocker()->process( '<SCRIPT Type="Text/JavaScript" SRC="HTTPS://WWW.GoogleTagManager.com/gtm.js"></SCRIPT>' );

		$this->assertSame( 'text/plain', $this->script_attributes( $html )['type'] );
		$this->assertSame( 'analytics', $this->script_attributes( $html )['data-category'] );
	}

	public function test_blocks_every_matching_script(): void {
		$html = $this->blocker()->process( '<script src="https://connect.facebook.net/a.js"></script><p>x</p><script>gtag("js")</script><script>ok()</script>' );

		$this->assertSame( 1, substr_count( $html, 'data-category="marketing"' ) );
		$this->assertSame( 1, substr_count( $html, 'data-category="analytics"' ) );
		$this->assertStringContainsString( '<script>ok()</script>', $html );
	}

	public function test_preserves_inline_module_type(): void {
		$html = $this->blocker()->process( '<script type="module">gtag("js")</script>' );

		$this->assertSame( 'module', $this->script_attributes( $html )['data-type'] );
		$this->assertStringContainsString( '>gtag("js")</script>', $html );
	}

	public function test_ignores_scripts_in_comments(): void {
		$html = '<!-- <script src="https://www.googletagmanager.com/a.js"></script> -->';

		$this->assertSame( $html, $this->blocker()->process( $html ) );
	}

	public function test_blocks_scripts_inside_templates(): void {
		// Template content runs when inserted, so it must be blocked like any other script.
		$html = $this->blocker()->process( '<template><div><script src="https://www.googletagmanager.com/b.js"></script></div></template><script>fbq("init")</script>' );

		$this->assertSame( 1, substr_count( $html, 'data-category="analytics"' ) );
		$this->assertSame( 1, substr_count( $html, 'data-category="marketing"' ) );
	}

	public function test_truncated_html_is_returned_unchanged(): void {
		$html = '<p>x</p><script src="https://www.googletagmanager.com/a.js"';

		$this->assertSame( $html, $this->blocker()->process( $html ) );
	}

	public function test_blocks_scripts_delayed_by_wp_rocket(): void {
		$html = $this->blocker()->process( '<script type="rocketlazyloadscript" data-rocket-type="text/javascript" data-rocket-src="https://www.googletagmanager.com/gtm.js"></script>' );

		$processor = new \WP_HTML_Tag_Processor( $html );
		$processor->next_tag( 'SCRIPT' );

		$this->assertSame( 'text/plain', $processor->get_attribute( 'type' ) );
		$this->assertSame( 'analytics', $processor->get_attribute( 'data-category' ) );
		$this->assertSame( 'https://www.googletagmanager.com/gtm.js', $processor->get_attribute( 'data-src' ) );
		$this->assertNull( $processor->get_attribute( 'data-rocket-src' ) );
		$this->assertNull( $processor->get_attribute( 'data-rocket-type' ) );
	}

	public function test_blocks_delayed_rocket_module_and_inline_scripts(): void {
		$html = $this->blocker()->process( '<script type="text/rocketlazyloadscript" data-rocket-type="module">fbq("init")</script>' );

		$this->assertSame( 'marketing', $this->script_attributes( $html )['data-category'] );
		$this->assertSame( 'module', $this->script_attributes( $html )['data-type'] );
	}

	public function test_blocks_scripts_delayed_by_litespeed(): void {
		$html = $this->blocker()->process( '<script type="litespeed/javascript" data-src="https://connect.facebook.net/en_US/fbevents.js"></script>' );

		$this->assertSame(
			array(
				'type'          => 'text/plain',
				'src'           => null,
				'async'         => null,
				'data-category' => 'marketing',
				'data-src'      => 'https://connect.facebook.net/en_US/fbevents.js',
				'data-type'     => null,
			),
			$this->script_attributes( $html )
		);
	}

	public function test_keeps_src_with_invalid_utf8(): void {
		$html = $this->blocker()->process( "<script src=\"https://www.googletagmanager.com/gtm.js?x=\xC3\x28\"></script>" );

		$this->assertSame( 'text/plain', $this->script_attributes( $html )['type'] );
		$this->assertNull( $this->script_attributes( $html )['data-src'] );
		$this->assertNotNull( $this->script_attributes( $html )['src'] );
	}

	public function test_sets_service_of_matching_rule(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'external',
					'service'  => 'YouTube Player',
					'hosts'    => array( 'youtube.com' ),
				),
			)
		);

		$html = $blocker->process( '<script src="https://www.youtube.com/iframe_api"></script>' );

		$this->assertStringContainsString( 'data-service="youtubeplayer"', $html );
		$this->assertStringContainsString( 'data-category="external"', $html );
	}

	public function test_host_path_is_a_prefix_of_the_url_path(): void {
		$blocker = $this->blocker();

		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="https://example.org/other.js?next=/tracker/"></script>' ) );
	}

	public function test_asterisk_in_a_host_path_stands_for_part_of_one_segment(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'external',
					'hosts'    => array( 'example.net/*/sdk', 'example.net/v*.0/embed/' ),
				),
			)
		);

		foreach ( array( '/de_DE/sdk.js', '/en_US/sdk/debug.js', '/v27.0/embed/a.js' ) as $path ) {
			$this->assertStringContainsString( 'data-category="external"', $blocker->process( '<script src="https://example.net' . $path . '"></script>' ), $path );
		}

		foreach ( array( '/sdk.js', '/a/b/sdk.js', '/de_DE/other.js', '/v27/embed/a.js', '/x/v27.0/embed/a.js' ) as $path ) {
			$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="https://example.net' . $path . '"></script>' ), $path );
		}
	}

	public function test_the_most_specific_host_rule_applies_whatever_the_order(): void {
		$rules = array(
			array(
				'category' => 'marketing',
				'service'  => 'broad',
				'hosts'    => array( 'example.net' ),
			),
			array(
				'category' => 'external',
				'service'  => 'widget',
				'hosts'    => array( 'example.net/*/sdk' ),
			),
			array(
				'category' => 'analytics',
				'service'  => 'subdomain',
				'hosts'    => array( 'cdn.example.net' ),
			),
			array(
				'category' => 'analytics',
				'service'  => 'same',
				'hosts'    => array( 'example.net' ),
			),
		);

		foreach ( array( $rules, array( $rules[2], $rules[1], $rules[0], $rules[3] ) ) as $order ) {
			$blocker = new PageBlocker( $order );

			$this->assertStringContainsString( 'data-service="widget"', $blocker->process( '<script src="https://example.net/de_DE/sdk.js"></script>' ) );
			$this->assertStringContainsString( 'data-service="subdomain"', $blocker->process( '<script src="https://cdn.example.net/de_DE/sdk.js"></script>' ) );
			// Equally specific rules: the first one.
			$this->assertStringContainsString( 'data-service="broad"', $blocker->process( '<script src="https://example.net/other.js"></script>' ) );
		}
	}

	public function test_specificity_ignores_www_and_counts_queries_and_local_paths(): void {
		$cases = array(
			// Two services (hosts, paths) and a URL that belongs to the second one.
			array( array( array( 'www.example.net' ), array() ), array( array( 'example.net/widget' ), array() ), 'https://www.example.net/widget/x.js' ),
			array( array( array( 'example.net/js' ), array() ), array( array( 'example.net/js?id=g-' ), array() ), 'https://example.net/js?id=G-1' ),
			array( array( array( 'site.test/apps/' ), array() ), array( array(), array( '/apps/matomo/' ) ), '/apps/matomo/matomo.js' ),
			array( array( array(), array( '/apps/' ) ), array( array( 'site.test/apps/matomo/' ), array() ), 'https://www.site.test/apps/matomo/matomo.js' ),
		);

		foreach ( $cases as [ $broad, $specific, $url ] ) {
			$rules = array();
			foreach ( array(
				'broad'    => $broad,
				'specific' => $specific,
			) as $service => [ $hosts, $paths ] ) {
				$rules[] = array(
					'category' => 'external',
					'service'  => $service,
					'hosts'    => $hosts,
					'paths'    => $paths,
				);
			}

			foreach ( array( $rules, array_reverse( $rules ) ) as $order ) {
				$this->assertStringContainsString( 'data-service="specific"', ( new PageBlocker( $order, 'www.site.test' ) )->process( '<script src="' . $url . '"></script>' ), $url );
			}
		}
	}

	public function test_path_rules_match_relative_and_same_origin_urls(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'service'  => 'matomo',
					'paths'    => array( '/matomo/', '/', 'relative/' ),
				),
			),
			'site.test'
		);

		$this->assertStringContainsString( 'data-src="/matomo/matomo.js"', $blocker->process( '<script src="/matomo/matomo.js"></script>' ) );
		$this->assertStringContainsString( 'data-service="matomo"', $blocker->process( '<script src="https://site.test/matomo/matomo.js"></script>' ) );
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="https://other.test/matomo/matomo.js"></script>' ) );
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="//other.test/matomo/matomo.js"></script>' ) );
		// "/" and relative prefixes are rejected, so other local scripts stay untouched.
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="/wp-includes/js/jquery.js"></script>' ) );
	}

	public function test_host_rules_match_root_relative_urls_on_the_site_host(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'hosts'    => array( 'site.test/stats/' ),
				),
			),
			'site.test'
		);

		$this->assertStringContainsString( 'data-category="analytics"', $blocker->process( '<script src="/stats/t.js"></script>' ) );
	}

	public function test_host_rules_can_include_the_start_of_the_query(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'service'  => 'ga',
					'hosts'    => array( 'www.googletagmanager.com/gtm.js?id=G-', 'www.googletagmanager.com/gtag/js?id=G-' ),
				),
				array(
					'category' => 'marketing',
					'service'  => 'gtm',
					'hosts'    => array( 'www.googletagmanager.com/gtm.js?id=GTM-' ),
				),
			)
		);

		$this->assertStringContainsString( 'data-service="ga"', $blocker->process( '<script src="https://www.googletagmanager.com/gtm.js?id=G-ABC"></script>' ) );
		$this->assertStringContainsString( 'data-service="gtm"', $blocker->process( '<script src="https://www.googletagmanager.com/gtm.js?id=GTM-ABC"></script>' ) );
		$this->assertStringContainsString( 'data-service="ga"', $blocker->process( '<script src="https://www.googletagmanager.com/gtag/js?l=dataLayer&amp;id=G-ABC"></script>' ) );
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="https://www.googletagmanager.com/gtm.js?ref=id=G-"></script>' ) );
		// An Ads tag matches neither rule: it is not covered by the analytics consent.
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="https://www.googletagmanager.com/gtag/js?id=AW-123"></script>' ) );
	}

	public function test_drops_host_rules_that_cover_the_whole_site(): void {
		$blocker = new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'hosts'    => array( 'site.test', 'https://site.test/', 'test', 'www.site.test', 'https://www.site.test:8080/', 'site.test/*', 'www.site.test/*/', 'www.site.test/*/*' ),
				),
			),
			'www.site.test'
		);

		$this->assertFalse( $blocker->has_rules() );
		$this->assertStringNotContainsString( 'data-category', $blocker->process( '<script src="/wp-includes/js/jquery/jquery.min.js"></script><script src="https://www.site.test/wp-content/themes/x/app.js"></script>' ) );

		$with_path = new PageBlocker(
			array(
				array(
					'category' => 'analytics',
					'hosts'    => array( 'https://www.site.test:8080/matomo/' ),
				),
			),
			'www.site.test'
		);

		$this->assertTrue( $with_path->has_rules() );
		$this->assertStringContainsString( 'data-category', $with_path->process( '<script src="/matomo/matomo.js"></script>' ) );
	}
}
