/**
 * Appearance settings and live preview in a full-screen modal, reachable from every tab:
 * settings on the left, the preview on the right. Changes stay in the unsaved state of
 * the settings page, so the preview also shows categories and services edited elsewhere.
 *
 * WordPress' Modal instead of a native <dialog>: the color pickers open popovers, which
 * would end up below a native modal's top layer.
 */
import { Button, Modal, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import LayoutTab from '../tabs/LayoutTab';
import Preview from './Preview';

/**
 * Button that opens the editor, and the editor.
 *
 * @param {Object}                                props             Props.
 * @param {Object}                                props.settings    Unsaved settings.
 * @param {(path: Array, value: unknown) => void} props.update      Changes a setting.
 * @param {string}                                props.language    Edited locale.
 * @param {(locale: string) => void}              props.setLanguage Changes the locale.
 * @param {boolean}                               props.isDirty     Unsaved changes exist.
 * @param {boolean}                               props.isSaving    Saving is running.
 * @param {() => void}                            props.onSave      Saves the settings.
 * @param {Object|null}                           props.notice      Result of the last save.
 */
export default function AppearanceEditor( {
	settings,
	update,
	language,
	setLanguage,
	isDirty,
	isSaving,
	onSave,
	notice,
} ) {
	const [ isOpen, setIsOpen ] = useState( false );

	return (
		<>
			<Button variant="secondary" onClick={ () => setIsOpen( true ) }>
				{ __( 'Preview and appearance', 'graphek-cookie-consent' ) }
			</Button>

			{ isOpen && (
				<Modal
					className="graphek-cc-appearance"
					title={ __(
						'Preview and appearance',
						'graphek-cookie-consent'
					) }
					isFullScreen
					onRequestClose={ () => setIsOpen( false ) }
					headerActions={
						<Button
							variant="primary"
							// aria-disabled instead of disabled: a disabled button loses the
							// focus, which would leave the modal (Esc and Tab stop working).
							aria-disabled={ isSaving || ! isDirty }
							onClick={ () => {
								if ( ! isSaving && isDirty ) {
									onSave();
								}
							} }
							isBusy={ isSaving }
						>
							{ __( 'Save settings', 'graphek-cookie-consent' ) }
						</Button>
					}
				>
					<div className="graphek-cc-appearance__root">
						{ /* The page's notice is hidden behind the modal. A success only
					counts until the next change. */ }
						{ notice &&
							( notice.status === 'error' || ! isDirty ) && (
								<Notice
									status={ notice.status }
									isDismissible={ false }
								>
									{ notice.message }
								</Notice>
							) }
						<div className="graphek-cc-appearance__body">
							<fieldset
								className="graphek-cc-appearance__sidebar"
								disabled={ isSaving }
							>
								<LayoutTab
									settings={ settings }
									update={ update }
								/>
							</fieldset>
							<div className="graphek-cc-appearance__preview">
								<Preview
									settings={ settings }
									language={ language }
									setLanguage={ setLanguage }
								/>
							</div>
						</div>
					</div>
				</Modal>
			) }
		</>
	);
}
