<?php
/**
 * Service definition for Language Processing
 *
 * @package Classifai
 */

namespace Classifai\Services;

/**
 * Language Processing Service.
 */
class LanguageProcessing extends Service {

	/**
	 * LanguageProcessing constructor.
	 */
	public function __construct() {
		parent::__construct(
			__( 'Language Processing', 'classifai' ),
			'language_processing',
			self::get_service_providers()
		);
	}

	/**
	 * Get service providers for Language Processing.
	 *
	 * @return array<mixed>
	 */
	public static function get_service_providers(): array {
		/**
		 * Filter the service providers for Language Processing service.
		 *
		 * @since 3.0.0
		 * @hook classifai_language_processing_service_providers
		 *
		 * @param array $providers Array of available providers for the service.
		 *
		 * @return array The filtered available providers.
		 */
		return apply_filters(
			'classifai_language_processing_service_providers',
			array(
				'Classifai\Providers\Azure\Speech',
				'Classifai\Providers\OpenAI\TextToSpeech',
				'Classifai\Providers\ElevenLabs\TextToSpeech',
				'Classifai\Providers\OpenAI\ChatGPT',
				'Classifai\Providers\OpenAI\Embeddings',
				'Classifai\Providers\OpenAI\Moderation',
				'Classifai\Providers\OpenAI\SpeechToText',
				'Classifai\Providers\ElevenLabs\SpeechToText',
				'Classifai\Providers\Watson\NLU',
				'Classifai\Providers\GoogleAI\GeminiAPI',
				'Classifai\Providers\Azure\OpenAI',
				'Classifai\Providers\AWS\AmazonPolly',
				'Classifai\Providers\Azure\Embeddings',
				'Classifai\Providers\Browser\ChromeAI',
				'Classifai\Providers\XAI\Grok',
				'Classifai\Providers\Localhost\Ollama',
				'Classifai\Providers\Localhost\OllamaEmbeddings',
			)
		);
	}
}
