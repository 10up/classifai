/**
 * WordPress dependencies
 */
import { useSelect, useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { FormTokenField } from '@wordpress/components';

/**
 * Internal dependencies
 */
import { SettingsRow } from '../settings-row';
import { STORE_NAME } from '../../data/store';

/**
 * Component for selecting the ACF fields that are included in the
 * content sent to the AI provider.
 *
 * Field names can be entered manually even when ACF is not active, in
 * which case the values are read from post meta.
 *
 * @return {React.ReactElement} AcfFieldsSettings component.
 */
export const AcfFieldsSettings = () => {
	const featureSettings = useSelect( ( select ) =>
		select( STORE_NAME ).getFeatureSettings()
	);
	const { setFeatureSettings } = useDispatch( STORE_NAME );
	const { acfFields } = window.classifAISettings;
	const fieldOptions = acfFields ?? {};

	return (
		<SettingsRow
			label={ __( 'ACF fields', 'classifai' ) }
			description={ __(
				'Include values from Advanced Custom Fields in the content sent to the AI provider. Values are added as plain text, so only select fields that are safe to send to an external service.',
				'classifai'
			) }
			className="settings-acf-fields"
		>
			<FormTokenField
				label={ null }
				value={ featureSettings.acf_fields ?? [] }
				suggestions={ Object.keys( fieldOptions ) }
				onChange={ ( fields ) =>
					setFeatureSettings( { acf_fields: fields } )
				}
				displayTransform={ ( field ) => fieldOptions[ field ] ?? field }
				placeholder={ __( 'Add ACF field names', 'classifai' ) }
				__experimentalShowHowTo={ false }
				__nextHasNoMarginBottom
				__next40pxDefaultSize
			/>
		</SettingsRow>
	);
};
