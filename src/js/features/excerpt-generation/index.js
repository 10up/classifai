/**
 * WordPress dependencies
 */
import { __experimentalPluginPostExcerpt as PluginPostExcerpt } from '@wordpress/edit-post'; // eslint-disable-line @wordpress/no-unsafe-wp-apis
import { registerPlugin } from '@wordpress/plugins';
import { useCommand } from '@wordpress/commands';
import { pencil } from '@wordpress/icons';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import ExcerptGeneration from './components/ExcerptGeneration';
import ExcerptField from './components/ExcerptField';
import PostExcerptForm from './components/PostExcerptForm';
import MaybeExcerptPrePublishPanel from './components/MaybeExcerptPrePublishPanel';
import { useExcerptGeneration } from './components/useExcerptGeneration';

// On WordPress 7.2+, the `classifai/excerpt-field` script module renders this
// control for the excerpt field of the post summary.
window.classifai = window.classifai || {};
window.classifai.excerptGeneration = { ExcerptField };

/**
 * Registers the "Generate excerpt" command.
 *
 * @return {null} Nothing is rendered.
 */
const ExcerptGenerationCommand = () => {
	const { handleGenerate } = useExcerptGeneration();

	useCommand( {
		name: 'classifai/generate-excerpt',
		label: __( 'ClassifAI: Generate excerpt', 'classifai' ),
		icon: pencil,
		callback: ( { close } ) => {
			close();
			handleGenerate();
		},
	} );

	return null;
};

/**
 * Plugin component that adds a generate button to the excerpt panel.
 */
const ExcerptGenerationPlugin = () => {
	// __experimentalPluginPostExcerpt from @wordpress/edit-post is a function
	// that returns the component (or null in site editor)
	const PluginExcerptComponent = PluginPostExcerpt();

	// If we're in the site editor, the function returns null
	if ( ! PluginExcerptComponent ) {
		return null;
	}

	// On WordPress 7.2+, the excerpt panel and its PluginPostExcerpt slot are
	// no longer rendered: the fill below renders nothing there, and the
	// button is rendered by the ExcerptField control instead.
	return (
		<>
			<ExcerptGenerationCommand />
			<PluginExcerptComponent className="classifai-excerpt-generation">
				<ExcerptGeneration />
			</PluginExcerptComponent>
			<MaybeExcerptPrePublishPanel>
				<PostExcerptForm />
			</MaybeExcerptPrePublishPanel>
		</>
	);
};

registerPlugin( 'classifai-excerpt-generation', {
	render: ExcerptGenerationPlugin,
} );
