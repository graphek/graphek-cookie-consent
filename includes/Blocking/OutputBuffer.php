<?php
/**
 * Output buffer that applies script, embed and stylesheet blocking to the whole page.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

use Graphek\CookieConsent\Frontend\Context;
use Graphek\CookieConsent\Services\Services;
use Graphek\CookieConsent\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Buffers frontend HTML responses and runs the PageBlocker over them.
 *
 * The whole document is processed (not just the_content), because themes and page builders
 * print scripts in headers, footers, widgets and custom code areas.
 */
final class OutputBuffer {

	/**
	 * Output collected until the final buffer phase.
	 *
	 * @var string
	 */
	private string $collected = '';

	/**
	 * Blocker for the current request.
	 *
	 * @var PageBlocker|null
	 */
	private ?PageBlocker $blocker = null;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings repository.
	 */
	public function __construct( private readonly Settings $settings ) {}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		// As late as possible before the template is loaded. Buffers started later are nested
		// inside and process first, so this buffer must start after performance plugins
		// (e.g. WP Rocket at template_redirect:2). They then see our type="text/plain" and
		// leave those scripts alone instead of delaying them past consent.
		add_action( 'template_redirect', array( $this, 'start' ), PHP_INT_MAX );
	}

	/**
	 * Starts buffering if the request qualifies and there is something to block.
	 *
	 * The buffer stays open until the end of the request: WordPress (wp_ob_end_flush_all() on
	 * shutdown) or PHP closes it and runs handle() with the complete page.
	 */
	public function start(): void {
		if ( ! $this->should_process() ) {
			return;
		}

		$blocker = new PageBlocker( $this->rules(), (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( ! $blocker->has_rules() ) {
			return;
		}

		$this->blocker   = $blocker;
		$this->collected = '';

		ob_start( array( $this, 'handle' ) );
	}

	/**
	 * Rules of the running blocker, or null when this request is not processed.
	 *
	 * Available after template_redirect, i.e. when scripts are enqueued.
	 */
	public function active_rules(): ?Rules {
		return null !== $this->blocker ? $this->blocker->rules() : null;
	}

	/**
	 * Output buffer callback.
	 *
	 * Collects all chunks and processes the complete document in the final phase. Processing
	 * chunks one by one would let flushed parts (e.g. after an early ob_flush() of the head)
	 * pass unprocessed and could split a <script> tag between two chunks.
	 *
	 * @param string $buffer Chunk of output.
	 * @param int    $phase  Bitmask of PHP_OUTPUT_HANDLER_* flags.
	 */
	public function handle( string $buffer, int $phase = PHP_OUTPUT_HANDLER_FINAL ): string {
		if ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) {
			// ob_clean() discards only the output since the last flush; earlier flushed chunks
			// count as sent and stay collected. ob_end_clean()/ob_get_clean() (FINAL) end the
			// buffer, PHP discards the return value, so everything collected is dropped.
			if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
				$this->collected = '';
			}
			return '';
		}

		$this->collected .= $buffer;

		if ( ! ( $phase & PHP_OUTPUT_HANDLER_FINAL ) ) {
			return '';
		}

		$document        = $this->collected;
		$this->collected = '';

		return null !== $this->blocker ? $this->process( $this->blocker, $document ) : $document;
	}

	/**
	 * Processes the buffered response. Never breaks the page: on any error the original
	 * output is returned.
	 *
	 * @param PageBlocker   $blocker Blocker.
	 * @param string        $buffer  Buffered output.
	 * @param string[]|null $headers Response headers, defaults to headers_list().
	 */
	public function process( PageBlocker $blocker, string $buffer, ?array $headers = null ): string {
		if ( ! $this->is_html( $buffer, $headers ?? headers_list() ) ) {
			return $buffer;
		}

		try {
			return $blocker->process( $buffer );
		} catch ( \Throwable $error ) {
			return $buffer;
		}
	}

	/**
	 * Whether the current request should be processed.
	 */
	public function should_process(): bool {
		$settings = $this->settings->get();

		$process = $settings['general']['auto_block']
			&& Context::is_banner_active( $settings )
			&& ! is_admin()
			&& ! wp_doing_ajax()
			&& ! wp_doing_cron()
			&& ! wp_is_json_request()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			&& ! is_feed()
			&& ! is_robots()
			&& ! is_trackback()
			&& ! is_customize_preview();

		/**
		 * Filters whether the page output is processed by the script blocker.
		 *
		 * @param bool                 $process  Whether to process the output.
		 * @param array<string, mixed> $settings Plugin settings.
		 */
		return (bool) apply_filters( 'graphek_cc_process_output', $process, $settings );
	}

	/**
	 * Blocking rules, restricted to configured categories.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rules(): array {
		$settings   = $this->settings->get();
		$categories = array_column( $settings['categories'], 'read_only', 'id' );

		/**
		 * Filters the rules used to block scripts, iframes and external stylesheets until consent.
		 *
		 * The rules of the configured services are passed in. Each rule: [
		 *     'category' => 'analytics',               // Category ID from the settings.
		 *     'service'  => 'ga4',                     // Optional: ID of a service configured in the
		 *                                              // admin. Unknown IDs only work for scripts
		 *                                              // present on page load; iframes with an
		 *                                              // unknown ID follow the category.
		 *     'hosts'    => [ 'googletagmanager.com' ], // Hosts (incl. subdomains), optionally with path prefix.
		 *                                              // Apply to script, iframe and external <link> and @import URLs.
		 *     'paths'    => [ '/matomo/' ],             // Path prefixes of root-relative or same-origin URLs.
		 *     'inline'   => [ 'gtag(' ],                // Substrings that identify inline scripts.
		 * ]
		 *
		 * @param array<int, array<string, mixed>> $rules    Rules.
		 * @param array<string, mixed>             $settings Plugin settings.
		 */
		$rules = apply_filters( 'graphek_cc_blocking_rules', Services::rules( $settings ), $settings );

		if ( ! is_array( $rules ) ) {
			return array();
		}

		// Unknown categories could never be accepted; strictly necessary ones never need blocking.
		return array_values(
			array_filter(
				$rules,
				static fn( $rule ): bool => is_array( $rule )
					&& isset( $rule['category'] )
					&& is_string( $rule['category'] )
					&& array_key_exists( $rule['category'], $categories )
					&& ! $categories[ $rule['category'] ]
			)
		);
	}

	/**
	 * Whether the buffer is an HTML document.
	 *
	 * @param string   $buffer  Buffered output.
	 * @param string[] $headers Response headers.
	 */
	private function is_html( string $buffer, array $headers ): bool {
		foreach ( $headers as $header ) {
			if ( is_string( $header ) && 0 === stripos( $header, 'content-type:' ) && false === stripos( $header, 'html' ) ) {
				return false;
			}
		}

		// Allows a BOM, whitespace or comments before the document starts.
		$start = substr( $buffer, 0, 2048 );

		return false !== stripos( $start, '<!doctype html' ) || false !== stripos( $start, '<html' );
	}
}
