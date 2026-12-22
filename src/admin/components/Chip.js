/**
 * Small labels: status of the banner and of a service, category of a service.
 */
import { Dashicon } from '@wordpress/components';

/**
 * Label with a colored dot or an icon. The text carries the meaning, color and icon
 * only repeat it.
 *
 * @param {Object}               props             Props.
 * @param {string}               [props.tone]      Color: neutral, warning or a category color (tones.js).
 * @param {string}               [props.icon]      Dashicon instead of the dot.
 * @param {string}               [props.className] Additional class.
 * @param {import('react').Node} props.children    Text.
 */
export default function Chip( {
	tone = 'neutral',
	icon,
	className = '',
	children,
} ) {
	return (
		<span
			className={ `graphek-cc-admin__chip graphek-cc-tone--${ tone } ${ className }`.trim() }
		>
			{ icon ? (
				<Dashicon icon={ icon } size={ 14 } aria-hidden="true" />
			) : (
				<span
					className="graphek-cc-admin__chip-dot"
					aria-hidden="true"
				/>
			) }
			{ children }
		</span>
	);
}
