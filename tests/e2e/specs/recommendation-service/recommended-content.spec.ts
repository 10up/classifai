import { test, expect } from '../../fixtures/test';

test.describe( '[Recommendation Service] Recommended Content Tests', () => {
	test.beforeAll( async ( { browser, requestUtils } ) => {
		try {
			await requestUtils.deactivatePlugin( 'classic-editor' );
		} catch {
			// noop
		}
		const page = await browser.newPage();
		await page.goto( '/wp-admin/profile.php' );
		const optOuts = page.locator(
			'input[name="classifai_opted_out_features[]"]'
		);
		const count = await optOuts.count();
		let anyChecked = false;
		for ( let i = 0; i < count; i++ ) {
			const cb = optOuts.nth( i );
			if ( await cb.isChecked() ) {
				await cb.uncheck();
				anyChecked = true;
			}
		}
		if ( anyChecked ) {
			await page.locator( '#submit' ).click();
		}
		await page.close();
	} );

	test( 'Can save OpenAI Embedding settings', async ( {
		classifaiUtils,
		page,
	} ) => {
		await classifaiUtils.visitFeatureSettings(
			'content_recommendation/feature_recommended_content'
		);
		await classifaiUtils.enableFeature();
		await classifaiUtils.selectProvider( 'openai_embeddings' );
		await page.locator( '#openai_api_key' ).fill( 'password' );
		await page.locator( '#embedding-threshold' ).fill( '50' );

		await classifaiUtils.allowFeatureToAdmin();
		await classifaiUtils.saveFeatureSettings();

		// The saved settings are shown again after a reload.
		await page.reload();
		await expect(
			page.locator(
				'.classifai-enable-feature-toggle input[type="checkbox"]'
			)
		).toBeChecked();
		await expect( page.locator( '#embedding-threshold' ) ).toHaveValue(
			'50'
		);
	} );
} );
