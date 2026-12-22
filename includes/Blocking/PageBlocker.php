<?php
/**
 * Applies the blocking rules to an HTML document.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Blocking;

use WP_HTML_Tag_Processor;

defined( 'ABSPATH' ) || exit;

/**
 * Walks the document once and hands scripts, iframes, stylesheets and Elementor markup to their blockers.
 */
final class PageBlocker {

	/**
	 * Rules.
	 *
	 * @var Rules
	 */
	private Rules $rules;

	/**
	 * Script blocker.
	 *
	 * @var ScriptBlocker
	 */
	private ScriptBlocker $scripts;

	/**
	 * Embed blocker.
	 *
	 * @var EmbedBlocker
	 */
	private EmbedBlocker $embeds;

	/**
	 * Stylesheet blocker.
	 *
	 * @var StyleBlocker
	 */
	private StyleBlocker $styles;

	/**
	 * Elementor adapter.
	 *
	 * @var ElementorAdapter
	 */
	private ElementorAdapter $elementor;

	/**
	 * Markers of markup that may need processing, to skip documents without any.
	 */
	private const NEEDLES = array( '<script', '<iframe', '<link', '@import', 'data-elementor-lightbox', 'video.default', 'elementor-action' );

	/**
	 * Constructor.
	 *
	 * @param array<int, mixed> $rules     Rules, see Rules::normalize_rules().
	 * @param string            $site_host Host of the site; absolute URLs on it are matched by path rules.
	 */
	public function __construct( array $rules, string $site_host = '' ) {
		$this->rules     = new Rules( $rules, $site_host );
		$this->scripts   = new ScriptBlocker( $this->rules );
		$this->embeds    = new EmbedBlocker( $this->rules );
		$this->styles    = new StyleBlocker( $this->rules );
		$this->elementor = new ElementorAdapter( $this->rules );
	}

	/**
	 * The rules in use.
	 */
	public function rules(): Rules {
		return $this->rules;
	}

	/**
	 * Whether there is anything to block.
	 */
	public function has_rules(): bool {
		return ! $this->rules->is_empty();
	}

	/**
	 * Processes an HTML document or fragment.
	 *
	 * @param string $html HTML.
	 * @return string Processed HTML.
	 */
	public function process( string $html ): string {
		if ( ! $this->has_rules() || ! $this->may_need_processing( $html ) ) {
			return $html;
		}

		$processor = new WP_HTML_Tag_Processor( $html );

		// Tags inside <template> are blocked as well. When the template is used later, the
		// frontend releases them after consent (src/frontend/late-scripts.js, embeds.js, styles.js).
		while ( $processor->next_tag() ) {
			$tag = $processor->get_tag();

			if ( 'SCRIPT' === $tag ) {
				$this->scripts->block( $processor );
			} elseif ( 'IFRAME' === $tag ) {
				$this->embeds->block( $processor );
			} elseif ( 'LINK' === $tag ) {
				$this->styles->block_link( $processor );
			} elseif ( 'STYLE' === $tag ) {
				$this->styles->block_imports( $processor );
			} else {
				$this->elementor->block( $processor );
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Whether the HTML contains anything a blocker could change.
	 *
	 * @param string $html HTML.
	 */
	private function may_need_processing( string $html ): bool {
		foreach ( self::NEEDLES as $needle ) {
			if ( false !== stripos( $html, $needle ) ) {
				return true;
			}
		}

		return false;
	}
}
