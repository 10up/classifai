<?php
/**
 * Tests for who can moderate comments through the comment bulk action.
 *
 * @package classifai
 */

namespace Classifai\Tests\Features;

use Classifai\Admin\BulkActions;
use Classifai\Features\Moderation;
use Classifai\Tests\TestCase;

/**
 * The comment bulk action leaves the access rule to the OpenAI Moderation
 * provider (`moderate_comments` plus `edit_comment` on the comment, and the
 * feature enabled for the user). These tests run the bulk action handler and
 * check whether a request goes out and flags are saved.
 *
 * @group features
 * @coversDefaultClass \Classifai\Providers\OpenAI\Moderation
 */
class ModerationTest extends TestCase {

	/**
	 * Number of requests sent to the moderation endpoint.
	 *
	 * @var int
	 */
	private $requests = 0;

	/**
	 * Tear down: delete the feature option.
	 */
	public function tear_down() {
		delete_option( 'classifai_' . Moderation::ID );
		$this->requests = 0;

		parent::tear_down();
	}

	/**
	 * Cases: who runs the bulk action, and whether the comment gets moderated.
	 *
	 * @return array[] `[ persona, expected to be moderated ]`.
	 */
	public function data_moderators(): array {
		return array(
			'editor in an allowed role'                    => array( 'editor', true ),
			'author, own post, cannot moderate comments'   => array( 'author_own_post', false ),
			'author with moderate_comments, others\' post' => array( 'author_with_moderate_cap', false ),
			'editor, role not allowed for the feature'     => array( 'editor_not_allowed', false ),
		);
	}

	/**
	 * Only users who can moderate and edit the comment, and have access to the
	 * feature, get a comment moderated.
	 *
	 * @dataProvider data_moderators
	 * @covers ::moderate_comment
	 *
	 * @param string $persona  Who runs the bulk action.
	 * @param bool   $moderate Whether the comment is expected to be moderated.
	 */
	public function test_bulk_moderation_requires_moderate_and_edit_comment( string $persona, bool $moderate ) {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$role     = 0 === strpos( $persona, 'editor' ) ? 'editor' : 'author';
		$user_id  = self::factory()->user->create( array( 'role' => $role ) );

		if ( 'author_with_moderate_cap' === $persona ) {
			get_userdata( $user_id )->add_cap( 'moderate_comments' );
		}

		$post_author = 'author_own_post' === $persona ? $user_id : $admin_id;
		$comment_id  = self::factory()->comment->create(
			array(
				'comment_post_ID'  => self::factory()->post->create( array( 'post_author' => $post_author ) ),
				'comment_approved' => '1',
			)
		);

		$this->enable_feature( 'editor_not_allowed' === $persona ? array( 'administrator', 'author' ) : array( 'administrator', 'editor', 'author' ) );
		$this->mock_moderation_api();

		wp_set_current_user( $user_id );

		$bulk = new BulkActions();
		$bulk->register_language_processing_hooks();
		$bulk->bulk_action_handler_comments( 'edit-comments.php', Moderation::ID, array( $comment_id ) );

		if ( $moderate ) {
			$this->assertSame( 1, $this->requests );
			$this->assertSame( '1', get_comment_meta( $comment_id, 'classifai_moderation_flagged', true ) );
			$this->assertSame( '0', get_comment( $comment_id )->comment_approved, 'A flagged comment is unapproved.' );
		} else {
			$this->assertSame( 0, $this->requests, 'No moderation request is sent.' );
			$this->assertSame( '', get_comment_meta( $comment_id, 'classifai_moderation_flagged', true ) );
			$this->assertSame( '1', get_comment( $comment_id )->comment_approved );
		}
	}

	/**
	 * Enable comment moderation for the given roles.
	 *
	 * Every role is listed, with `'0'` for roles that are not allowed, the way
	 * the settings screen saves them.
	 *
	 * @param string[] $allowed Allowed roles.
	 */
	private function enable_feature( array $allowed ) {
		$roles = array();
		foreach ( array_keys( wp_roles()->get_names() ) as $role ) {
			$roles[ $role ] = in_array( $role, $allowed, true ) ? $role : '0';
		}

		update_option(
			'classifai_' . Moderation::ID,
			array(
				'status'            => '1',
				'provider'          => 'openai_moderation',
				'roles'             => $roles,
				'users'             => array(),
				'content_types'     => array( 'comments' => 'comments' ),
				'openai_moderation' => array(
					'api_key'       => 'test-key',
					'authenticated' => true,
				),
			)
		);
	}

	/**
	 * Answer moderation requests with the flagged fixture and count them.
	 */
	private function mock_moderation_api() {
		$body = wp_json_encode( $this->get_fixture( 'moderation' ) );

		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $body ) {
				if ( false === strpos( $url, 'api.openai.com/v1/moderations' ) ) {
					return $preempt;
				}

				++$this->requests;

				return $this->http_response( $body );
			},
			10,
			3
		);
	}
}
