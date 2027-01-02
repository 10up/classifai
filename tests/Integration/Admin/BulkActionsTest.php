<?php
/**
 * Tests for admin BulkActions registration.
 */

namespace Classifai\Tests\Admin;

use Classifai\Tests\TestCase;
use Classifai\Admin\BulkActions;
use Classifai\Features\Classification;
use Classifai\Features\DescriptiveTextGenerator;
use Classifai\Features\ExcerptGeneration;
use Classifai\Features\Moderation;

/**
 * @group admin
 * @coversDefaultClass \Classifai\Admin\BulkActions
 */
class BulkActionsTest extends TestCase {

	public function tear_down() {
		delete_option( 'classifai_feature_excerpt_generation' );
		delete_option( 'classifai_feature_moderation' );
		delete_option( 'classifai_feature_descriptive_text_generator' );
		remove_all_filters( 'classifai_pre_fetch_feature_response' );
		unset( $GLOBALS['post'], $_GET['post_id'], $_GET['classifai_classify_post_nonce'] );
		parent::tear_down();
	}

	/**
	 * Place a published post in the global scope so get_post_type() resolves.
	 *
	 * @return int Post ID.
	 */
	private function set_global_post(): int {
		$post_id        = self::factory()->post->create();
		$GLOBALS['post'] = get_post( $post_id );
		return $post_id;
	}

	/**
	 * @covers ::register_language_processing_actions
	 */
	public function test_action_registered_only_when_feature_enabled() {
		$this->as_user_with_role( 'administrator' );
		$this->set_global_post();

		$bulk = new BulkActions();

		// Disabled feature → action not added.
		update_option( 'classifai_feature_excerpt_generation', [ 'status' => '0' ] );
		$bulk->register_language_processing_hooks();
		$actions = $bulk->register_language_processing_actions( [] );
		$this->assertArrayNotHasKey( ExcerptGeneration::ID, $actions );

		// Enabled + configured + supported post type → action added.
		update_option(
			'classifai_feature_excerpt_generation',
			[
				'status'         => '1',
				'provider'       => 'openai_chatgpt',
				'openai_chatgpt' => [ 'authenticated' => true ],
				'roles'          => [ 'administrator' => 'administrator' ],
				'post_types'     => [ 'post' => 'post' ],
			]
		);
		$bulk->register_language_processing_hooks();
		$actions = $bulk->register_language_processing_actions( [] );

		$this->assertArrayHasKey( ExcerptGeneration::ID, $actions );
		$this->assertSame( 'Generate Excerpt', $actions[ ExcerptGeneration::ID ] );
	}

	/**
	 * Short-circuit the provider call so no HTTP request is made.
	 *
	 * @param mixed $response Value to return from run().
	 */
	private function mock_run( $response ) {
		add_filter(
			'classifai_pre_fetch_feature_response',
			static function () use ( $response ) {
				return $response;
			}
		);
	}

	/**
	 * @covers ::language_processing_actions_handler
	 */
	public function test_language_processing_handler_skips_posts_user_cannot_edit() {
		$editor_id   = self::factory()->user->create( [ 'role' => 'editor' ] );
		$others_post = self::factory()->post->create(
			[
				'post_author'  => $editor_id,
				'post_excerpt' => 'Original excerpt',
			]
		);

		$contributor_id = $this->as_user_with_role( 'contributor' );
		$own_post       = self::factory()->post->create(
			[
				'post_author' => $contributor_id,
				'post_status' => 'draft',
			]
		);

		$this->mock_run( 'Generated excerpt' );

		$bulk = new BulkActions();
		$bulk->register_language_processing_hooks();
		$bulk->language_processing_actions_handler( 'edit.php', ExcerptGeneration::ID, [ $others_post, $own_post ] );

		$this->assertSame( 'Original excerpt', get_post( $others_post )->post_excerpt );
		$this->assertSame( 'Generated excerpt', get_post( $own_post )->post_excerpt );
	}

	/**
	 * @covers ::media_processing_bulk_action_handler
	 */
	public function test_media_processing_handler_skips_attachments_user_cannot_edit() {
		$this->as_user_with_role( 'administrator' );
		$others_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_post_meta( $others_image, '_wp_attachment_image_alt', 'Original alt' );

		$this->as_user_with_role( 'author' );
		$own_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );

		$this->set_feature_settings( DescriptiveTextGenerator::class, [ 'descriptive_text_fields' => [ 'alt' => 'alt' ] ] );
		$this->mock_run( 'Generated alt' );

		$bulk = new BulkActions();
		$bulk->register_image_processing_hooks();
		$bulk->media_processing_bulk_action_handler( 'upload.php', DescriptiveTextGenerator::ID, [ $others_image, $own_image ] );

