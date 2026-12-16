<?php
/**
 * Tests for the similar terms list table search.
 */

namespace Classifai\Tests\Admin;

use Classifai\Tests\TestCase;
use Classifai\Admin\SimilarTermsListTable;

/**
 * @group admin
 * @coversDefaultClass \Classifai\Admin\SimilarTermsListTable
 */
class SimilarTermsListTableTest extends TestCase {

	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		set_current_screen( 'tools_page_classifai-term-cleanup' );

		$tag = function ( $name ) {
			return self::factory()->tag->create( [ 'name' => $name ] );
		};

		$this->add_similar( $tag( 'Diddy' ), [ $tag( 'Puff Daddy' ) => 0.9 ] );
		$this->add_similar(
			$tag( 'Sean Combs' ),
			[
				$tag( 'P Diddy' )   => 0.9,
				$tag( 'Sean John' ) => 0.8,
			]
		);
		$this->add_similar( $tag( 'Football' ), [ $tag( 'Soccer' ) => 0.9 ] );
	}

	public function tear_down() {
		unset( $_REQUEST['s'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function add_similar( int $term_id, array $similar ) {
		update_term_meta( $term_id, 'classifai_similar_terms', $similar );
	}

	/**
	 * Run the list table and return the rows as "term > similar term".
	 */
	private function search( string $search ): array {
		$_REQUEST['s'] = $search;

		$table = new SimilarTermsListTable( 'post_tag' );
		$table->prepare_items();

		$rows = array_map(
			function ( $item ) {
				return $item['term']->name . ' > ' . $item['similar_term']->name;
			},
			$table->items
		);
		sort( $rows );

		return [ $rows, $table->get_pagination_arg( 'total_items' ) ];
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_search_matches_term_and_similar_term_columns() {
		$this->assertSame(
			[ [ 'Diddy > Puff Daddy', 'Sean Combs > P Diddy' ], 2 ],
			$this->search( 'diddy' )
		);
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_search_keeps_all_pairs_when_term_matches() {
		$this->assertSame(
			[ [ 'Sean Combs > P Diddy', 'Sean Combs > Sean John' ], 1 ],
			$this->search( 'sean combs' )
		);
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_search_without_match_returns_nothing() {
		$this->assertSame( [ [], 0 ], $this->search( 'nothing here' ) );
	}

	/**
	 * @covers ::prepare_items
	 */
	public function test_empty_search_returns_everything() {
		list( $rows, $total ) = $this->search( '' );

		$this->assertCount( 4, $rows );
		$this->assertSame( 3, $total );
	}
}
