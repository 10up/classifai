<?php
/**
 * Tests for TextToSpeech REST permissions and audio meta handling.
 */

namespace Classifai\Tests\Features;

use Classifai\Tests\TestCase;
use Classifai\Features\TextToSpeech;
use WP_REST_Request;

/**
 * @group features
 * @coversDefaultClass \Classifai\Features\TextToSpeech
 */
class TextToSpeechTest extends TestCase {

	const OPTION = 'classifai_feature_text_to_speech_generation';

	public function tear_down() {
		delete_option( self::OPTION );
		unset( $GLOBALS['post'] );
		parent::tear_down();
	}

	/**
	 * Configure and enable the feature (Azure Speech provider) for the current user.
	 */
	private function enable_feature() {
		update_option(
			self::OPTION,
			[
				'status'                  => '1',
				'provider'                => 'ms_azure_text_to_speech',
				'ms_azure_text_to_speech' => [ 'authenticated' => true ],
				'roles'                   => [ 'administrator' => 'administrator' ],
				'post_types'              => [ 'post' => 'post' ],
			]
		);
	}

	/**
	 * @param mixed $post_id Post ID param.
	 * @return WP_REST_Request
	 */
	private function request( $post_id ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET', '/classifai/v1/synthesize-speech/' . $post_id );
		$request->set_param( 'id', $post_id );
		return $request;
	}

	/**
	 * @covers ::speech_synthesis_permissions_check
	 */
	public function test_denied_when_user_cannot_edit() {
		$post_id = self::factory()->post->create();
		$this->as_user_with_role( 'subscriber' );
		$this->enable_feature();

		$this->assertFalse( ( new TextToSpeech() )->speech_synthesis_permissions_check( $this->request( $post_id ) ) );
	}

	/**
	 * @covers ::speech_synthesis_permissions_check
	 */
	public function test_denied_for_unsupported_post_type() {
		$page_id = self::factory()->post->create( [ 'post_type' => 'page' ] );
		$this->as_user_with_role( 'administrator' );
		$this->enable_feature(); // Only 'post' is supported.

		$result = ( new TextToSpeech() )->speech_synthesis_permissions_check( $this->request( $page_id ) );
		$this->assertWPErrorCode( 'not_enabled', $result );
	}

	/**
	 * @covers ::speech_synthesis_permissions_check
	 */
	public function test_denied_when_feature_disabled() {
		$post_id = self::factory()->post->create();
		$this->as_user_with_role( 'administrator' );
		update_option( self::OPTION, [ 'status' => '0', 'post_types' => [ 'post' => 'post' ] ] );

		$result = ( new TextToSpeech() )->speech_synthesis_permissions_check( $this->request( $post_id ) );
		$this->assertWPErrorCode( 'not_enabled', $result );
	}

	/**
	 * @covers ::speech_synthesis_permissions_check
	 */
	public function test_allows_happy_path() {
		$post_id = self::factory()->post->create();
		$this->as_user_with_role( 'administrator' );
		$this->enable_feature();

		$this->assertTrue( ( new TextToSpeech() )->speech_synthesis_permissions_check( $this->request( $post_id ) ) );
	}

	/**
	 * The save handler writes the audio attachment ID and timestamp meta.
	 *
	 * @covers ::save
	 */
	public function test_save_writes_audio_meta() {
		$post_id = self::factory()->post->create();

		$attachment_id = ( new TextToSpeech() )->save( 'fake-audio-bytes', $post_id );

		$this->assertIsInt( $attachment_id );
		$this->assertSame( $attachment_id, (int) get_post_meta( $post_id, TextToSpeech::AUDIO_ID_KEY, true ) );
		$this->assertNotEmpty( get_post_meta( $post_id, TextToSpeech::AUDIO_TIMESTAMP_KEY, true ) );
	}

	/**
	 * Re-saving replaces the previously generated audio attachment.
	 *
	 * @covers ::save
	 */
	public function test_save_replaces_existing_audio() {
		$feature = new TextToSpeech();
		$post_id = self::factory()->post->create();

		$first  = $feature->save( 'first-audio', $post_id );
		$second = $feature->save( 'second-audio', $post_id );

		$this->assertNotSame( $first, $second );
		$this->assertSame( $second, (int) get_post_meta( $post_id, TextToSpeech::AUDIO_ID_KEY, true ) );
		$this->assertNull( get_post( $first ), 'The old audio attachment is deleted.' );
	}

	/**
	 * When the provider returns a cached attachment ID (content unchanged), the
	 * existing audio must be left intact rather than overwritten with the
	 * numeric ID coerced to a string.
	 *
	 * @covers ::generate_text_to_speech_audio
	 */
	public function test_cached_audio_is_not_overwritten() {
		$feature = new TextToSpeech();
		$post_id = self::factory()->post->create( [ 'post_content' => 'Some content to read.' ] );
		$this->as_user_with_role( 'administrator' );
		$this->enable_feature();

		// Seed a previously generated audio attachment.
		$attachment_id = $feature->save( 'real-audio-bytes', $post_id );
		$audio_file    = get_attached_file( $attachment_id );

		// Mark the saved content hash so the provider's cached branch is taken.
		update_post_meta( $post_id, TextToSpeech::AUDIO_HASH_KEY, md5( $feature->normalize_post_content( $post_id ) ) );

		$feature->generate_text_to_speech_audio( $post_id );

		// The attachment must be untouched: same ID, same file, same bytes.
		$this->assertSame( $attachment_id, (int) get_post_meta( $post_id, TextToSpeech::AUDIO_ID_KEY, true ) );
		$this->assertNotNull( get_post( $attachment_id ), 'The cached audio attachment is preserved.' );
		$this->assertSame( 'real-audio-bytes', file_get_contents( $audio_file ) );
	}

