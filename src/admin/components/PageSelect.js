/**
 * Searchable page select backed by the core REST API, so large sites do not have to
 * load every page up front.
 */
import apiFetch from '@wordpress/api-fetch';
import { ComboboxControl } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { addQueryArgs } from '@wordpress/url';

const toOption = ( page ) => ( {
	value: String( page.id ),
	label: page.title?.rendered
		? decodeEntities( page.title.rendered )
		: `#${ page.id }`,
} );

/**
 * Decodes HTML entities of rendered titles without interpreting markup.
 *
 * @param {string} html Rendered title.
 * @return {string} Plain text.
 */
function decodeEntities( html ) {
	const doc = new window.DOMParser().parseFromString( html, 'text/html' );
	return doc.documentElement.textContent || '';
}

export default function PageSelect( { label, help, value, onChange } ) {
	const [ options, setOptions ] = useState( [] );
	const [ selected, setSelected ] = useState( null );
	const [ isPublished, setIsPublished ] = useState( true );
	const timer = useRef();
	// Only the response to the latest search may update the options.
	const latestSearch = useRef( 0 );

	// Resolve the title of the stored page.
	useEffect( () => {
		let isCurrent = true;

		if ( ! value ) {
			setSelected( null );
			setIsPublished( true );
			return undefined;
		}

		// No warning until the new page is resolved.
		setIsPublished( true );

		apiFetch( {
			path: addQueryArgs( `/wp/v2/pages/${ value }`, {
				_fields: 'id,title,status',
				context: 'edit',
			} ),
		} )
			.then( ( page ) => {
				if ( isCurrent ) {
					setSelected( toOption( page ) );
					setIsPublished( page.status === 'publish' );
				}
			} )
			.catch( () => {
				if ( isCurrent ) {
					setSelected( {
						value: String( value ),
						label: `#${ value }`,
					} );
					setIsPublished( false );
				}
			} );

		return () => {
			isCurrent = false;
		};
	}, [ value ] );

	const search = ( term ) => {
		window.clearTimeout( timer.current );
		timer.current = window.setTimeout( () => {
			const requestId = ++latestSearch.current;
			apiFetch( {
				path: addQueryArgs( '/wp/v2/pages', {
					search: term,
					per_page: 20,
					orderby: term ? 'relevance' : 'title',
					order: 'asc',
					_fields: 'id,title',
				} ),
			} )
				.then( ( pages ) => {
					if ( requestId === latestSearch.current ) {
						setOptions( pages.map( toOption ) );
					}
				} )
				.catch( () => {
					if ( requestId === latestSearch.current ) {
						setOptions( [] );
					}
				} );
		}, 250 );
	};

	useEffect( () => {
		search( '' );
		return () => window.clearTimeout( timer.current );
	}, [] );

	const merged =
		selected && ! options.some( ( o ) => o.value === selected.value )
			? [ selected, ...options ]
			: options;

	return (
		<ComboboxControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ label }
			help={
				isPublished
					? help
					: __(
							'This page is not published or no longer exists, so it is not linked in the banner.',
							'graphek-cookie-consent'
						)
			}
			value={ value ? String( value ) : null }
			options={ merged }
			onFilterValueChange={ search }
			onChange={ ( next ) => onChange( next ? Number( next ) : 0 ) }
		/>
	);
}
