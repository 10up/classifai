<?php
/**
 * Tests for the Term Cleanup merge handler.
 *
 * @package classifai
 */

namespace Classifai\Tests\Features;

use Classifai\Features\TermCleanup;
use Classifai\Tests\TestCase;
use Exception;
use WPDieException;

/**
 * Merging deletes the source term. The merge links are only printed on the
 * Term Cleanup screen, which requires `manage_options`, but the merge nonce is
 * not tied to a site or a term. On Multisite a user who gets it on one site can
 * send it to another, where they may hold a lower role that still has access to
 * the feature, so the handler must check the capability itself.
 *
 * @group features
 * @coversDefaultClass \Classifai\Features\TermCleanup
 */
class TermCleanupMergeTest extends TestCase {

	/**
	 * Term merged away.
	 *
	 * @var int
	 */
	private $from;

	/**
	 * Term merged into.
	 *
	 * @var int
	 */
	private $to;

	/**
	 * Set up: two categories and a merge request between them.
	 */
	public function set_up() {
		parent::set_up();

		$this->from = self::factory()->category->create( array( 'name' => 'Merge from' ) );
		$this->to   = self::factory()->category->create( array( 'name' => 'Merge into' ) );
	}

	/**
	 * Tear down: clear the request.
	 */
	public function tear_down() {
		$_GET = array();

		parent::tear_down();
	}

	/**
	 * Build a merge request with a valid nonce for the current user, and return
	 * the feature set up as it is at runtime.
	 *
	 * The handler redirects and exits after merging, so the redirect is turned
	 * into an exception to stop it there. The test case restores hooks on tear
	 * down.
	 *
	 * @return TermCleanup
	 */
	private function set_merge_request(): TermCleanup {
		$feature = new TermCleanup();
		$feature->setup();

		$_GET = array(
			'_wpnonce' => wp_create_nonce( 'classifai_merge_term' ),
			'taxonomy' => 'category',
			'from'     => $this->from,
			'to'       => $this->to,
		);

		add_filter(
			'wp_redirect',
			function () {
				throw new Exception( 'redirected' );
			}
		);

		return $feature;
	}

	/**
	 * A Contributor with a valid merge nonce is stopped and both terms remain.
	 *
	 * If the handler gets as far as merging, the redirect exception fails the test.
	 *
	 * @covers ::merge_term
	 */
	public function test_merge_requires_manage_options() {
		$this->as_user_with_role( 'contributor' );
		$feature = $this->set_merge_request();

		try {
			$feature->merge_term();
			$this->fail( 'merge_term() should stop a user without manage_options.' );
		} catch ( WPDieException $e ) {
			unset( $e );
		}

		$this->assertInstanceOf( \WP_Term::class, get_term( $this->from, 'category' ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $this->to, 'category' ) );
	}

	/**
	 * An administrator's merge deletes the source term.
	 *
	 * @covers ::merge_term
	 */
	public function test_admin_can_merge() {
		$this->as_user_with_role( 'administrator' );
		$feature = $this->set_merge_request();

		try {
			$feature->merge_term();
		} catch ( Exception $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}

		$this->assertNull( get_term( $this->from, 'category' ) );
		$this->assertInstanceOf( \WP_Term::class, get_term( $this->to, 'category' ) );
	}

	/**
	 * A merge request for a source term that no longer exists is reported as an
	 * error, not as a successful merge.
	 *
	 * @covers ::merge_term
	 */
	public function test_merge_reports_an_error_when_the_source_term_is_gone() {
		$this->as_user_with_role( 'administrator' );
		$feature = $this->set_merge_request();

		// The source term was deleted in another tab after the page was rendered.
		$_GET['from'] = 999999;

		try {
			$feature->merge_term();
			$this->fail( 'merge_term() should redirect.' );
		} catch ( Exception $e ) {
			$this->assertSame( 'redirected', $e->getMessage() );
		}

		ob_start();
		$feature->render_notices();
		$notices = ob_get_clean();

		$this->assertStringContainsString( 'notice-error', $notices );
		$this->assertStringNotContainsString( 'Merged term', $notices );
		$this->assertInstanceOf( \WP_Term::class, get_term( $this->to, 'category' ) );
	}
}
