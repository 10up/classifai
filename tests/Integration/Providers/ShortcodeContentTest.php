<?php
/**
 * Tests that providers keep the text around shortcodes in the content they send.
 */

namespace Classifai\Tests\Providers;

use Classifai\Providers\Azure\OpenAI;
use Classifai\Providers\Browser\ChromeAI;
use Classifai\Providers\GoogleAI\GeminiAPI;
use Classifai\Providers\Localhost\Ollama;
use Classifai\Providers\OpenAI\ChatGPT;
use Classifai\Providers\XAI\Grok;
use Classifai\Tests\TestCase;

/**
 * @group providers
 */
class ShortcodeContentTest extends TestCase {

	/**
	 * @dataProvider data_providers
	 *
	 * @param string $provider_class Provider class name.
	 * @param array  $args           Arguments between the post ID and the content.
	 */
	public function test_get_content_keeps_text_between_shortcodes( string $provider_class, array $args ) {
		$post_id  = self::factory()->post->create();
		$provider = new $provider_class();

		$content = $provider->get_content( $post_id, ...array_merge( $args, [ '[caption]First[/caption] Middle text [caption]Second[/caption] Tail' ] ) );

		$this->assertSame( 'First Middle text Second Tail', $content );
	}

	/**
	 * Providers that strip shortcodes from the content they send. Most take a return
	 * length and whether to use the title; Gemini and Ollama only take the latter.
	 *
	 * @return array<string, array{class-string, array}>
	 */
	public function data_providers(): array {
		return [
			'Azure OpenAI' => [ OpenAI::class, [ 0, false ] ],
			'Chrome AI'    => [ ChromeAI::class, [ 0, false ] ],
			'Gemini'       => [ GeminiAPI::class, [ false ] ],
			'Grok'         => [ Grok::class, [ 0, false ] ],
			'Ollama'       => [ Ollama::class, [ false ] ],
			'ChatGPT'      => [ ChatGPT::class, [ 0, false ] ],
		];
	}
}
