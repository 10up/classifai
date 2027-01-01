<?php
/**
 * Tests for the term usage link in the Similar Terms list table.
 */

namespace Classifai\Tests\Admin;

use Classifai\Admin\SimilarTermsListTable;
use Classifai\Tests\TestCase;

/**
 * @coversDefaultClass \Classifai\Admin\SimilarTermsListTable
 */
class SimilarTermsListTableUsageLinkTest extends TestCase {

	/**
	 * Set up an admin user and the list table class.
	 */
	public function set_up() {
		parent::set_up();

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Gets the row HTML for a new term of a taxonomy.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return string
	 */
	private function get_term_html( string $taxonomy ): string {
		$term  = self::factory()->term->create_and_get(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => 'mayday',
			)
		);
		$table = new SimilarTermsListTable( $taxonomy );

		return $table->generate_term_html( $term, $term );
	}

	public function test_tag_links_to_posts_by_tag() {
		$this->assertStringContainsString( admin_url( 'edit.php?tag=mayday' ) . '"', $this->get_term_html( 'post_tag' ) );
	}

	public function test_category_uses_category_query_var() {
		$this->assertStringContainsString( admin_url( 'edit.php?category_name=mayday' ) . '"', $this->get_term_html( 'category' ) );
	}

	public function test_custom_taxonomy_keeps_post_type() {
		register_post_type( 'book', array( 'public' => true ) );
		register_taxonomy( 'genre', 'book', array( 'public' => true ) );

		$this->assertStringContainsString( esc_url( admin_url( 'edit.php?genre=mayday&post_type=book' ) ), $this->get_term_html( 'genre' ) );
	}

	public function test_taxonomy_without_query_var() {
		register_taxonomy(
			'mood',
			'post',
			array(
				'public'    => true,
				'query_var' => false,
			)
		);

		$this->assertStringContainsString( esc_url( admin_url( 'edit.php?taxonomy=mood&term=mayday' ) ), $this->get_term_html( 'mood' ) );
	}

	public function test_attachment_taxonomy_links_to_media_library() {
		register_taxonomy( 'media_tag', 'attachment', array( 'public' => true ) );

		$this->assertStringContainsString( esc_url( admin_url( 'upload.php?media_tag=mayday&post_type=attachment' ) ), $this->get_term_html( 'media_tag' ) );
	}

	public function test_no_link_without_admin_screen() {
		register_post_type( 'hidden', array( 'show_ui' => false ) );
		register_taxonomy( 'secret', 'hidden', array( 'public' => true ) );

		$html = $this->get_term_html( 'secret' );

		$this->assertStringContainsString( '0 times', $html );
		$this->assertStringNotContainsString( 'secret=mayday', $html );
	}
}
