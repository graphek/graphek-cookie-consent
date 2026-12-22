<?php
/**
 * Tests for the output buffer integration.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Tests;

use Graphek\CookieConsent\Blocking\OutputBuffer;
use Graphek\CookieConsent\Blocking\PageBlocker;
use Graphek\CookieConsent\Settings\Settings;
use WP_UnitTestCase;

final class OutputBufferTest extends WP_UnitTestCase {

	private const RULE = array(
		'category' => 'analytics',
		'hosts'    => array( 'googletagmanager.com' ),
	);

	public function set_up(): void {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function tear_down(): void {
		unset( $_GET['elementor-preview'] );
		parent::tear_down();
	}

	private function buffer(): OutputBuffer {
		return new OutputBuffer( new Settings() );
	}

	public function test_processes_regular_frontend_requests(): void {
		$this->go_to( home_url( '/' ) );

		$this->assertTrue( $this->buffer()->should_process() );
	}

	public function test_skips_when_banner_or_auto_block_is_disabled(): void {
		$this->go_to( home_url( '/' ) );

		update_option( Settings::OPTION, array( 'general' => array( 'enabled' => false ) ) );
		$this->assertFalse( $this->buffer()->should_process(), 'banner disabled' );

		update_option( Settings::OPTION, array( 'general' => array( 'auto_block' => false ) ) );
		$this->assertFalse( $this->buffer()->should_process(), 'auto block disabled' );
	}

	public function test_skips_when_banner_is_disabled_by_filter(): void {
		$this->go_to( home_url( '/' ) );
		add_filter( 'graphek_cc_enabled', '__return_false' );

		// Without a banner nobody could ever consent, so nothing may be blocked.
		$this->assertFalse( $this->buffer()->should_process() );
	}

	public function test_starts_late_on_template_redirect(): void {
		$buffer = $this->buffer();
		$buffer->register();

		$this->assertSame( PHP_INT_MAX, has_action( 'template_redirect', array( $buffer, 'start' ) ) );
	}

	public function test_start_without_rules_does_not_open_a_buffer(): void {
		$this->go_to( home_url( '/' ) );
		$level = ob_get_level();

		$this->buffer()->start();

		$this->assertSame( $level, ob_get_level() );
	}

	public function test_start_opens_a_buffer_that_processes_the_whole_document(): void {
		$this->go_to( home_url( '/' ) );
		add_filter( 'graphek_cc_blocking_rules', static fn(): array => array( self::RULE ) );
		$level = ob_get_level();

		ob_start();
		$this->buffer()->start();
		$this->assertSame( $level + 2, ob_get_level() );

		echo '<!DOCTYPE html><html><head><script src="https://www.googletag';
		ob_flush();
		echo 'manager.com/gtm.js"></script></head>';
		ob_flush();
		echo '<p>discarded</p>';
		ob_clean();
		echo '</html>';
		ob_end_flush();
		$output = ob_get_clean();

		// The tag was split across a flush and is still blocked as a whole.
		$this->assertStringContainsString( 'data-src="https://www.googletagmanager.com/gtm.js"', $output );
		$this->assertStringContainsString( 'type="text/plain"', $output );
		$this->assertStringEndsWith( '</head></html>', $output );
	}

	public function test_handler_collects_chunks_until_the_final_phase(): void {
		$buffer     = $this->buffer();
		$reflection = new \ReflectionProperty( OutputBuffer::class, 'blocker' );
		$reflection->setValue( $buffer, new PageBlocker( array( self::RULE ) ) );

		$this->assertSame( '', $buffer->handle( '<!DOCTYPE html><html><head><script src="https://www.google', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH ) );
		$this->assertSame( '', $buffer->handle( 'tagmanager.com/gtm.js">', PHP_OUTPUT_HANDLER_FLUSH ) );
		$output = $buffer->handle( '</script></head></html>', PHP_OUTPUT_HANDLER_FINAL );

		$this->assertStringContainsString( 'type="text/plain"', $output );
		$this->assertStringStartsWith( '<!DOCTYPE html>', $output );
	}

	public function test_handler_discards_cleaned_output(): void {
		$buffer     = $this->buffer();
		$reflection = new \ReflectionProperty( OutputBuffer::class, 'blocker' );
		$reflection->setValue( $buffer, new PageBlocker( array( self::RULE ) ) );

		// ob_flush() of the head, then ob_clean() of the following output.
		$this->assertSame( '', $buffer->handle( '<head></head>', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH ) );
		$this->assertSame( '', $buffer->handle( '<p>discarded</p>', PHP_OUTPUT_HANDLER_CLEAN ) );
		$this->assertSame( '<head></head><p>kept</p>', $buffer->handle( '<p>kept</p>', PHP_OUTPUT_HANDLER_FINAL ) );

		// ob_end_clean(): everything is dropped and nothing carries over.
		$buffer->handle( '<p>old</p>', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FLUSH );
		$buffer->handle( '', PHP_OUTPUT_HANDLER_CLEAN | PHP_OUTPUT_HANDLER_FINAL );
		$this->assertSame( '<p>new</p>', $buffer->handle( '<p>new</p>', PHP_OUTPUT_HANDLER_START | PHP_OUTPUT_HANDLER_FINAL ) );
	}

	public function test_skips_feeds_and_page_builder_previews(): void {
		$this->go_to( get_feed_link() );
		$this->assertFalse( $this->buffer()->should_process(), 'feed' );

		$this->go_to( home_url( '/' ) );
		$_GET['elementor-preview'] = '1';
		$this->assertTrue( $this->buffer()->should_process(), 'visitors cannot turn blocking off' );

		wp_set_current_user( self::factory()->user->create() );
		$this->assertFalse( $this->buffer()->should_process(), 'elementor preview' );
	}

	public function test_process_output_filter(): void {
		$this->go_to( home_url( '/' ) );
		add_filter( 'graphek_cc_process_output', '__return_false' );

		$this->assertFalse( $this->buffer()->should_process() );
	}

	public function test_rules_are_limited_to_optional_known_categories(): void {
		add_filter(
			'graphek_cc_blocking_rules',
			static fn(): array => array(
				self::RULE,
				array(
					'category' => 'necessary',
					'hosts'    => array( 'a.test' ),
				),
				array(
					'category' => 'unknown',
					'hosts'    => array( 'b.test' ),
				),
				'garbage',
			)
		);

		$this->assertSame( array( self::RULE ), $this->buffer()->rules() );
	}

	public function test_processes_only_html_documents(): void {
		$buffer  = $this->buffer();
		$blocker = new PageBlocker( array( self::RULE ) );
		$script  = '<script src="https://www.googletagmanager.com/gtm.js"></script>';

		$this->assertStringContainsString( 'text/plain', $buffer->process( $blocker, "\xEF\xBB\xBF<!-- cache -->\n<!DOCTYPE html><html><head>" . $script . '</head></html>' ) );
		$this->assertSame( '{"html":"' . $script . '"}', $buffer->process( $blocker, '{"html":"' . $script . '"}' ) );
		$this->assertSame( $script, $buffer->process( $blocker, $script ) );
	}

	public function test_respects_the_content_type_header(): void {
		$buffer   = $this->buffer();
		$blocker  = new PageBlocker( array( self::RULE ) );
		$document = '<!DOCTYPE html><html><head><script src="https://www.googletagmanager.com/gtm.js"></script></head></html>';

		$this->assertSame( $document, $buffer->process( $blocker, $document, array( 'Content-Type: application/xml; charset=UTF-8' ) ) );
		$this->assertStringContainsString( 'text/plain', $buffer->process( $blocker, $document, array( 'X-Test: 1', 'content-type: text/html; charset=UTF-8' ) ) );
	}
}
