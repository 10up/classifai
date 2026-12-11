/**
 * Runs once before the E2E suite.
 *
 * Logs in as admin and saves the storage state every spec reuses, then resets
 * the site to a known state: default ClassifAI settings, pretty permalinks, the
 * HTTP mock active and the optional plugins inactive. The specs that need
 * Classic Editor, ElasticPress or WooCommerce activate it themselves.
 */

/**
 * External dependencies
 */
import { request } from '@playwright/test';
import type { FullConfig } from '@playwright/test';

/**
 * WordPress dependencies
 */
import { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

/**
 * Internal dependencies
 */
import { OPTIONAL_PLUGINS, wpCli } from '../utils/helpers';

async function globalSetup( config: FullConfig ) {
	const { storageState, baseURL } = config.projects[ 0 ].use;
	const storageStatePath =
		typeof storageState === 'string' ? storageState : undefined;

	const requestContext = await request.newContext( {
		baseURL,
	} );

	const requestUtils = new RequestUtils( requestContext, {
		storageStatePath,
	} );

	// Authenticate and save the storageState to disk.
	await requestUtils.setupRest();

	// wp-env activates every plugin it maps. The specs turn these on themselves,
	// so turn them off before the resets below run.
	for ( const plugin of OPTIONAL_PLUGINS ) {
		await requestUtils.deactivatePlugin( plugin );
	}

	// Reset ClassifAI feature options so each test run starts with default
	// provider settings, prompts, role permissions, etc.
	try {
		wpCli( [
			'db',
			'query',
			"DELETE FROM wp_options WHERE option_name LIKE 'classifai_feature_%' OR option_name = 'classifai_settings'",
		] );
	} catch ( err ) {
		// eslint-disable-next-line no-console
		console.warn( 'Failed to reset classifai options:', err );
	}

	// Force Classic Editor (when activated) to use the classic editor for all
	// posts. Without this the plugin defers to a per-user "block editor"
	// preference and `#content_ifr` never renders in our Classic Editor tests.
	try {
		wpCli( [ 'option', 'update', 'classic-editor-replace', 'classic' ] );
	} catch ( err ) {
		// eslint-disable-next-line no-console
		console.warn( 'Failed to set classic-editor-replace option:', err );
	}

	// Reset the test environment before running the tests.
	await Promise.all( [
		requestUtils.activateTheme( 'twentytwentyfive' ),
		requestUtils.activatePlugin( 'classifai-e2e-test-request-mock-plugin' ),
		requestUtils.deleteAllPosts(),
		requestUtils.deleteAllBlocks(),
		requestUtils.resetPreferences(),
	] );

	/*
	 * The Text to Speech and Key Takeaways specs open posts by path, such as
	 * /text-to-speech-test/, which needs pretty permalinks. permalink_structure
	 * isn't in /wp/v2/settings, so set it with WP-CLI.
	 */
	wpCli( [ 'rewrite', 'structure', '/%postname%/' ] );

	await requestContext.dispose();
}

export default globalSetup;
