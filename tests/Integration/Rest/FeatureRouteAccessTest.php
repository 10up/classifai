<?php
/**
 * Access rules of the feature REST routes, dispatched through the REST server.
 *
 * @package classifai
 */

namespace Classifai\Tests\Rest;

use Classifai\Features\AudioTranscriptsGeneration;
use Classifai\Features\ContentGeneration;
use Classifai\Features\ContentResizing;
use Classifai\Features\DescriptiveTextGenerator;
use Classifai\Features\ExcerptGeneration;
use Classifai\Features\ImageCropping;
use Classifai\Features\ImageGeneration;
use Classifai\Features\ImageTagsGenerator;
use Classifai\Features\ImageTextExtraction;
use Classifai\Features\KeyTakeaways;
use Classifai\Features\Moderation;
use Classifai\Features\PDFTextExtraction;
use Classifai\Features\QuickDraftIntegration;
use Classifai\Tests\TestCase;
use WP_Error;
use WP_REST_Request;

/**
 * Checks who can call each feature route under `classifai/v1`.
 *
 * Every case configures the feature fully and changes one thing (the user,
 * the allowed roles, the status or the provider credentials), so a denied
 * case can only pass because of the rule it names. The allowed case proves
 * the same setup reaches the feature: the provider call is short-circuited
 * with `classifai_pre_fetch_feature_response`, which returns a marker error.
 *
 * The routes for title generation, text to speech and settings are covered by
 * `TitleGenerationTest`, `TextToSpeechTest` and `SettingsTest`.
 *
 * @group rest
 */
class FeatureRouteAccessTest extends TestCase {

	/**
	 * Error code returned once a request has reached the feature.
	 *
	 * @var string
	 */
	const REACHED = 'classifai_test_reached';

	/**
	 * Option names written by the tests, deleted on tear down.
	 *
	 * @var string[]
	 */
	private $options = array();

	/**
	 * Whether the test rebuilt the REST server with an extra route.
	 *
	 * @var bool
	 */
	private $rebuilt_server = false;

	/**
	 * Tear down: delete the feature options written by the test, and drop a
	 * rebuilt REST server so later tests don't see the extra route.
	 */
	public function tear_down() {
		if ( $this->rebuilt_server ) {
			$GLOBALS['wp_rest_server'] = null;
			$this->rebuilt_server      = false;
		}

		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		$this->options = array();

		parent::tear_down();
	}

	/**
	 * The routes under test.
	 *
	 * `object` is what the route acts on: a post, an attachment, a comment, or
	 * nothing. `feature` is the class whose settings gate the route. `id_param`
	 * marks routes that take the post ID as a body parameter, not in the path.
	 *
	 * @return array[] Route definitions keyed by route name.
	 */
	private static function routes(): array {
		return array(
			'key-takeaways'        => array(
				'feature'  => KeyTakeaways::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'GET',
				'path'     => '/classifai/v1/key-takeaways/%d',
				'object'   => 'post',
				'params'   => array(),
			),
			'generate-excerpt'     => array(
				'feature'  => ExcerptGeneration::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'GET',
				'path'     => '/classifai/v1/generate-excerpt/%d',
				'object'   => 'post',
				'params'   => array(),
			),
			'create-content'       => array(
				'feature'  => ContentGeneration::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'POST',
				'path'     => '/classifai/v1/create-content',
				'object'   => 'post',
				'params'   => array( 'summary' => 'A short summary.' ),
				'id_param' => true,
			),
			'resize-content'       => array(
				'feature'  => ContentResizing::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'POST',
				'path'     => '/classifai/v1/resize-content',
				'object'   => 'post',
				'params'   => array(
					'content'     => 'Some content.',
					'resize_type' => 'expand',
				),
				'id_param' => true,
			),
			'smart-crop'           => array(
				'feature'  => ImageCropping::class,
				'provider' => 'ms_computer_vision',
				'method'   => 'GET',
				'path'     => '/classifai/v1/smart-crop/%d',
				'object'   => 'attachment',
				'params'   => array(),
			),
			'alt-tags'             => array(
				'feature'  => DescriptiveTextGenerator::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'GET',
				'path'     => '/classifai/v1/alt-tags/%d',
				'object'   => 'attachment',
				'params'   => array(),
			),
			'ocr'                  => array(
				'feature'  => ImageTextExtraction::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'GET',
				'path'     => '/classifai/v1/ocr/%d',
				'object'   => 'attachment',
				'params'   => array(),
			),
			'read-pdf'             => array(
				'feature'  => PDFTextExtraction::class,
				'provider' => 'ms_computer_vision',
				'method'   => 'GET',
				'path'     => '/classifai/v1/read-pdf/%d',
				'object'   => 'attachment',
				'params'   => array(),
			),
			'generate-transcript'  => array(
				'feature'  => AudioTranscriptsGeneration::class,
				'provider' => 'openai_whisper',
				'method'   => 'GET',
				'path'     => '/classifai/v1/generate-transcript/%d',
				'object'   => 'attachment',
				'params'   => array(),
			),
			'image-tags'           => array(
				'feature'  => ImageTagsGenerator::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'GET',
				'path'     => '/classifai/v1/image-tags/%d',
				'object'   => 'attachment',
				'params'   => array(),
				'settings' => array( 'tag_taxonomy' => 'post_tag' ),
			),
			'generate-image'       => array(
				'feature'  => ImageGeneration::class,
				'provider' => 'openai_dalle',
				'method'   => 'GET',
				'path'     => '/classifai/v1/generate-image',
				'object'   => 'none',
				'params'   => array( 'prompt' => 'A lighthouse at dusk' ),
			),
			'moderate'             => array(
				'feature'  => Moderation::class,
				'provider' => 'openai_moderation',
				'method'   => 'GET',
				'path'     => '/classifai/v1/moderate/%d',
				'object'   => 'comment',
				'params'   => array( 'type' => 'comment' ),
			),
			'quick-draft-generate' => array(
				'feature'  => ContentGeneration::class,
				'provider' => 'openai_chatgpt',
				'method'   => 'POST',
				'path'     => '/classifai/v1/quick-draft-generate',
				'object'   => 'none',
				'params'   => array(
					'title'   => 'A title',
					'content' => 'Some notes.',
				),
			),
		);
	}

