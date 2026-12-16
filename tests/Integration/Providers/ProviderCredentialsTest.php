<?php
/**
 * Tests for how providers get the credentials they send.
 *
 * @package classifai
 */

namespace Classifai\Tests\Providers;

use Classifai\Features\ExcerptGeneration;
use Classifai\Providers\OpenAI\ChatGPT;
use Classifai\Tests\TestCase;
use WP_REST_Request;

/**
 * Providers read credentials through `Provider::get_credentials()`, which
 * keeps only the fields of the provider's profile and passes them through the
 * `classifai_provider_credentials_{$provider_id}` filter.
 *
 * @group providers
 * @coversDefaultClass \Classifai\Providers\Provider
 */
class ProviderCredentialsTest extends TestCase {

	/**
	 * Authorization headers sent to the chat completions endpoint.
	 *
	 * @var string[]
	 */
	private $auth_headers = array();

	/**
	 * Tear down: delete the feature option.
	 */
	public function tear_down() {
		delete_option( 'classifai_' . ExcerptGeneration::ID );
		$this->auth_headers = array();

		parent::tear_down();
	}

	/**
	 * The stored API key is what an excerpt request is sent with.
	 *
	 * @covers ::get_credentials
	 */
	public function test_request_uses_stored_api_key() {
		$this->generate_excerpt();

		$this->assertSame( array( 'Bearer stored-key' ), $this->auth_headers );
	}

	/**
	 * The credentials filter changes the key a real request is sent with.
	 *
	 * @covers ::get_credentials
	 */
	public function test_credentials_filter_changes_request_api_key() {
		add_filter(
			'classifai_provider_credentials_openai_chatgpt',
			static function ( $credentials, $feature_id ) {
				if ( ExcerptGeneration::ID === $feature_id ) {
					$credentials['api_key'] = 'filtered-key';
				}

				return $credentials;
			},
			10,
			2
		);

		$this->generate_excerpt();

		$this->assertSame( array( 'Bearer filtered-key' ), $this->auth_headers );
	}

	/**
	 * Generate an excerpt through the REST route as an administrator, with
	 * chat completions mocked and their Authorization header recorded.
	 */
	private function generate_excerpt() {
		$this->as_user_with_role( 'administrator' );
		$post_id = self::factory()->post->create( array( 'post_content' => 'Some post content to summarize.' ) );

		update_option(
			'classifai_' . ExcerptGeneration::ID,
			array(
				'status'    => '1',
				'provider'  => ChatGPT::ID,
				'roles'     => array( 'administrator' => 'administrator' ),
				ChatGPT::ID => array(
					'api_key'       => 'stored-key',
					'authenticated' => true,
				),
			)
		);

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) {
				if ( false === strpos( $url, 'api.openai.com/v1/chat/completions' ) ) {
					return $preempt;
				}

				$this->auth_headers[] = $args['headers']['Authorization'] ?? '';

				return $this->http_response( wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => 'An excerpt.' ) ) ) ) ) );
			},
			10,
			3
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/classifai/v1/generate-excerpt/' . $post_id ) );

		$this->assertSame( 'An excerpt.', $response->get_data() );
	}
}
