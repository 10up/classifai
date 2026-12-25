/**
 * WordPress dependencies
 */
import { TextareaControl } from '@wordpress/components';

/**
 * Internal dependencies
 */
import ExcerptGeneration from './ExcerptGeneration';

/**
 * Edit control of the excerpt field of the post summary, on WordPress 7.2+.
 *
 * @param {Object}   props                     DataForm control props.
 * @param {Object}   props.data                The edited post.
 * @param {Object}   props.field               The excerpt field.
 * @param {Function} props.onChange            Applies edits to the post.
 * @param {boolean}  props.hideLabelFromVision Whether to visually hide the label.
 * @return {React.JSX.Element} The excerpt control.
 */
export default function ExcerptField( {
	data,
	field,
	onChange,
	hideLabelFromVision,
} ) {
	return (
		<div className="editor-post-excerpt classifai-excerpt-generation">
			<TextareaControl
				__nextHasNoMarginBottom
				className="editor-post-excerpt__textarea"
				label={ field.label }
				placeholder={ field.placeholder }
				help={ field.description }
				hideLabelFromVision={ hideLabelFromVision }
				rows={ 4 }
				value={ field.getValue( { item: data } ) ?? '' }
				onChange={ ( value ) =>
					onChange( field.setValue( { item: data, value } ) )
				}
			/>
			<ExcerptGeneration />
		</div>
	);
}
