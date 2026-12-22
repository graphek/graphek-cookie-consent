/**
 * Icon of a service: brand icon on the brand color, or the initials of the name.
 * Decorative, because the name is always next to it.
 */
import { brandIcon, initials, isLight } from '../service-icons';

/**
 * Icon of a service.
 *
 * @param {Object} props      Props.
 * @param {string} props.id   Template ID.
 * @param {string} props.name Service name.
 */
export default function ServiceIcon( { id, name } ) {
	const icon = brandIcon( id );

	if ( ! icon ) {
		return (
			<span className="graphek-cc-service-icon" aria-hidden="true">
				{ initials( name ) }
			</span>
		);
	}

	return (
		<span
			className="graphek-cc-service-icon"
			style={ {
				background: icon.color,
				color: isLight( icon.color ) ? '#1e1e1e' : '#fff',
			} }
			aria-hidden="true"
		>
			<svg viewBox="0 0 24 24" width="18" height="18" focusable="false">
				<path d={ icon.path } fill="currentColor" />
			</svg>
		</span>
	);
}