	/**
	 * Every route with every case that applies to it.
	 *
	 * Each case is `[ route, case, expected status, expected error code ]`.
	 * `not_enabled` errors carry no HTTP status, so only their code is checked.
	 *
	 * @return array[]
	 */
	public function data_route_cases(): array {
		$cases = array();

		foreach ( self::routes() as $route => $definition ) {
			$object = $definition['object'];

			// Logged out: routes that check an object cap or `edit_posts` first answer 401.
			if ( 'generate-image' === $route ) {
				$cases[ "$route: logged out" ] = array( $route, 'logged_out', null, 'not_enabled' );
			} else {
				$cases[ "$route: logged out" ] = array( $route, 'logged_out', 401, 'rest_forbidden' );
			}

			$cases[ "$route: role not allowed" ] = array( $route, 'role_not_allowed', null, 'not_enabled' );

			if ( 'none' !== $object ) {
				$cases[ "$route: allowed role, cannot edit the item" ] = array( $route, 'cannot_edit_item', 403, 'rest_forbidden' );
			}

			if ( 'quick-draft-generate' === $route ) {
				$cases[ "$route: allowed role, cannot create posts" ] = array( $route, 'cannot_edit_posts', 403, 'rest_forbidden' );
			}

			if ( 'attachment' === $object ) {
				$cases[ "$route: allowed role, cannot upload files" ] = array( $route, 'cannot_upload', 403, 'rest_forbidden' );
			}

			if ( 'generate-image' === $route ) {
				$cases[ "$route: allowed role, cannot upload files" ] = array( $route, 'cannot_upload', null, 'not_enabled' );
			}

			$cases[ "$route: feature turned off" ]      = array( $route, 'feature_off', null, 'not_enabled' );
			$cases[ "$route: provider not configured" ] = array( $route, 'not_configured', null, 'not_enabled' );
			$cases[ "$route: allowed user" ]            = array( $route, 'allowed', null, self::REACHED );
		}

		return $cases;
	}

