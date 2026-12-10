<?php
/**
 * Tests for sorting the similar terms list table.
 */

namespace Classifai\Tests\Admin;

use Classifai\Tests\TestCase;
use Classifai\Admin\SimilarTermsListTable;
use Classifai\Features\TermCleanup;

/**
 * @group admin
 * @coversDefaultClass \Classifai\Admin\SimilarTermsListTable
 */
class SimilarTermsListTableSortTest extends TestCase {

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';
		set_current_screen( 'tools_page_classifai-term-cleanup' );
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );

		// Used once, three times and twice, so usage order differs from name order.
		foreach ( [ 'Banana' => 1, 'Cherry' => 3, 'Apple' => 2 ] as $name => $uses ) {
			$term_id = self::factory()->tag->create( [ 'name' => $name ] );
			$similar = self::factory()->tag->create( [ 'name' => $name . ' copy' ] );

			foreach ( self::factory()->post->create_many( $uses ) as $post_id ) {
				wp_set_object_terms( $post_id, $term_id, 'post_tag' );
			}

			update_term_meta( $term_id, 'classifai_similar_terms', [ $similar => 0.9 ] );
		}
	}

	public function tear_down() {
		unset( $_REQUEST['orderby'] );
		$_GET = [];
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function table(): SimilarTermsListTable {
		$table = new SimilarTermsListTable( 'post_tag' );
		$table->prepare_items();

		return $table;
	}

	private function term_names(): array {
		return array_map(
			function ( $item ) {
				return $item['term']->name;
			},
			$this->table()->items
		);
	}

	private function render(): string {
		$table = $this->table();

		ob_start();
		$table->display();

		return ob_get_clean();
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_default_order_is_most_used() {
		$this->assertSame( [ 'Cherry', 'Apple', 'Banana' ], $this->term_names() );
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_sort_by_name() {
		$_REQUEST['orderby'] = 'name';

		$this->assertSame( [ 'Apple', 'Banana', 'Cherry' ], $this->term_names() );
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_unknown_orderby_falls_back_to_most_used() {
		foreach ( [ 'slug', [ 'name' ] ] as $orderby ) {
			$_REQUEST['orderby'] = $orderby;

			$this->assertSame( [ 'Cherry', 'Apple', 'Banana' ], $this->term_names() );
		}
	}

	/**
	 * @covers ::extra_tablenav
	 */
	public function test_dropdown_is_shown_once_with_current_sort_selected() {
		$_REQUEST['orderby'] = 'name';

		$html = $this->render();

		$this->assertSame( 1, substr_count( $html, 'name="orderby"' ) );
		$this->assertMatchesRegularExpression( '/value="name"\s+selected/', $html );
	}

	/**
	 * @covers ::column_actions
	 * @covers ::generate_term_html
	 */
	public function test_merge_and_skip_links_keep_the_sort() {
		$this->assertStringNotContainsString( 'orderby=', $this->render() );

		$_REQUEST['orderby'] = 'name';

		// Three rows, each with two merge links and one skip link.
		$this->assertSame( 9, substr_count( $this->render(), 'orderby=name' ) );
	}

	/**
	 * @covers \Classifai\Features\TermCleanup::skip_similar_term
	 * @covers \Classifai\Features\TermCleanup::merge_term
	 */
	public function test_merge_and_skip_redirects_keep_the_sort() {
		// Stop before the handler reaches exit.
		add_filter(
			'wp_redirect',
			function ( $location ) {
				throw new \RuntimeException( $location );
			}
		);

		$feature = new TermCleanup();
		$feature->setup();

		$handlers = [
			'merge_term'        => 'classifai_merge_term',
			'skip_similar_term' => 'classifai_skip_similar_term',
		];

		foreach ( $handlers as $method => $nonce_action ) {
			$_REQUEST['orderby'] = 'name';
			$_GET                = [
				'_wpnonce' => wp_create_nonce( $nonce_action ),
				'taxonomy' => 'post_tag',
			];

			try {
				$feature->$method();
				$this->fail( "$method did not redirect" );
			} catch ( \RuntimeException $e ) {
				$this->assertStringContainsString( 'orderby=name', $e->getMessage() );
			}
		}
	}
}
