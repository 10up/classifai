<?php
/**
 * Tests for the text to speech status AJAX handler.
 *
 * @package classifai
 */

namespace Classifai\Tests\Features;

use Classifai\Features\TextToSpeech;
use WPAjaxDieContinueException;
use WPAjaxDieStopException;
use WP_Ajax_UnitTestCase;

/**
 * The status handler is polled by the editor while audio is generated. It
 * reports the post's generation error and the audio controls, so it needs the
 * status nonce and `edit_post` on the post.
 *
 * The attachment status handlers (`classifai_get_read_status`,
 * `classifai_get_image_process_status`) read the ID with `filter_input()`,
 * which never sees `$_POST` set by a test, so they are not covered here.
 *
 * @group features
 * @group ajax
 * @coversDefaultClass \Classifai\Features\TextToSpeech
 */
class TextToSpeechAjaxTest extends WP_Ajax_UnitTestCase {

	/**
	 * Error message stored on the post, which only editors of the post may read.
	 *
	 * @var string
	 */
	const ERROR_MESSAGE = 'Voice not available for this language.';

	/**
	 * Tear down: delete the feature option.
	 */
	public function tear_down() {
		delete_option( 'classifai_' . TextToSpeech::ID );

		parent::tear_down();
	}

	/**
	 * Enable the feature for authors and set it up for the current user, which
	 * hooks the status handler as it is hooked at runtime.
	 */
	private function set_up_feature_for_current_user() {
		update_option(
			'classifai_' . TextToSpeech::ID,
			array(
				'status'                  => '1',
				'provider'                => 'ms_azure_text_to_speech',
				'ms_azure_text_to_speech' => array( 'authenticated' => true ),
				'roles'                   => array( 'author' => 'author' ),
				'post_types'              => array( 'post' => 'post' ),
			)
		);

		( new TextToSpeech() )->setup();
	}

	/**
	 * Cases: who asks for the status of which post.
	 *
	 * @return array[] `[ persona, expected to get the status ]`.
	 */
	public function data_status_requests(): array {
		return array(
			'author of the post'           => array( 'own_post', true ),
			'author, someone else\'s post' => array( 'others_post', false ),
		);
	}

	/**
	 * Only users who can edit the post get its generation status.
	 *
	 * @dataProvider data_status_requests
	 * @covers ::ajax_get_audio_generation_status
	 *
	 * @param string $persona  Whose post is requested.
	 * @param bool   $allowed  Whether the status is expected.
	 */
	public function test_status_requires_edit_post( string $persona, bool $allowed ) {
		$editor_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => 'own_post' === $persona ? $author_id : $editor_id ) );

		update_post_meta( $post_id, '_classifai_text_to_speech_error', wp_json_encode( array( 'message' => self::ERROR_MESSAGE ) ) );

		wp_set_current_user( $author_id );
		$this->set_up_feature_for_current_user();

		$_POST['nonce']   = wp_create_nonce( 'classifai_tts_status' );
		$_POST['post_id'] = $post_id;

		// The handler looks up queued jobs. Once an earlier test has loaded Action
		// Scheduler, its tables are missing from the test database, and the printed
		// database error would corrupt the JSON response.
		$suppressed = $GLOBALS['wpdb']->suppress_errors( true );

		try {
			$this->_handleAjax( 'classifai_get_tts_status' );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		} finally {
			$GLOBALS['wpdb']->suppress_errors( $suppressed );
		}

		$response = json_decode( $this->_last_response, true );

		$this->assertSame( $allowed, $response['success'] );

		if ( $allowed ) {
			$this->assertSame( self::ERROR_MESSAGE, $response['data']['error'] );
		} else {
			$this->assertStringNotContainsString( self::ERROR_MESSAGE, $this->_last_response );
		}
	}

	/**
	 * A request without the status nonce is stopped before anything is read.
	 *
	 * @covers ::ajax_get_audio_generation_status
	 */
	public function test_status_requires_nonce() {
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );

		update_post_meta( $post_id, '_classifai_text_to_speech_error', wp_json_encode( array( 'message' => self::ERROR_MESSAGE ) ) );

		wp_set_current_user( $author_id );
		$this->set_up_feature_for_current_user();

		$_POST['nonce']   = wp_create_nonce( 'classifai' );
		$_POST['post_id'] = $post_id;

		$this->expectException( WPAjaxDieStopException::class );
		$this->expectExceptionMessage( '-1' );

		$this->_handleAjax( 'classifai_get_tts_status' );
	}
}
