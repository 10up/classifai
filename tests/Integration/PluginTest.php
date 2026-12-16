<?php

namespace Classifai;

class PluginTest extends \WP_UnitTestCase {

	public $plugin;

	/**
	 * Option names involved in the v3 migration.
	 *
	 * @var string[]
	 */
	private $migration_options = [
		'classifai_v3_migration_completed',
		'classifai_display_v3_migration_notice',
		// Legacy options.
		'classifai_watson_nlu',
		'classifai_openai_embeddings',
		'classifai_openai_whisper',
		'classifai_openai_chatgpt',
		'classifai_azure_text_to_speech',
		'classifai_computer_vision',
		'classifai_openai_dalle',
		// v3 feature options.
		'classifai_feature_classification',
		'classifai_feature_title_generation',
		'classifai_feature_excerpt_generation',
		'classifai_feature_content_resizing',
		'classifai_feature_descriptive_text_generator',
		'classifai_feature_image_tags_generator',
		'classifai_feature_image_cropping',
		'classifai_feature_image_to_text_generator',
		'classifai_feature_pdf_to_text_generation',
		'classifai_feature_image_generation',
		'classifai_feature_audio_transcripts_generation',
		'classifai_feature_text_to_speech_generation',
	];

	function set_up() {
		parent::set_up();

		// Start each migration test from a clean slate.
		foreach ( $this->migration_options as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * @covers \Classifai\Plugin::maybe_migrate_to_v3
	 */
	public function test_migrate_with_no_legacy_options() {
		Plugin::get_instance()->maybe_migrate_to_v3();

		$this->assertTrue( get_option( 'classifai_v3_migration_completed' ) );
		$this->assertFalse( get_option( 'classifai_display_v3_migration_notice' ), 'No notice without a migration.' );
		$this->assertFalse( get_option( 'classifai_feature_classification' ), 'No feature options created.' );
	}

	/**
	 * Idempotency: once completed, the migration must not overwrite v3 options.
	 *
	 * @covers \Classifai\Plugin::maybe_migrate_to_v3
	 */
	public function test_migrate_is_idempotent() {
		update_option( 'classifai_v3_migration_completed', true, false );
		update_option( 'classifai_feature_classification', [ 'sentinel' => 'untouched' ] );
		// A legacy option is present but must be ignored because migration is done.
		update_option( 'classifai_watson_nlu', [ 'authenticated' => true ] );

		Plugin::get_instance()->maybe_migrate_to_v3();

		$this->assertSame(
			[ 'sentinel' => 'untouched' ],
			get_option( 'classifai_feature_classification' )
		);
	}

	/**
	 * @covers \Classifai\Plugin::maybe_migrate_to_v3
	 */
	public function test_migrate_watson_creates_classification_option() {
		update_option( 'classifai_watson_nlu', [ 'authenticated' => true ] );

		Plugin::get_instance()->maybe_migrate_to_v3();

		$this->assertIsArray( get_option( 'classifai_feature_classification' ) );
		$this->assertTrue( get_option( 'classifai_display_v3_migration_notice' ) );
	}

	/**
	 * @covers \Classifai\Plugin::maybe_migrate_to_v3
	 */
	public function test_migrate_chatgpt_creates_text_feature_options() {
		update_option( 'classifai_openai_chatgpt', [ 'authenticated' => true ] );

		Plugin::get_instance()->maybe_migrate_to_v3();

		$this->assertIsArray( get_option( 'classifai_feature_title_generation' ) );
		$this->assertIsArray( get_option( 'classifai_feature_excerpt_generation' ) );
		$this->assertIsArray( get_option( 'classifai_feature_content_resizing' ) );
	}

	/**
	 * @covers \Classifai\Plugin::maybe_migrate_to_v3
	 */
	public function test_migrate_computer_vision_creates_image_feature_options() {
		update_option( 'classifai_computer_vision', [ 'authenticated' => true ] );

		Plugin::get_instance()->maybe_migrate_to_v3();

		$this->assertIsArray( get_option( 'classifai_feature_descriptive_text_generator' ) );
		$this->assertIsArray( get_option( 'classifai_feature_image_tags_generator' ) );
		$this->assertIsArray( get_option( 'classifai_feature_image_cropping' ) );
		$this->assertIsArray( get_option( 'classifai_feature_image_to_text_generator' ) );
		$this->assertIsArray( get_option( 'classifai_feature_pdf_to_text_generation' ) );
	}

	/**
	 * Legacy settings whose keys are renamed or nested differently in v3.
	 *
	 * Each case is `[ legacy option, legacy settings, v3 option, expected v3 values ]`,
	 * where expected values are keyed by a slash-separated path into the v3 option.
	 *
	 * @return array[]
	 */
	public function data_legacy_settings() {
		return [
			'Whisper'              => [
				'classifai_openai_whisper',
				[
					'enable_transcripts'   => '1',
					'api_key'              => 'whisper-key',
					'authenticated'        => true,
					'speech_to_text_roles' => [ 'editor' => 'editor' ],
				],
				'classifai_feature_audio_transcripts_generation',
				[
					'status'                 => '1',
					'provider'               => 'openai_whisper',
					'openai_whisper/api_key' => 'whisper-key',
					'roles'                  => [ 'editor' => 'editor' ],
				],
			],
			'OpenAI embeddings'    => [
				'classifai_openai_embeddings',
				[
					'enable_classification' => '1',
					'api_key'               => 'embeddings-key',
					'authenticated'         => true,
				],
				'classifai_feature_classification',
				[
					'status'                          => '1',
					'provider'                        => 'openai_embeddings',
					'openai_embeddings/api_key'       => 'embeddings-key',
					'openai_embeddings/authenticated' => true,
				],
			],
			'Azure text to speech' => [
				'classifai_azure_text_to_speech',
				[
					'enable_text_to_speech' => '1',
					'credentials'           => [
						'url'     => 'https://speech.example.org/',
						'api_key' => 'speech-key',
					],
					'authenticated'         => true,
					'post_types'            => [ 'page' => 'page' ],
				],
				'classifai_feature_text_to_speech_generation',
				[
					'status'                               => '1',
					'provider'                             => 'ms_azure_text_to_speech',
					'ms_azure_text_to_speech/endpoint_url' => 'https://speech.example.org/',
					'ms_azure_text_to_speech/api_key'      => 'speech-key',
					'post_types'                           => [ 'page' => 'page' ],
				],
			],
			'DALL-E'               => [
				'classifai_openai_dalle',
				[
					'enable_image_gen' => '1',
					'api_key'          => 'dalle-key',
					'authenticated'    => true,
					'number'           => 2,
					'size'             => '1024x1024',
				],
				'classifai_feature_image_generation',
				[
					'status'                        => '1',
					'provider'                      => 'openai_dalle',
					'openai_dalle/api_key'          => 'dalle-key',
					'openai_dalle/number_of_images' => 2,
					'openai_dalle/image_size'       => '1024x1024',
				],
			],
		];
	}

	/**
	 * Legacy credentials and settings end up under their v3 keys.
	 *
	 * @dataProvider data_legacy_settings
	 * @covers \Classifai\Plugin::maybe_migrate_to_v3
	 *
	 * @param string $legacy_option Legacy option name.
	 * @param array  $legacy        Legacy settings.
	 * @param string $v3_option     v3 feature option name.
	 * @param array  $expected      Expected v3 values by path.
	 */
	public function test_migrate_moves_legacy_settings_to_v3_keys( $legacy_option, $legacy, $v3_option, $expected ) {
		update_option( $legacy_option, $legacy );

		Plugin::get_instance()->maybe_migrate_to_v3();

		$migrated = get_option( $v3_option );

		foreach ( $expected as $path => $value ) {
			$actual = $migrated;
			foreach ( explode( '/', $path ) as $key ) {
				$actual = $actual[ $key ] ?? null;
			}

			$this->assertSame( $value, $actual, "v3 setting {$path}" );
		}
	}

	/**
	 * @covers \Classifai\Plugin::maybe_block_ai_crawlers
	 */
	public function test_block_ai_crawlers_disabled_by_default() {
		delete_option( 'classifai_settings' );

		$robots = "User-agent: *\nDisallow:\n";
		$this->assertSame( $robots, Plugin::get_instance()->maybe_block_ai_crawlers( $robots ) );
	}

	/**
	 * @covers \Classifai\Plugin::maybe_block_ai_crawlers
	 */
	public function test_block_ai_crawlers_when_enabled() {
		update_option( 'classifai_settings', [ 'block_ai_bots' => '1' ] );

		$output = Plugin::get_instance()->maybe_block_ai_crawlers( "User-agent: *\nDisallow:\n" );

		foreach ( [ 'GPTbot', 'ClaudeBot', 'CCBot', 'Google-Extended', 'Applebot-Extended', 'FacebookBot', 'Meta-ExternalAgent' ] as $bot ) {
			$this->assertStringContainsString( "User-agent: {$bot}", $output );
		}

		delete_option( 'classifai_settings' );
	}
}
