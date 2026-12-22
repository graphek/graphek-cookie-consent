/**
 * Color setting: swatch button with a color picker in a popover.
 */
import {
	BaseControl,
	Button,
	ColorIndicator,
	ColorPicker,
	Dropdown,
} from '@wordpress/components';
import { useId } from '@wordpress/element';

export default function ColorField( { label, help, value, onChange } ) {
	const id = useId();

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ id }
			label={ label }
			help={ help }
		>
			<Dropdown
				popoverProps={ { placement: 'bottom-start' } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						id={ id }
						className="graphek-cc-admin__color"
						variant="secondary"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						// The label names the button; the value is announced as description.
						aria-describedby={
							help
								? `${ id }-value ${ id }__help`
								: `${ id }-value`
						}
					>
						<ColorIndicator colorValue={ value } />
						<code id={ `${ id }-value` }>{ value }</code>
					</Button>
				) }
				renderContent={ () => (
					<ColorPicker
						color={ value }
						enableAlpha={ false }
						onChange={ ( color ) =>
							onChange( color.slice( 0, 7 ).toLowerCase() )
						}
					/>
				) }
			/>
		</BaseControl>
	);
}
