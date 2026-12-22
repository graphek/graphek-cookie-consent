<?php
/**
 * Colors, corner radius and font of the consent box.
 *
 * @package Graphek\CookieConsent
 */

namespace Graphek\CookieConsent\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the appearance settings into CSS.
 *
 * CookieConsent styles everything through custom properties (--cc-*). Five colors per scheme
 * are set in the admin; all other properties are mixed from them, following the relations
 * of the library defaults (e.g. hover darker, category blocks a light tint of the text). The
 * same CSS is used on the site and in the admin preview.
 */
final class Theme {

	/**
	 * Corner radius presets: box and button radius. No rem, see postcss.config.js.
	 */
	private const RADII = array(
		'none'   => array( '0', '0' ),
		'small'  => array( '4px', '3.2px' ),
		'medium' => array( '8px', '6.4px' ),
		'large'  => array( '16px', '2em' ),
	);

	/**
	 * The plugin's own elements outside the library's dialogs (frontend.scss).
	 */
	private const OWN_ELEMENTS = '.graphek-cc-form-notice,.graphek-cc-dialog,.graphek-cc-floating,.graphek-cc-cookie-list';

	/**
	 * CSS for the consent box and the plugin's own elements (OWN_ELEMENTS).
	 *
	 * On the site the dark colors follow the visitor's system (prefers-color-scheme). The admin
	 * preview fixes the scheme instead, so both color sets can be checked on any system.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @param string|null          $scheme   Null for the site, "light" or "dark" for the preview.
	 */
	public static function css( array $settings, ?string $scheme = null ): string {
		$layout = $settings['layout'];
		$radius = self::RADII[ $layout['radius'] ] ?? self::RADII['medium'];

		$css = '#cc-main{' . self::declarations(
			array_merge(
				self::properties( $layout['colors']['light'] ),
				array(
					'--cc-modal-border-radius' => $radius[0],
					'--cc-btn-border-radius'   => $radius[1],
				)
			)
		) . '}';

		// Not via --cc-font-family: a custom property set to "inherit" inherits the property
		// (the library's system font stack), not the font. Only #cc-main uses the variable;
		// everything inside inherits from it.
		if ( $layout['inherit_font'] ) {
			$css .= '#cc-main{font-family:inherit}';
		}

		$css .= self::OWN_ELEMENTS . '{' . self::declarations( self::own_properties( $layout['colors']['light'], $radius[1] ) ) . '}';

		if ( ! $layout['dark_mode'] || 'light' === $scheme ) {
			return $css;
		}

		$dark = '#cc-main{color-scheme:dark;' . self::declarations( self::properties( $layout['colors']['dark'] ) ) . '}'
			. self::OWN_ELEMENTS . '{' . self::declarations( self::own_properties( $layout['colors']['dark'], $radius[1] ) ) . '}';

		return $css . ( 'dark' === $scheme ? $dark : '@media (prefers-color-scheme:dark){' . $dark . '}' );
	}

	/**
	 * Colors for the embed placeholders, which are separate documents (srcdoc) and cannot
	 * use the CSS of the page.
	 *
	 * @param array<string, mixed> $settings Sanitized settings.
	 * @return array{light: array<string, string>, dark: array<string, string>|null, radius: string}
	 */
	public static function placeholder( array $settings ): array {
		$layout = $settings['layout'];

		return array(
			'light'  => self::placeholder_colors( $layout['colors']['light'] ),
			'dark'   => $layout['dark_mode'] ? self::placeholder_colors( $layout['colors']['dark'] ) : null,
			'radius' => ( self::RADII[ $layout['radius'] ] ?? self::RADII['medium'] )[1],
		);
	}

	/**
	 * Library properties of one color scheme.
	 *
	 * @param array<string, string> $c Colors (background, text, accent, accent_text, secondary).
	 * @return array<string, string>
	 */
	private static function properties( array $c ): array {
		$bg     = $c['background'];
		$text   = $c['text'];
		$block  = self::mix( $bg, $text, 0.05 );
		$hover  = self::mix( $bg, $text, 0.08 );
		$track  = self::mix( $bg, $text, 0.15 );
		$second = self::mix( $c['secondary'], $text, 0.1 );
		$open   = self::mix( $bg, $text, 0.12 );
		// Descriptions and the footer: on the background, the category blocks and the footer.
		$muted = self::muted( $text, $bg, array( $bg, $block, $hover, $open, $c['secondary'] ) );

		return array(
			'--cc-bg'                                      => $bg,
			'--cc-primary-color'                           => $text,
			'--cc-secondary-color'                         => $muted,
			'--cc-link-color'                              => $c['accent'],
			'--cc-btn-primary-bg'                          => $c['accent'],
			'--cc-btn-primary-color'                       => $c['accent_text'],
			'--cc-btn-primary-border-color'                => $c['accent'],
			'--cc-btn-primary-hover-bg'                    => self::shade( $c['accent'] ),
			'--cc-btn-primary-hover-color'                 => $c['accent_text'],
			'--cc-btn-primary-hover-border-color'          => self::shade( $c['accent'] ),
			'--cc-btn-secondary-bg'                        => $c['secondary'],
			'--cc-btn-secondary-color'                     => $text,
			'--cc-btn-secondary-border-color'              => $c['secondary'],
			'--cc-btn-secondary-hover-bg'                  => $second,
			'--cc-btn-secondary-hover-color'               => $text,
			'--cc-btn-secondary-hover-border-color'        => $second,
			'--cc-separator-border-color'                  => self::mix( $bg, $text, 0.07 ),
			'--cc-toggle-on-bg'                            => $c['accent'],
			'--cc-toggle-off-bg'                           => self::mix( $text, $bg, 0.45 ),
			'--cc-toggle-on-knob-bg'                       => $c['accent_text'],
			'--cc-toggle-off-knob-bg'                      => $bg,
			'--cc-toggle-enabled-icon-color'               => $c['accent_text'],
			'--cc-toggle-disabled-icon-color'              => $bg,
			'--cc-toggle-readonly-bg'                      => $track,
			'--cc-toggle-readonly-knob-bg'                 => $bg,
			'--cc-toggle-readonly-knob-icon-color'         => $track,
			'--cc-section-category-border'                 => $block,
			'--cc-cookie-category-block-bg'                => $block,
			'--cc-cookie-category-block-border'            => $block,
			'--cc-cookie-category-block-hover-bg'          => $hover,
			'--cc-cookie-category-block-hover-border'      => $hover,
			'--cc-cookie-category-expanded-block-hover-bg' => $open,
			'--cc-footer-bg'                               => $c['secondary'],
			'--cc-footer-color'                            => $muted,
			'--cc-footer-border-color'                     => $second,
			// The library sets these on :root as var(), resolved there with its own colors.
			'--cc-webkit-scrollbar-bg'                     => $track,
			'--cc-webkit-scrollbar-hover-bg'               => self::shade( $c['accent'] ),
		);
	}

