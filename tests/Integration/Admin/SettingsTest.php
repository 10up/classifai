<?php
/**
 * Tests for the Admin Settings REST surface.
 */

namespace Classifai\Tests\Admin;

use Classifai\Tests\TestCase;
use Classifai\Admin\Settings;
use Classifai\Providers\CredentialObfuscator;

/**
 * @group admin
 * @coversDefaultClass \Classifai\Admin\Settings
 */
class SettingsTest extends TestCase {

	public function tear_down() {
		delete_option( 'classifai_feature_title_generation' );
		delete_option( 'classifai_settings' );
		parent::tear_down();
	}

	/**
	 * Raw API keys must never be exposed by get_settings(); they are obfuscated.
	 *
	 * @covers ::get_settings
	 */
	public function test_get_settings_obfuscates_credentials() {
		update_option(
			'classifai_feature_title_generation',
			[
				'status'         => '1',
				'provider'       => 'openai_chatgpt',
				'openai_chatgpt' => [
					'api_key'       => 'sk-realsecret1234567890',
					'authenticated' => true,
				],
			]
		);

		$settings = ( new Settings() )->get_settings();

		$this->assertArrayHasKey( 'feature_title_generation', $settings );
		$api_key = $settings['feature_title_generation']['openai_chatgpt']['api_key'];

		$this->assertTrue( CredentialObfuscator::is_obfuscated( $api_key ) );
		$this->assertStringNotContainsString(
			'sk-realsecret1234567890',
			wp_json_encode( $settings ),
			'The raw API key must never appear in the settings payload.'
		);
	}

	/**
	 * Saving the settings screen sends back the masked key it was shown; the
	 * stored key must be kept, and it is the one used to check the credentials.
	 *
	 * @covers ::update_settings_callback
	 */
	public function test_saving_masked_api_key_keeps_stored_key() {
		$this->as_user_with_role( 'administrator' );

		update_option(
			'classifai_feature_title_generation',
			[
				'status'         => '1',
				'provider'       => 'openai_chatgpt',
				'openai_chatgpt' => [
					'api_key'       => 'sk-realsecret1234567890',
					'authenticated' => true,
				],
			]
		);

		$auth_headers = [];
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$auth_headers ) {
				if ( false === strpos( $url, 'api.openai.com/v1/models' ) ) {
					return $preempt;
				}

				$auth_headers[] = $args['headers']['Authorization'] ?? '';

				return $this->http_response( wp_json_encode( [ 'data' => [] ] ) );
			},
			10,
			3
		);

		$shown = rest_do_request( new \WP_REST_Request( 'GET', '/classifai/v1/settings' ) )->get_data();
		$sent  = $shown['feature_title_generation'];
		$this->assertTrue( CredentialObfuscator::is_obfuscated( $sent['openai_chatgpt']['api_key'] ) );

		$request = new \WP_REST_Request( 'POST', '/classifai/v1/settings' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( [ 'settings' => [ 'feature_title_generation' => $sent ] ] ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'sk-realsecret1234567890', get_option( 'classifai_feature_title_generation' )['openai_chatgpt']['api_key'] );
		$this->assertSame( [ 'Bearer sk-realsecret1234567890' ], $auth_headers, 'The stored key is checked, not the masked one.' );
		$this->assertStringNotContainsString( 'sk-realsecret1234567890', wp_json_encode( $response->get_data() ) );
	}

	/**
	 * The registration screen gets a masked license key, and saving that masked
	 * value keeps (and validates) the stored key.
	 *
	 * @covers ::get_registration_settings_callback
	 * @covers ::update_registration_settings_callback
	 */
	public function test_license_key_is_masked_and_kept_on_save() {
		$this->as_user_with_role( 'administrator' );

		update_option(
			'classifai_settings',
			[
				'email'         => 'owner@example.org',
				'license_key'   => 'license-1234567890abcdef',
				'valid_license' => true,
			]
		);

		$validated = [];
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( &$validated ) {
				if ( false === strpos( $url, 'classifaiplugin.com/wp-json/classifai-theme/v1/validate-license' ) ) {
					return $preempt;
				}

				$validated[] = $args['body']['license_key'] ?? '';

				return $this->http_response( '{}' );
			},
			10,
			3
		);

		$shown = rest_do_request( new \WP_REST_Request( 'GET', '/classifai/v1/registration' ) )->get_data();
		$this->assertTrue( CredentialObfuscator::is_obfuscated( $shown['license_key'] ) );
		$this->assertStringNotContainsString( 'license-1234567890abcdef', wp_json_encode( $shown ) );

		$request = new \WP_REST_Request( 'POST', '/classifai/v1/registration' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				[
					'email'       => 'owner@example.org',
					'license_key' => $shown['license_key'],
				]
			)
		);
		rest_do_request( $request );

		$saved = get_option( 'classifai_settings' );
		$this->assertSame( 'license-1234567890abcdef', $saved['license_key'] );
		$this->assertTrue( $saved['valid_license'] );
		$this->assertSame( [ 'license-1234567890abcdef' ], $validated, 'The stored key is validated, not the masked one.' );
	}

	/**
	 * @covers ::get_settings_permissions_check
	 * @covers ::update_settings_permissions_check
	 */
	public function test_permission_checks() {
		$settings = new Settings();

		$this->as_user_with_role( 'administrator' );
		$this->assertTrue( $settings->get_settings_permissions_check() );
		$this->assertTrue( $settings->update_settings_permissions_check() );

		$this->as_user_with_role( 'subscriber' );
		$this->assertFalse( $settings->get_settings_permissions_check() );
		$this->assertFalse( $settings->update_settings_permissions_check() );
	}
}
