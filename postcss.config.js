/**
 * The PostCSS setup of wp-scripts plus one step: the stylesheet of CookieConsent uses rem.
 * Themes that set html { font-size: 62.5% } (e.g. OceanWP) would shrink the banner, so its
 * lengths are converted to px at build time.
 */
/* eslint-disable import/no-extraneous-dependencies -- Both are part of @wordpress/scripts. */
const presets = require( '@wordpress/postcss-plugins-preset' );
const cssnano = require( 'cssnano' );

const remToPx = {
	postcssPlugin: 'graphek-cc-rem-to-px',
	Once( root ) {
		if ( ! root.source.input.file?.includes( 'vanilla-cookieconsent' ) ) {
			return;
		}

		root.walkDecls( ( decl ) => {
			decl.value = decl.value.replace(
				/(\d*\.?\d+)rem\b/g,
				( match, rem ) => `${ rem * 16 }px`
			);
		} );
	},
};

module.exports = {
	plugins: [
		...presets,
		remToPx,
		...( process.env.NODE_ENV === 'production'
			? [
					cssnano( {
						preset: [
							'default',
							{ discardComments: { removeAll: true } },
						],
					} ),
				]
			: [] ),
	],
};
