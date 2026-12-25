/**
 * A role that a feature doesn't allow gets none of the feature's editor
 * controls, while an allowed role on the same site does.
 *
 * The REST routes behind these controls are covered by PHPUnit
 * (`tests/Integration/Rest/FeatureRouteAccessTest.php`); this spec covers what
 * only a browser shows: the editor UI for a user logged in with that role.
 */

/**
 * External dependencies
 */
import type { Page } from '@playwright/test';

/**
 * Internal dependencies
 */
import { test, expect } from '../../fixtures/test';
import { ClassifAIUtils } from '../../fixtures/classifai-utils';
import { wpCli } from '../../utils/helpers';
import {
	Editor,
	// @ts-expect-error The package export points to missing src files, so load the published build.
} from '../../../../node_modules/@wordpress/e2e-test-utils-playwright/build/index.js';

const EDITOR_USER = {
	username: 'classifai-role-editor',
	email: 'classifai-role-editor@example.org',
	password: 'classifai-role-editor-pass',
};

const FEATURE_OPTIONS = [
	'classifai_feature_excerpt_generation',
	'classifai_feature_title_generation',
];

/**
 * Settings that turn a ChatGPT feature on for administrators only. Every role
 * is listed, with '0' for roles that are not allowed, as the settings screen
 * saves them.
 */
const ADMIN_ONLY_SETTINGS = JSON.stringify( {
	status: '1',
	provider: 'openai_chatgpt',
	openai_chatgpt: {
		api_key: 'password',
		authenticated: true,
	},
	roles: {
		administrator: 'administrator',
		editor: '0',
		author: '0',
		contributor: '0',
	},
	users: [],
	post_types: { post: 'post' },
} );

/**
 * Open a post in the block editor with the Post tab of the settings sidebar
 * and the excerpt panel open, and wait until the excerpt field is shown, so
 * the sidebar has rendered before anything is checked in it.
 *
 * @param page       Page of the logged-in user.
 * @param postEditor Editor utils bound to that page.
 * @param utils      ClassifAI utils bound to that page.
 * @param postId     Post to open.
 */
async function openExcerptPanel(
	page: Page,
	postEditor: Editor,
	utils: ClassifAIUtils,
	postId: number
): Promise< void > {
	await page.goto( `/wp-admin/post.php?post=${ postId }&action=edit` );
	await postEditor.setPreferences( 'core/edit-post', {
		welcomeGuide: false,
	} );
	await expect(
		page.getByRole( 'dialog', { name: 'Welcome to the editor' } )
	).toHaveCount( 0 );

	await postEditor.openDocumentSettingsSidebar();
	await utils.activatePostTab();
	await utils.openExcerptPanel();

	// Core's excerpt field, or ClassifAI's replacement when the feature is on.
	await expect(
		page.getByRole( 'textbox', { name: /excerpt/i } )
	).toBeVisible();
}

/** Option values before the spec ran, restored afterwards. */
const savedOptions: Record< string, string | null > = {};

/** One post per user, so neither sees the other's edit lock. */
let adminPostId: number;
let editorPostId: number;

test.describe( '[Admin] Feature access by role', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		try {
			await requestUtils.deactivatePlugin( 'classic-editor' );
		} catch {
			// noop
		}

		await requestUtils.createUser( {
			...EDITOR_USER,
			roles: [ 'editor' ],
		} );

		( { id: adminPostId } = await requestUtils.createPost( {
			title: 'Feature access by role: administrator',
			content: 'Some content for the role checks.',
			status: 'publish',
		} ) );
		( { id: editorPostId } = await requestUtils.createPost( {
			title: 'Feature access by role: editor',
			content: 'Some content for the role checks.',
			status: 'publish',
		} ) );

		for ( const option of FEATURE_OPTIONS ) {
			try {
				savedOptions[ option ] = wpCli( [
					'option',
					'get',
					option,
					'--format=json',
				] ).trim();
			} catch {
				savedOptions[ option ] = null;
			}

			wpCli( [
				'option',
				'update',
				option,
				ADMIN_ONLY_SETTINGS,
				'--format=json',
			] );
		}
	} );

	test.afterAll( async () => {
		for ( const option of FEATURE_OPTIONS ) {
			const saved = savedOptions[ option ];

			if ( saved ) {
				wpCli( [ 'option', 'update', option, saved, '--format=json' ] );
			} else {
				wpCli( [ 'option', 'delete', option ] );
			}
		}

		wpCli( [ 'user', 'delete', EDITOR_USER.username, '--yes' ] );
		wpCli( [
			'post',
			'delete',
			String( adminPostId ),
			String( editorPostId ),
			'--force',
		] );
	} );

	test( 'An editor does not get excerpt or title generation when only administrators are allowed', async ( {
		browser,
		classifaiUtils,
		editor,
		page: adminPage,
		requestUtils,
	} ) => {
		// The administrator sees both controls, so the features are on.
		await openExcerptPanel(
			adminPage,
			editor,
			classifaiUtils,
			adminPostId
		);
		await expect(
			adminPage.locator( '.classifai-excerpt-generation button' )
		).toBeVisible();
		await expect(
			adminPage.locator( '.classifai-post-status button.title' )
		).toBeVisible();

		// Log in as the editor in a separate browser context.
		const context = await browser.newContext( {
			storageState: { cookies: [], origins: [] },
		} );
		const page = await context.newPage();

		await page.goto( '/wp-login.php' );
		await page
			.getByLabel( 'Username or Email Address' )
			.fill( EDITOR_USER.username );
		await page
			.getByLabel( 'Password', { exact: true } )
			.fill( EDITOR_USER.password );
		await Promise.all( [
			page.waitForURL( '**/wp-admin/**' ),
			page.getByRole( 'button', { name: 'Log In' } ).click(),
		] );

		const editorRoleEditor = new Editor( { page } );
		const editorUtils = new ClassifAIUtils( {
			page,
			admin: classifaiUtils.admin,
			editor: editorRoleEditor,
			requestUtils,
		} );

		await openExcerptPanel(
			page,
			editorRoleEditor,
			editorUtils,
			editorPostId
		);

		await expect(
			page.locator( '.classifai-excerpt-generation button' )
		).toHaveCount( 0 );
		await expect(
			page.locator( '.classifai-post-status button.title' )
		).toHaveCount( 0 );

		await context.close();
	} );
} );
