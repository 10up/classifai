<?php
/**
 * Tests for the Term Cleanup empty results message.
 */

namespace Classifai\Tests\Features;

use Classifai\Tests\TestCase;
use Classifai\Features\TermCleanup;
use Classifai\Providers\OpenAI\Embeddings;
use Classifai\TermCleanupScheduler;

/**
 * @group features
 * @coversDefaultClass \Classifai\Features\TermCleanup
 */
class TermCleanupTest extends TestCase {

	const OPTION = TermCleanup::COMPLETED_OPTION_PREFIX . 'post_tag';

	public function tear_down() {
		unset( $_POST['classifai_term_cleanup_nonce'], $_POST['classifai_term_cleanup_taxonomy'] );
		parent::tear_down();
	}

	private function render(): string {
		ob_start();
		( new TermCleanup() )->render_similar_terms( 'post_tag' );

		return trim( ob_get_clean() );
	}

	/**
	 * @covers ::render_similar_terms
	 */
	public function test_no_message_before_a_comparison_has_finished() {
		$this->assertSame( '', $this->render() );
	}

	/**
	 * @covers ::render_similar_terms
	 */
	public function test_message_after_a_comparison_finds_nothing() {
		( new TermCleanupScheduler( 'classifai_schedule_term_cleanup_job' ) )->run(
			[
				'action'               => 'term_cleanup',
				'taxonomy'             => 'post_tag',
				'threshold'            => 75,
				'embeddings_generated' => true,
				'started_by'           => 0,
			]
		);

		$this->assertStringContainsString( 'there are no similar tags to review', $this->render() );
	}

	/**
	 * @covers ::start_term_cleanup_process
	 */
	public function test_starting_a_new_comparison_clears_the_message() {
		update_option( self::OPTION, 1 );

		$this->as_user_with_role( 'administrator' );
		$this->set_feature_settings(
			TermCleanup::class,
			[
				'status'       => '1',
				'roles'        => [ 'administrator' => 'administrator' ],
				'provider'     => Embeddings::ID,
				Embeddings::ID => [ 'authenticated' => true ],
			]
		);

		$_POST['classifai_term_cleanup_nonce']    = wp_create_nonce( 'classifai_term_cleanup' );
		$_POST['classifai_term_cleanup_taxonomy'] = 'post_tag';

		// Stop before the redirect exits the test run.
		add_filter(
			'wp_redirect',
			function () {
				throw new \RuntimeException( 'redirect' );
			}
		);

		$feature = new TermCleanup();
		$feature->setup();

		try {
			$feature->start_term_cleanup_process();
			$this->fail( 'Expected a redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		}

		$this->assertFalse( get_option( self::OPTION ) );
	}
}
