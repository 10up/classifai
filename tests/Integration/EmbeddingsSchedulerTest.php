<?php
/**
 * Tests for the embeddings scheduler.
 */

namespace Classifai\Tests;

use ActionScheduler_Action;
use ActionScheduler_DBLogger;
use Classifai\EmbeddingsScheduler;

/**
 * @coversDefaultClass \Classifai\EmbeddingsScheduler
 */
class EmbeddingsSchedulerTest extends TestCase {

	public static function set_up_before_class() {
		parent::set_up_before_class();

		// The plugin only loads Action Scheduler when a feature needs it.
		require_once CLASSIFAI_PLUGIN_DIR . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
	}

	public function data_failed_embeddings(): array {
		return [
			'terms'              => [ [ 'exclude' => [ 5, 6 ] ], [ 'Embeddings failed for terms: 5, 6' ] ],
			'posts'              => [ [ 'post__not_in' => [ 7, 8 ] ], [ 'Embeddings failed for posts: 7, 8' ] ],
			'no failed terms'    => [ [ 'exclude' => [] ], [] ],
			'no failed posts'    => [ [ 'post__not_in' => [] ], [] ],
			'uncategorized only' => [ [ 'exclude' => [ 1 ] ], [] ],
			'neither key'        => [ [ 'number' => 100 ], [] ],
		];
	}

	/**
	 * @covers ::log_failed_embeddings
	 * @dataProvider data_failed_embeddings
	 *
	 * @param array $query_args Query args stored on the job.
	 * @param array $expected   Expected log messages.
	 */
	public function test_log_failed_embeddings( array $query_args, array $expected ) {
		$action_id = 123;
		$action    = new ActionScheduler_Action( 'classifai_test_embedding_job', [ 'args' => $query_args ] );

		( new EmbeddingsScheduler( 'classifai_test_embedding_job' ) )->log_failed_embeddings( $action_id, $action );

		$messages = array_map(
			static function ( $log ) {
				return $log->get_message();
			},
			( new ActionScheduler_DBLogger() )->get_logs( $action_id )
		);

		$this->assertSame( $expected, array_values( $messages ) );
	}
}
