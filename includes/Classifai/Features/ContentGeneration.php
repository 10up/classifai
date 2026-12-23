<?php
/**
 * Class ContentGeneration.
 *
 * @package Classifai
 */

namespace Classifai\Features;

use Classifai\Providers\Azure\OpenAI;
use Classifai\Providers\OpenAI\ChatGPT;
use Classifai\Providers\Localhost\Ollama;
use Classifai\Services\LanguageProcessing;
use Classifai\Features\QuickDraftIntegration;
use WP_REST_Server;
use WP_REST_Request;
use WP_Error;

use function Classifai\sanitize_prompts;
use function Classifai\get_asset_info;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ContentGeneration
 */
class ContentGeneration extends Feature {
	/**
	 * ID of the feature.
	 *
	 * @var string
	 */
	const ID = 'feature_content_generation';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->label = __( 'Content Generation', 'classifai' );

		// Contains all providers that are registered to the service.
		$this->provider_instances = $this->get_provider_instances( LanguageProcessing::get_service_providers() );

		// Contains just the providers this feature supports.
		$this->supported_providers = array(
			ChatGPT::ID => __( 'OpenAI ChatGPT', 'classifai' ),
			OpenAI::ID  => __( 'Azure OpenAI', 'classifai' ),
			Ollama::ID  => __( 'Ollama', 'classifai' ),
		);
	}

	/**
	 * Set up necessary hooks.
	 *
	 * We utilize this so we can register the REST route.
	 *
	 * @return void
	 */
	public function setup() {
		parent::setup();
		add_action( 'rest_api_init', array( $this, 'register_endpoints' ) );
	}

	/**
	 * Set up necessary hooks.
	 *
	 * @return void
	 */
	public function feature_setup() {
		add_action( 'enqueue_block_assets', array( $this, 'enqueue_editor_assets' ) );

		$quick_draft = new QuickDraftIntegration();
		$quick_draft->init();
	}

	/**
	 * Register any needed endpoints.
	 *
	 * @return void
	 */
	public function register_endpoints() {
		register_rest_route(
			'classifai/v1',
			'create-content',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_endpoint_callback' ),
				'permission_callback' => array( $this, 'create_content_permissions_check' ),
				'args'                => array(
					'id'           => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
						'description'       => esc_html__( 'Post ID where content should be stored.', 'classifai' ),
					),
					'summary'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
						'description'       => esc_html__( 'The summary that will be used to generate the full article.', 'classifai' ),
					),
					'title'        => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
						'validate_callback' => 'rest_validate_request_arg',
						'description'       => esc_html__( 'The title of the article.', 'classifai' ),
					),
					'conversation' => array(
						'type'        => 'object',
						'properties'  => array(
							'prompt'   => array(
								'type'              => 'string',
								'sanitize_callback' => 'wp_kses_post',
								'validate_callback' => 'rest_validate_request_arg',
								'description'       => esc_html__( 'The prompt a user sent.', 'classifai' ),
							),
							'response' => array(
								'type'              => 'string',
								'sanitize_callback' => 'wp_kses_post',
								'validate_callback' => 'rest_validate_request_arg',
								'description'       => esc_html__( 'The response from the assistant to the prompt.', 'classifai' ),
							),
						),
						'description' => esc_html__( 'Any previous conversation between a user and assistant.', 'classifai' ),
					),
				),
			)
		);
	}

	/**
	 * Check if a given request has access to create content.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 * @return WP_Error|bool
	 */
	public function create_content_permissions_check( WP_REST_Request $request ) {
		$post_id = $request->get_param( 'id' );

		// Ensure we have a logged in user that can edit the item.
		if ( empty( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		$post_type     = get_post_type( $post_id );
		$post_type_obj = get_post_type_object( $post_type );

		// Ensure the post type is allowed in REST endpoints.
		if ( ! $post_type || empty( $post_type_obj ) || empty( $post_type_obj->show_in_rest ) ) {
			return false;
		}

		// Ensure the feature is enabled. Also runs a user check.
		if ( ! $this->is_feature_enabled() ) {
			return new WP_Error( 'not_enabled', esc_html__( 'Content Generation is not currently enabled.', 'classifai' ) );
		}

		return true;
	}

	/**
	 * Generic request handler for all our custom routes.
	 *
	 * @param WP_REST_Request $request The full request object.
	 * @return \WP_REST_Response
	 */
	public function rest_endpoint_callback( WP_REST_Request $request ) {
		$route = $request->get_route();

		if ( strpos( $route, '/classifai/v1/create-content' ) === 0 ) {
			return rest_ensure_response(
				$this->run(
					$request->get_param( 'id' ),
					'create_content',
					array(
						'title'        => $request->get_param( 'title' ),
						'summary'      => $request->get_param( 'summary' ),
						'conversation' => $request->get_param( 'conversation' ),
					)
				)
			);
		}

		return parent::rest_endpoint_callback( $request );
	}

	/**
	 * Enqueue the editor scripts.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets() {
		global $post;

		if ( empty( $post ) || ! is_admin() ) {
			return;
		}

		wp_enqueue_script(
			'classifai-plugin-content-generation-js',
			CLASSIFAI_PLUGIN_URL . 'dist/classifai-plugin-content-generation.js',
			get_asset_info( 'classifai-plugin-content-generation', 'dependencies' ),
			get_asset_info( 'classifai-plugin-content-generation', 'version' ),
			true
		);
	}

	/**
	 * Get the description for the enable field.
	 *
	 * @return string
	 */
	public function get_enable_description(): string {
		return esc_html__( 'A sparkle icon will show in the bottom right corner in the block editor. Click on this to start the generation process.', 'classifai' );
	}

	/**
	 * Returns the default settings for the feature.
	 *
	 * @return array<mixed>
	 */
	public function get_feature_default_settings(): array {
		return array(
			'prompt'             => array(
				array(
					'title'    => esc_html__( 'ClassifAI default', 'classifai' ),
					'prompt'   => $this->get_prompt( 'default' ),
					'original' => 1,
				),
			),
			'post_types'         => array(
				'post' => 'post',
			),
			'provider'           => ChatGPT::ID,
			'enable_quick_draft' => false,
		);
	}

	/**
	 * Returns the settings for the feature.
	 *
	 * @param string|false $index The index of the setting to return.
	 * @return array|mixed
	 */
	public function get_settings( $index = false ) {
		$settings = parent::get_settings( $index );

		// Keep using the original prompt from the codebase to allow updates.
		if ( $settings && ! empty( $settings['prompt'] ) ) {
			foreach ( $settings['prompt'] as $key => $prompt ) {
				if ( 1 === intval( $prompt['original'] ) ) {
					$settings['prompt'][ $key ]['prompt'] = $this->get_prompt( 'default' );
					break;
				}
			}
		}

		return $settings;
	}

	/**
	 * Sanitizes the default feature settings.
	 *
	 * @param array<mixed> $new_settings Settings being saved.
	 * @return array<mixed>
	 */
	public function sanitize_default_feature_settings( array $new_settings ): array {
		$post_types = \Classifai\get_post_types_for_language_settings();

		$new_settings['prompt'] = sanitize_prompts( 'prompt', $new_settings );

		foreach ( $post_types as $post_type ) {
			if ( ! isset( $new_settings['post_types'][ $post_type->name ] ) ) {
				$new_settings['post_types'][ $post_type->name ] = '';
			} else {
				$new_settings['post_types'][ $post_type->name ] = sanitize_text_field( $new_settings['post_types'][ $post_type->name ] );
			}
		}

		// Sanitize Quick Draft setting.
		$new_settings['enable_quick_draft'] = isset( $new_settings['enable_quick_draft'] ) ? (bool) $new_settings['enable_quick_draft'] : false;

		return $new_settings;
	}
}
