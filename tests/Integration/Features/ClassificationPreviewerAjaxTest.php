<?php
/**
 * Tests for the Classification previewer AJAX handlers.
 *
 * @package classifai
 */

namespace Classifai\Tests\Features;

use Classifai\Features\Classification;
use Classifai\Providers\Watson\NLU;
use WPAjaxDieContinueException;
use WP_Ajax_UnitTestCase;

/**
 * The previewer is only shown on the settings screen, which requires
 * `manage_options`. Its nonce is not tied to a site, so on Multisite a user
 * who gets it on one site can send it to another, where they may hold a lower
 * role that still has access to the feature. The handlers must check the
 * capability themselves.
 *
 * @group features
 * @group ajax
 */
class ClassificationPreviewerAjaxTest extends WP_Ajax_UnitTestCase {

	/**
	 * Classification feature option name.
	 *
	 * @var string
	 */
	const OPTION = 'classifai_feature_classification';

	/**
	 * Title of a draft that only its author and editors should see.
	 *
	 * @var string
	 */
	const DRAFT_TITLE = 'Unpublished draft by the admin';

	/**
	 * Tear down: delete the feature option.
	 */
	public function tear_down() {
		delete_option( self::OPTION );

		parent::tear_down();
	}

	/**
	 * Enable Classification on Watson NLU for administrators and contributors,
	 * so the handlers are hooked for both roles as they are at runtime.
	 */
	private function enable_feature() {
		update_option(
			self::OPTION,
			array(
				'status'         => '1',
				'provider'       => NLU::ID,
				NLU::ID          => array( 'authenticated' => true ),
				'roles'          => array(
					'administrator' => 'administrator',
					'contributor'   => 'contributor',
				),
				'post_types'     => array( 'post' => 'post' ),
				'post_statuses'  => array( 'publish' => 'publish' ),
			)
		);
	}

	/**
	 * Run an AJAX action and return the decoded response.
	 *
	 * @param string $action AJAX action name.
	 * @return array|null Decoded JSON response.
	 */
	private function do_ajax( string $action ) {
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) {
			unset( $e );
		}

		return json_decode( $this->_last_response, true );
	}

	/**
	 * Create a draft owned by an administrator.
	 *
	 * @param int $admin_id Administrator user ID.
	 */
	private function create_admin_draft( int $admin_id ) {
		self::factory()->post->create(
			array(
				'post_author'   => $admin_id,
				'post_status'   => 'draft',
				'post_title'    => self::DRAFT_TITLE,
				'post_password' => 'secret-password',
			)
		);
	}

	/**
	 * A user with feature access but without `manage_options` gets nothing
	 * from the post search, even with a valid nonce.
	 *
	 * @covers \Classifai\Features\Classification::get_post_search_results
	 */
	public function test_post_search_requires_manage_options() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->create_admin_draft( $admin_id );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->enable_feature();
		( new Classification() )->setup();

		$_POST['nonce']       = wp_create_nonce( 'classifai-previewer-action' );
		$_POST['post_types']  = 'post';
		$_POST['post_status'] = 'draft';
		$_POST['search']      = '';

		$response = $this->do_ajax( 'classifai_get_post_search_results' );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You do not have permission to preview posts.', $response['data'] );
		$this->assertStringNotContainsString( self::DRAFT_TITLE, $this->_last_response );
	}

	/**
	 * An administrator gets matching posts, with only the fields the post
	 * selector needs.
	 *
	 * @covers \Classifai\Features\Classification::get_post_search_results
	 */
	public function test_post_search_returns_only_id_and_title() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->create_admin_draft( $admin_id );

		wp_set_current_user( $admin_id );
		$this->enable_feature();
		( new Classification() )->setup();

		$_POST['nonce']       = wp_create_nonce( 'classifai-previewer-action' );
		$_POST['post_types']  = 'post';
		$_POST['post_status'] = 'draft';
		$_POST['search']      = '';

		$response = $this->do_ajax( 'classifai_get_post_search_results' );

		$this->assertTrue( $response['success'] );
		$this->assertCount( 1, $response['data'] );
		$this->assertSame( array( 'ID', 'post_title' ), array_keys( $response['data'][0] ) );
		$this->assertSame( self::DRAFT_TITLE, $response['data'][0]['post_title'] );
		$this->assertStringNotContainsString( 'secret-password', $this->_last_response );
	}

	/**
	 * A user with feature access but without `manage_options` cannot run the
	 * Watson NLU preview, which calls the paid NLU API.
	 *
	 * The handler reads the post ID with `filter_input()`, which never sees
	 * `$_POST` set by a test, so only the capability check before it is covered.
	 *
	 * @covers \Classifai\Providers\Watson\NLU::get_post_classifier_preview_data
	 */
	public function test_watson_preview_requires_manage_options() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$this->enable_feature();
		( new NLU( new Classification() ) )->register();

		$_POST['nonce'] = wp_create_nonce( 'classifai-previewer-action' );

		$requests = 0;
		$counter  = function ( $preempt ) use ( &$requests ) {
			++$requests;
			return $preempt;
		};
		add_filter( 'pre_http_request', $counter );

		$response = $this->do_ajax( 'get_post_classifier_preview_data' );

		remove_filter( 'pre_http_request', $counter );

		$this->assertFalse( $response['success'] );
		$this->assertSame( 'You do not have permission to preview posts.', $response['data'] );
		$this->assertSame( 0, $requests );
	}
}