	/**
	 * Each route lets through only users the feature allows, who can act on the item.
	 *
	 * @dataProvider data_route_cases
	 *
	 * @param string   $route    Route name, a key of routes().
	 * @param string   $persona  Which single thing differs from the allowed setup.
	 * @param int|null $status   Expected HTTP status, or null to check the code only.
	 * @param string   $code     Expected error code.
	 */
	public function test_route_access( string $route, string $persona, $status, string $code ) {
		$definition = self::routes()[ $route ];

		$owner_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		switch ( $persona ) {
			case 'logged_out':
				$user_id = 0;
				break;
			case 'role_not_allowed':
				$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
				break;
			case 'cannot_edit_item':
				$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
				break;
			case 'cannot_upload':
				$user_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
				break;
			case 'cannot_edit_posts':
				$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
				break;
			default:
				$user_id = $owner_id;
		}

		// The contributor owns the attachment, so only the upload cap can stop it.
		$item_author = 'cannot_upload' === $persona ? $user_id : $owner_id;
		$item_id     = $this->create_item( $definition['object'], $item_author );

		$this->configure_feature( $definition, $persona );

		$reached = 0;
		add_filter(
			'classifai_pre_fetch_feature_response',
			static function () use ( &$reached ) {
				++$reached;
				return new WP_Error( self::REACHED, 'Reached the feature.' );
			}
		);

		if ( 'quick-draft-generate' === $route ) {
			// At runtime this route is registered by ContentGeneration::feature_setup(),
			// i.e. only in requests where the feature was enabled when the plugin
			// loaded. Register it here so its own permission callback is exercised.
			// The server is rebuilt so the route is added on `rest_api_init`, as core expects.
			add_action( 'rest_api_init', array( new QuickDraftIntegration(), 'register_endpoints' ) );
			$GLOBALS['wp_rest_server'] = null;
			$this->rebuilt_server      = true;
		}

		wp_set_current_user( $user_id );

		$response = rest_do_request( $this->build_request( $definition, $item_id ) );
		$data     = $response->get_data();

		$this->assertSame( $code, $data['code'] ?? null, sprintf( 'Unexpected result for "%s" as %s.', $route, $persona ) );

		if ( null !== $status ) {
			$this->assertSame( $status, $response->get_status() );
		}

		$this->assertSame( self::REACHED === $code ? 1 : 0, $reached, 'The feature runs only when access is granted.' );
	}

	/**
	 * Create the item a route acts on.
	 *
	 * @param string $type   One of post, attachment, comment or none.
	 * @param int    $author User ID of the item's author.
	 * @return int Item ID, or 0 when the route acts on nothing.
	 */
	private function create_item( string $type, int $author ): int {
		switch ( $type ) {
			case 'post':
				return self::factory()->post->create( array( 'post_author' => $author ) );
			case 'attachment':
				return self::factory()->attachment->create(
					array(
						'post_author'    => $author,
						'post_mime_type' => 'image/jpeg',
						'file'           => 'image.jpg',
					)
				);
			case 'comment':
				return self::factory()->comment->create(
					array(
						'comment_post_ID' => self::factory()->post->create( array( 'post_author' => $author ) ),
					)
				);
		}

		return 0;
	}

	/**
	 * Save the feature settings for a case.
	 *
	 * Roles are saved the way the settings screen saves them: every role is
	 * listed, with `'0'` for roles that are not allowed. Saving only the allowed
	 * roles is not enough, because missing roles are merged back from the defaults.
	 *
	 * @param array  $definition Route definition.
	 * @param string $persona    Case being set up.
	 */
	private function configure_feature( array $definition, string $persona ) {
		$feature = new $definition['feature']();
		$allowed = array( 'administrator', 'author', 'contributor' );

		if ( 'cannot_edit_posts' === $persona ) {
			$allowed[] = 'subscriber';
		}

		$roles = array();
		foreach ( array_keys( wp_roles()->get_names() ) as $role ) {
			$roles[ $role ] = in_array( $role, $allowed, true ) ? $role : '0';
		}

		$settings = array_merge(
			array(
				'status'                => 'feature_off' === $persona ? '0' : '1',
				'provider'              => $definition['provider'],
				'roles'                 => $roles,
				'users'                 => array(),
				$definition['provider'] => array(
					'api_key'       => 'test-key',
					'authenticated' => 'not_configured' !== $persona,
				),
			),
			$definition['settings'] ?? array()
		);

		update_option( $feature->get_option_name(), $settings );
		$this->options[] = $feature->get_option_name();
	}

	/**
	 * Build the request for a route.
	 *
	 * @param array $definition Route definition.
	 * @param int   $item_id    ID of the item the route acts on.
	 * @return WP_REST_Request
	 */
	private function build_request( array $definition, int $item_id ): WP_REST_Request {
		$path    = false !== strpos( $definition['path'], '%d' ) ? sprintf( $definition['path'], $item_id ) : $definition['path'];
		$request = new WP_REST_Request( $definition['method'], $path );
		$params  = $definition['params'];

		if ( ! empty( $definition['id_param'] ) ) {
			$params['id'] = $item_id;
		}

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}
}