	/**
	 * The audio player is not shown on a password-protected post until the password is entered.
	 *
	 * @covers ::render_post_audio_controls
	 */
	public function test_audio_controls_hidden_when_password_required() {
		$this->enable_feature();

		$post_id = self::factory()->post->create( [ 'post_password' => 'secret' ] );
		( new TextToSpeech() )->save( 'fake-audio-bytes', $post_id );

		$this->go_to( get_permalink( $post_id ) );
		$GLOBALS['post'] = get_post( $post_id );
		$this->assertSame( 'content', ( new TextToSpeech() )->render_post_audio_controls( 'content' ) );

		// Simulate the visitor having entered the correct password.
		add_filter( 'post_password_required', '__return_false' );
		$this->assertStringContainsString( '<audio', ( new TextToSpeech() )->render_post_audio_controls( 'content' ) );
		remove_filter( 'post_password_required', '__return_false' );
	}

	/**
	 * Audio for a password-protected post is private, so core's REST media
	 * endpoints never hand its URL to visitors.
	 *
	 * @covers ::save
	 */
	public function test_audio_for_password_protected_post_is_hidden_from_rest() {
		$post_id  = self::factory()->post->create( [ 'post_password' => 'secret' ] );
		$audio_id = ( new TextToSpeech() )->save( 'fake-audio-bytes', $post_id );

		$this->assertSame( 'private', get_post( $audio_id )->post_status );
		$this->assertNotEmpty( wp_get_attachment_url( $audio_id ), 'The player still needs the file URL.' );

		wp_set_current_user( 0 );

		$single = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $audio_id ) );
		$this->assertSame( 401, $single->get_status() );

		$list = new WP_REST_Request( 'GET', '/wp/v2/media' );
		$list->set_param( 'parent', $post_id );
		$this->assertSame( [], rest_do_request( $list )->get_data() );
	}

	/**
	 * Audio for a post without a password keeps the default inherit status.
	 *
	 * @covers ::save
	 */
	public function test_audio_for_public_post_inherits_status() {
		$post_id  = self::factory()->post->create();
		$audio_id = ( new TextToSpeech() )->save( 'fake-audio-bytes', $post_id );

		$this->assertSame( 'inherit', get_post( $audio_id )->post_status );
	}

	/**
	 * Adding or removing a post's password hides or restores its audio for visitors.
	 *
	 * @covers ::sync_audio_visibility
	 */
	public function test_password_change_syncs_audio_visibility() {
		$feature  = new TextToSpeech();
		$post_id  = self::factory()->post->create();
		$audio_id = $feature->save( 'fake-audio-bytes', $post_id );

		add_action( 'post_updated', [ $feature, 'sync_audio_visibility' ], 10, 3 );

		wp_update_post(
			[
				'ID'            => $post_id,
				'post_password' => 'secret',
			]
		);
		$this->assertSame( 'private', get_post( $audio_id )->post_status );

		wp_update_post(
			[
				'ID'            => $post_id,
				'post_password' => '',
			]
		);
		$this->assertSame( 'inherit', get_post( $audio_id )->post_status );

		remove_action( 'post_updated', [ $feature, 'sync_audio_visibility' ], 10 );
	}

	/**
	 * Post content with a caption, and the text that should be read for it.
	 *
	 * @return array<string, array{string, string}>
	 */
	public function data_captions(): array {
		return [
			'image block'            => [
				'<!-- wp:image --><figure class="wp-block-image"><img src="a.jpg" alt="Alt text"/><figcaption class="wp-element-caption">A <em>caption</em></figcaption></figure><!-- /wp:image -->',
				'',
			],
			'linked image block'     => [
				'<!-- wp:image --><figure class="wp-block-image"><a href="https://example.org/"><img src="a.jpg" alt=""/></a><figcaption class="wp-element-caption">A caption</figcaption></figure><!-- /wp:image -->',
				'',
			],
			'gallery block'          => [
				'<!-- wp:gallery --><figure class="wp-block-gallery has-nested-images"><!-- wp:image --><figure class="wp-block-image"><img src="a.jpg" alt=""/><figcaption class="wp-element-caption">First</figcaption></figure><!-- /wp:image --><figcaption class="blocks-gallery-caption wp-element-caption">All of them</figcaption></figure><!-- /wp:gallery -->',
				'',
			],
			'classic editor caption' => [
				'[caption id="attachment_1" align="alignnone" width="300"]<img src="a.jpg" alt="Alt text" width="300" /> A caption[/caption]',
				'',
			],
			'table caption is kept'  => [
				'<!-- wp:table --><figure class="wp-block-table"><table><tbody><tr><td>Cell</td></tr></tbody></table><figcaption class="wp-element-caption">Sales in 2026</figcaption></figure><!-- /wp:table -->',
				'CellSales in 2026',
			],
		];
	}

	/**
	 * Image captions aren't read aloud, and the text around them is.
	 *
	 * @covers ::normalize_post_content
	 * @covers ::strip_image_captions
	 *
	 * @dataProvider data_captions
	 *
	 * @param string $content  Content with a caption.
	 * @param string $expected Text that should be read for it.
	 */
	public function test_image_captions_are_not_read( string $content, string $expected ) {
		$post_id = self::factory()->post->create(
			[
				'post_title'   => 'Title',
				'post_content' => '<p>Before.</p> ' . $content . ' <p>After.</p>',
			]
		);

		$text = ( new TextToSpeech() )->normalize_post_content( $post_id );

		$this->assertSame( trim( "Title. Before. {$expected}" ) . ' After.', preg_replace( '/\s+/', ' ', $text ) );
	}
}