	/**
	 * Secondary text color: the text color faded towards the background (like the library
	 * default), but only as far as it keeps 4.5:1 (WCAG AA) on every surface it is used on.
	 * If the text color itself falls short, the admin warns about that pair.
	 *
	 * @param string   $text     Text color.
	 * @param string   $bg       Background color.
	 * @param string[] $surfaces Colors the text is shown on.
	 */
	private static function muted( string $text, string $bg, array $surfaces ): string {
		for ( $step = 6; $step > 0; $step-- ) {
			$color    = self::mix( $text, $bg, $step * 0.05 );
			$contrast = min( array_map( static fn( string $surface ): float => self::contrast( $color, $surface ), $surfaces ) );

			if ( $contrast >= 4.5 ) {
				return $color;
			}
		}

		return $text;
	}

	/**
	 * Contrast ratio of two colors (WCAG 2.x).
	 *
	 * @param string $a Color #rrggbb.
	 * @param string $b Color #rrggbb.
	 */
	private static function contrast( string $a, string $b ): float {
		$values = array( self::luminance( $a ), self::luminance( $b ) );

		return ( max( $values ) + 0.05 ) / ( min( $values ) + 0.05 );
	}

	/**
	 * Properties of the plugin's own elements (frontend.scss).
	 *
	 * @param array<string, string> $c      Colors.
	 * @param string                $radius Button radius.
	 * @return array<string, string>
	 */
	private static function own_properties( array $c, string $radius ): array {
		return array(
			'--graphek-cc-bg'           => $c['background'],
			'--graphek-cc-text'         => $c['text'],
			'--graphek-cc-accent'       => $c['accent'],
			'--graphek-cc-accent-text'  => $c['accent_text'],
			'--graphek-cc-radius'       => $radius,
			'--graphek-cc-accent-hover' => self::shade( $c['accent'] ),
		);
	}

	/**
	 * Colors used in the placeholder document.
	 *
	 * @param array<string, string> $c Colors.
	 * @return array<string, string>
	 */
	private static function placeholder_colors( array $c ): array {
		return array(
			'background' => $c['background'],
			'text'       => $c['text'],
			'accent'     => $c['accent'],
			'accentText' => $c['accent_text'],
			'secondary'  => $c['secondary'],
		);
	}

	/**
	 * Hover color of a button: darker, or lighter for colors that are nearly black.
	 *
	 * @param string $hex Color.
	 */
	private static function shade( string $hex ): string {
		return self::luminance( $hex ) < 0.03 ? self::mix( $hex, '#ffffff', 0.2 ) : self::mix( $hex, '#000000', 0.2 );
	}

	/**
	 * Mixes two colors in sRGB.
	 *
	 * @param string $from   Color #rrggbb.
	 * @param string $to     Color #rrggbb.
	 * @param float  $amount Share of $to, 0 to 1.
	 */
	public static function mix( string $from, string $to, float $amount ): string {
		$a = self::rgb( $from );
		$b = self::rgb( $to );
		$c = '#';

		for ( $i = 0; $i < 3; $i++ ) {
			$c .= sprintf( '%02x', (int) round( $a[ $i ] + ( $b[ $i ] - $a[ $i ] ) * $amount ) );
		}

		return $c;
	}

	/**
	 * Relative luminance (WCAG 2.x).
	 *
	 * @param string $hex Color #rrggbb.
	 */
	public static function luminance( string $hex ): float {
		$channels = array_map(
			static function ( int $value ): float {
				$value /= 255;
				return $value <= 0.04045 ? $value / 12.92 : ( ( $value + 0.055 ) / 1.055 ) ** 2.4;
			},
			self::rgb( $hex )
		);

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * Channels of a #rrggbb color.
	 *
	 * @param string $hex Color.
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function rgb( string $hex ): array {
		return array(
			(int) hexdec( substr( $hex, 1, 2 ) ),
			(int) hexdec( substr( $hex, 3, 2 ) ),
			(int) hexdec( substr( $hex, 5, 2 ) ),
		);
	}

	/**
	 * Joins properties into declarations. Values are sanitized hex colors or fixed strings.
	 *
	 * @param array<string, string> $properties Properties.
	 */
	private static function declarations( array $properties ): string {
		$css = '';

		foreach ( $properties as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}

		return $css;
	}
}
