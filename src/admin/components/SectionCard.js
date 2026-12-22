/**
 * Card of a group of settings: icon, heading and a sentence on what the group does.
 * Used for every box of the settings page except the category and service entries.
 */
import { Card, CardBody, CardHeader, Dashicon } from '@wordpress/components';
import { useId } from '@wordpress/element';

/**
 * @param {Object}               props                 Props.
 * @param {string}               props.icon            Dashicon.
 * @param {string}               props.title           Heading.
 * @param {string}               [props.description]   What the settings of the group do.
 * @param {import('react').Node} [props.actions]       Buttons at the right of the header.
 * @param {string}               [props.titleId]       ID of the heading, when others refer to it.
 * @param {string}               [props.bodyClassName] Class of the body (default: fields).
 * @param {boolean}              [props.isGroup]       Body is a group of fields named by the heading.
 * @param {string}               [props.className]     Additional class of the card.
 * @param {import('react').Node} props.children        Content.
 */
export default function SectionCard( {
	icon,
	title,
	description,
	actions,
	titleId,
	bodyClassName = 'graphek-cc-admin__fields',
	isGroup = true,
	className = '',
	children,
	...props
} ) {
	const ownId = useId();
	const headingId = titleId || ownId;

	return (
		<Card
			{ ...props }
			className={ `graphek-cc-admin__section ${ className }`.trim() }
		>
			<CardHeader className="graphek-cc-admin__section-header">
				<span className="graphek-cc-admin__section-icon">
					<Dashicon icon={ icon } aria-hidden="true" />
				</span>
				<div className="graphek-cc-admin__section-heading">
					<h2
						id={ headingId }
						className="graphek-cc-admin__card-title graphek-cc-admin__section-title"
					>
						{ title }
					</h2>
					{ description && (
						<p className="graphek-cc-admin__section-description">
							{ description }
						</p>
					) }
				</div>
				{ actions && (
					<div className="graphek-cc-admin__section-actions">
						{ actions }
					</div>
				) }
			</CardHeader>
			{ /* Screen readers name the group, so labels need not repeat it. */ }
			<CardBody
				className={ bodyClassName }
				role={ isGroup ? 'group' : undefined }
				aria-labelledby={ isGroup ? headingId : undefined }
			>
				{ children }
			</CardBody>
		</Card>
	);
}
