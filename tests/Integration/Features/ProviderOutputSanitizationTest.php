<?php
/**
 * Tests that provider output is cleaned before it is saved to post fields.
 *
 * @package classifai
 */

namespace Classifai\Tests\Features;

use Classifai\Admin\BulkActions;
use Classifai\Features\AudioTranscriptsGeneration;
use Classifai\Features\ContentGeneration;
use Classifai\Features\DescriptiveTextGenerator;
use Classifai\Features\ExcerptGeneration;
use Classifai\Features\ImageTextExtraction;
use Classifai\Features\PDFTextExtraction;
use Classifai\Features\QuickDraftIntegration;
use Classifai\Providers\Azure\ComputerVision;
use Classifai\Tests\TestCase;
use WP_REST_Request;

/**
 * Each test returns markup from the mocked provider API and checks what is
 * stored. The user is an administrator, who has `unfiltered_html` on a single
 * site, so core's content filters don't run on save and only the plugin's own
 * sanitizing is under test.
 *
 * @group features
 */
class ProviderOutputSanitizationTest extends TestCase {

	/**
	 * Markup returned by the mocked providers for plain-text fields.
	 *
	 * @var string
	 */
	const TEXT_MARKUP = '<strong>A dog</strong> on the <em>grass</em><script>document.title="changed"</script>';

	/**
	 * What a plain-text field keeps of TEXT_MARKUP.
	 *
	 * @var string
	 */
	const TEXT_CLEAN = 'A dog on the grass';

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
	 * Set up: run as an administrator.
	 */
	public function set_up() {
		parent::set_up();

		$this->as_user_with_role( 'administrator' );
	}

	/**
	 * Tear down: delete options, uploads and a rebuilt REST server.
	 */
	public function tear_down() {
		foreach ( $this->options as $option ) {
			delete_option( $option );
		}

		$this->options = array();

		if ( $this->rebuilt_server ) {
			$GLOBALS['wp_rest_server'] = null;
			$this->rebuilt_server      = false;
		}

		$this->remove_added_uploads();

		parent::tear_down();
	}

	/**
	 * Generated alt text, caption and description are saved as plain text.
	 *
	 * @covers \Classifai\Features\DescriptiveTextGenerator::save
	 */
	public function test_descriptive_text_is_saved_as_plain_text() {
		$image_id = $this->create_image();

		$this->enable_computer_vision(
			DescriptiveTextGenerator::class,
			array(
				'descriptive_text_fields' => array(
					'alt'         => 'alt',
					'caption'     => 'caption',
					'description' => 'description',
				),
			)
		);
		$this->mock_computer_vision(
			array(
				'captionResult' => array(
					'text'       => self::TEXT_MARKUP,
					'confidence' => 0.99,
				),
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/classifai/v1/alt-tags/' . $image_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( self::TEXT_CLEAN, get_post_meta( $image_id, '_wp_attachment_image_alt', true ), 'Alt text' );
		$this->assertSame( self::TEXT_CLEAN, get_post( $image_id )->post_excerpt, 'Caption' );
		$this->assertSame( self::TEXT_CLEAN, get_post( $image_id )->post_content, 'Description' );
	}

	/**
	 * Text read from an image is saved to the description as plain text.
	 *
	 * @covers \Classifai\Features\ImageTextExtraction::save
	 */
	public function test_image_text_is_saved_as_plain_text() {
		$image_id = $this->create_image();

		$this->enable_computer_vision( ImageTextExtraction::class );
		$this->mock_computer_vision(
			array(
				'readResult' => array(
					'blocks' => array(
						array(
							'lines' => array(
								array( 'text' => self::TEXT_MARKUP ),
							),
						),
					),
				),
			)
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/classifai/v1/ocr/' . $image_id ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( self::TEXT_CLEAN, get_post( $image_id )->post_content );
	}

	/**
	 * Text read from a PDF is saved to the description without markup, line breaks kept.
	 *
	 * @covers \Classifai\Features\PDFTextExtraction::save
	 */
	public function test_pdf_text_is_saved_without_markup() {
		$pdf_id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'application/pdf',
				'file'           => 'document.pdf',
			)
		);

		$this->enable_computer_vision( PDFTextExtraction::class );

		$result_url = 'http://e2e-test-image-processing.test/pdf-read-result/1';
		$this->mock_http(
			$this->http_response(
				wp_json_encode(
					array(
						'status'        => 'succeeded',
						'analyzeResult' => array(
							'readResults' => array(
								array(
									'lines' => array(
										array( 'text' => self::TEXT_MARKUP ),
										array( 'text' => "Second <b>line</b>\nthird line" ),
									),
								),
							),
						),
					)
				)
			),
			$result_url
		);

		( new ComputerVision( new PDFTextExtraction() ) )->do_read_cron( $result_url, $pdf_id );

		$this->assertSame( self::TEXT_CLEAN . " Second line\nthird line", get_post( $pdf_id )->post_content );
	}

	/**
	 * A transcript is saved without scripts or event handlers.
	 *
	 * @covers \Classifai\Features\AudioTranscriptsGeneration::add_transcription
	 */
	public function test_transcript_is_saved_through_kses() {
		$audio_id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/uploads/small-audio.mp3' );

		$this->enable_feature(
			AudioTranscriptsGeneration::class,
			'openai_whisper',
			array(
				'api_key'       => 'test-key',
				'authenticated' => true,
			)
		);
		$this->mock_http(
			$this->http_response( wp_json_encode( array( 'text' => 'Hello <span onclick="go()">there</span><script>document.title="changed"</script>' ) ) ),
			'api.openai.com/v1/audio/transcriptions'
		);

		$response = rest_do_request( new WP_REST_Request( 'GET', '/classifai/v1/generate-transcript/' . $audio_id ) );
		$content  = get_post( $audio_id )->post_content;

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'Hello', $content );
		$this->assertStringNotContainsString( '<script', $content );
		$this->assertStringNotContainsString( 'onclick', $content );
	}

