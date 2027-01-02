<?php
/**
 * Tests for the WP-CLI commands.
 */

namespace {
	if ( ! class_exists( 'WP_CLI_Command' ) ) {
		/**
		 * Stub of the WP-CLI base command class.
		 */
		class WP_CLI_Command {}
	}

	if ( ! class_exists( 'WP_CLI' ) ) {
		/**
		 * Stub of the WP-CLI facade, capturing the messages the command prints.
		 */
		class WP_CLI {
			/**
			 * Messages passed to WP_CLI::success().
			 *
			 * @var string[]
			 */
			public static array $successes = array();

			/**
			 * Messages passed to WP_CLI::log().
			 *
			 * @var string[]
			 */
			public static array $logs = array();

			/**
			 * Records a success message.
			 *
			 * @param string $message Message.
			 * @return void
			 */
			public static function success( $message ) {
				self::$successes[] = $message;
			}

			/**
			 * Records a log message.
			 *
			 * @param string $message Message.
			 * @return void
			 */
			public static function log( $message ) {
				self::$logs[] = $message;
			}

			/**
			 * Records a registered command.
			 *
			 * @param string $name Command name.
			 * @param mixed  $callable Callable.
			 * @return void
			 */
			public static function add_command( $name, $callable = null ) {}

			/**
			 * Turns an error into an exception.
			 *
			 * @param string $message Message.
			 * @return void
			 * @throws \RuntimeException Always.
			 */
			public static function error( $message ) {
				throw new \RuntimeException( $message );
			}
		}
	}
}

namespace WP_CLI\Utils {
	if ( ! function_exists( 'WP_CLI\Utils\make_progress_bar' ) ) {
		/**
		 * Stub of the WP-CLI progress bar.
		 *
		 * @param string $message Message.
		 * @param int    $count   Count.
		 * @return object
		 */
		function make_progress_bar( $message, $count = 0 ) {
			return new class() {
				/**
				 * Advances the bar.
				 *
				 * @return void
				 */
				public function tick() {}

				/**
				 * Finishes the bar.
				 *
				 * @return void
				 */
				public function finish() {}
			};
		}
	}
}

namespace Classifai\Tests\Command {

	use Classifai\Tests\TestCase;

	/**
	 * Tests for the `wp classifai` commands.
	 *
	 * @group commands
	 */
	class ClassifaiCommandTest extends TestCase {

		const CLASSIFICATION_OPTION = 'classifai_feature_classification';

		public function tear_down(): void {
			delete_option( self::CLASSIFICATION_OPTION );
			parent::tear_down();
		}

		/**
		 * The summary counts the posts that were processed, not every post that was fetched.
		 */
		public function test_post_command_reports_only_the_posts_it_processed() {
			require_once dirname( __DIR__, 3 ) . '/includes/Classifai/Command/ClassifaiCommand.php';

			update_option(
				self::CLASSIFICATION_OPTION,
				array(
					'provider' => 'ibm_watson_nlu',
					'enabled'  => true,
				)
			);

			$post_ids = array();
			for ( $i = 0; $i < 3; $i++ ) {
				$post_ids[] = self::factory()->post->create( array( 'post_status' => 'publish' ) );
			}

			\WP_CLI::$successes = array();

			$command = new \Classifai\Command\ClassifaiCommand();
			$command->post( array( implode( ',', $post_ids ) ), array( 'limit' => 1 ) );

			// Only one post was processed, and the provider is not configured, so that one fails.
			$this->assertSame( array( 'Classified 0 posts, 1 errors.' ), \WP_CLI::$successes );
		}
	}
}