		$this->assertSame( 'Original alt', get_post_meta( $others_image, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 'Generated alt', get_post_meta( $own_image, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * @covers ::register_language_processing_row_action
	 * @covers ::register_media_processing_row_action
	 */
	public function test_row_actions_only_added_for_posts_user_can_edit() {
		$editor_id = self::factory()->user->create( [ 'role' => 'editor' ] );
		$author_id = $this->as_user_with_role( 'author' );

		$others_post  = get_post( self::factory()->post->create( [ 'post_author' => $editor_id ] ) );
		$own_post     = get_post( self::factory()->post->create( [ 'post_author' => $author_id ] ) );
		$others_image = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$own_image    = get_post( self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' ) );
		wp_update_post(
			[
				'ID'          => $others_image,
				'post_author' => $editor_id,
			]
		);
		$others_image = get_post( $others_image );

		$this->set_feature_settings( ExcerptGeneration::class, [ 'post_types' => [ 'post' => 'post' ] ] );
		add_filter( 'classifai_' . ExcerptGeneration::ID . '_is_feature_enabled', '__return_true' );
		add_filter( 'classifai_' . DescriptiveTextGenerator::ID . '_is_feature_enabled', '__return_true' );

		$bulk = new BulkActions();
		$bulk->register_language_processing_hooks();
		$bulk->register_image_processing_hooks();

		$GLOBALS['post'] = $own_post;
		$this->assertArrayHasKey( ExcerptGeneration::ID, $bulk->register_language_processing_row_action( [], $own_post ) );
		$GLOBALS['post'] = $others_post;
		$this->assertSame( [], $bulk->register_language_processing_row_action( [], $others_post ) );

		$GLOBALS['post'] = $own_image;
		$this->assertArrayHasKey( DescriptiveTextGenerator::ID, $bulk->register_media_processing_row_action( [], $own_image ) );
		$GLOBALS['post'] = $others_image;
		$this->assertSame( [], $bulk->register_media_processing_row_action( [], $others_image ) );

		remove_all_filters( 'classifai_' . ExcerptGeneration::ID . '_is_feature_enabled' );
		remove_all_filters( 'classifai_' . DescriptiveTextGenerator::ID . '_is_feature_enabled' );
	}

	/**
	 * @covers \Classifai\Features\Classification::classifai_classify_post
	 */
	public function test_classify_post_handler_rejects_posts_user_cannot_edit() {
		$editor_id = self::factory()->user->create( [ 'role' => 'editor' ] );
		$post_id   = self::factory()->post->create( [ 'post_author' => $editor_id ] );

		$this->as_user_with_role( 'author' );

		$_GET['post_id']                       = $post_id;
		$_GET['classifai_classify_post_nonce'] = wp_create_nonce( 'classifai_classify_post_action' );

		$ran = false;
		add_filter(
			'classifai_pre_fetch_feature_response',
			static function () use ( &$ran ) {
				$ran = true;
				return [];
			}
		);

		$this->expectException( \WPDieException::class );

		try {
			( new Classification() )->classifai_classify_post();
		} finally {
			$this->assertFalse( $ran );
		}
	}

	/**
	 * @covers ::bulk_action_handler_comments
	 */
	public function test_comment_bulk_handler_skips_comments_user_cannot_edit() {
		$editor_id      = self::factory()->user->create( [ 'role' => 'editor' ] );
		$others_post    = self::factory()->post->create( [ 'post_author' => $editor_id ] );
		$others_comment = self::factory()->comment->create(
			[
				'comment_post_ID'  => $others_post,
				'comment_approved' => '1',
			]
		);

		$author_id   = $this->as_user_with_role( 'author' );
		$own_post    = self::factory()->post->create( [ 'post_author' => $author_id ] );
		$own_comment = self::factory()->comment->create(
			[
				'comment_post_ID'  => $own_post,
				'comment_approved' => '1',
			]
		);

		$this->set_feature_settings( Moderation::class, [ 'status' => '1' ] );
		$this->mock_run(
			[
				'flagged'    => true,
				'categories' => [ 'harassment' => true ],
			]
		);

		$bulk = new BulkActions();
		$bulk->register_language_processing_hooks();
		$bulk->bulk_action_handler_comments( 'edit-comments.php', Moderation::ID, [ $others_comment, $own_comment ] );

		// The author can moderate a comment on their own post, but not on someone else's.
		$this->assertSame( '1', get_comment( $others_comment )->comment_approved );
		$this->assertSame( '0', get_comment( $own_comment )->comment_approved );
	}
}