	/**
	 * The excerpt bulk action saves the generated excerpt as plain text.
	 *
	 * The ChatGPT provider cleans the response; Gemini, Azure OpenAI, Grok and
	 * Ollama have their own code for this and are not covered here.
	 *
	 * @covers \Classifai\Providers\OpenAI\ChatGPT::generate_excerpt
	 */
	public function test_bulk_excerpt_is_saved_as_plain_text() {
		$post_id = self::factory()->post->create( array( 'post_content' => 'Some post content to summarize.' ) );

		$this->enable_feature(
			ExcerptGeneration::class,
			'openai_chatgpt',
			array(
				'api_key'       => 'test-key',
				'authenticated' => true,
			),
			array( 'post_types' => array( 'post' => 'post' ) )
		);
		$this->mock_chat_completion( self::TEXT_MARKUP );

		$bulk = new BulkActions();
		$bulk->register_language_processing_hooks();
		$bulk->language_processing_actions_handler( 'edit.php', ExcerptGeneration::ID, array( $post_id ) );

		$this->assertSame( self::TEXT_CLEAN, get_post( $post_id )->post_excerpt );
	}

	/**
	 * A Quick Draft is saved without scripts or event handlers, its paragraphs kept.
	 *
	 * Only the ChatGPT provider is covered; Azure OpenAI and Ollama have their
	 * own code for this.
	 *
	 * @covers \Classifai\Providers\OpenAI\ChatGPT::generate_content
	 */
	public function test_quick_draft_content_is_saved_through_kses() {
		$this->enable_feature(
			ContentGeneration::class,
			'openai_chatgpt',
			array(
				'api_key'       => 'test-key',
				'authenticated' => true,
			)
		);
		$this->mock_chat_completion( '<p>Generated <a href="https://example.org" onclick="go()">article</a>.</p><script>document.title="changed"</script>' );

		// At runtime the route exists only when the feature was enabled as the plugin loaded.
		add_action( 'rest_api_init', array( new QuickDraftIntegration(), 'register_endpoints' ) );
		$GLOBALS['wp_rest_server'] = null;
		$this->rebuilt_server      = true;

		$request = new WP_REST_Request( 'POST', '/classifai/v1/quick-draft-generate' );
		$request->set_param( 'title', 'Draft title' );
		$request->set_param( 'content', 'Some notes.' );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );

		$content = get_post( $response->get_data()['post_id'] )->post_content;

		$this->assertStringContainsString( '<p>Generated', $content );
		$this->assertStringNotContainsString( '<script', $content );
		$this->assertStringNotContainsString( 'onclick', $content );
	}

	/**
	 * Upload an image the Azure provider will accept.
	 *
	 * @return int Attachment ID.
	 */
	private function create_image(): int {
		return self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/33772.jpg' );
	}

	/**
	 * Enable a feature for administrators.
	 *
	 * @param string $feature_class     Feature class name.
	 * @param string $provider          Provider ID.
	 * @param array  $provider_settings Settings of that provider.
	 * @param array  $extra             Other feature settings.
	 */
	private function enable_feature( string $feature_class, string $provider, array $provider_settings, array $extra = array() ) {
		$feature = new $feature_class();

		update_option(
			$feature->get_option_name(),
			array_merge(
				array(
					'status'   => '1',
					'provider' => $provider,
					'roles'    => array( 'administrator' => 'administrator' ),
					$provider  => $provider_settings,
				),
				$extra
			)
		);

		$this->options[] = $feature->get_option_name();
	}

	/**
	 * Enable a feature with the Azure AI Vision provider.
	 *
	 * @param string $feature_class Feature class name.
	 * @param array  $extra         Other feature settings.
	 */
	private function enable_computer_vision( string $feature_class, array $extra = array() ) {
		$this->enable_feature(
			$feature_class,
			ComputerVision::ID,
			array(
				'endpoint_url'                     => 'http://e2e-test-image-processing.test/',
				'api_key'                          => 'test-key',
				'authenticated'                    => true,
				'descriptive_confidence_threshold' => 55,
			),
			$extra
		);

		// The test image has no public URL, so give the provider one.
		add_filter(
			'classifai_generate_image_alt_tags_source_url',
			static function () {
				return 'https://example.org/image.jpg';
			}
		);
	}

	/**
	 * Answer Azure AI Vision image analysis with the given result.
	 *
	 * @param array $result Analysis result.
	 */
	private function mock_computer_vision( array $result ) {
		$this->mock_http( $this->http_response( wp_json_encode( $result ) ), 'imageanalysis:analyze' );
	}

	/**
	 * Answer OpenAI chat completions with the given message.
	 *
	 * @param string $content Message content.
	 */
	private function mock_chat_completion( string $content ) {
		$this->mock_http(
			$this->http_response(
				wp_json_encode(
					array(
						'choices' => array(
							array(
								'message' => array( 'content' => $content ),
							),
						),
					)
				)
			),
			'api.openai.com/v1/chat/completions'
		);
	}
}
