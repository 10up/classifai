<?php

namespace Classifai;

class NormalizeTest extends \WP_UnitTestCase {

	public $normalizer;

	function set_up() {
		parent::set_up();

		$this->normalizer = new Normalizer();
	}

	function tear_down() {
		delete_option( 'classifai_feature_title_generation' );
		parent::tear_down();
	}

	/**
	 * Returns a normalizer tied to the Title Generation feature with the
	 * given ACF fields selected.
	 *
	 * @param array $fields ACF field names.
	 * @return Normalizer
	 */
	private function get_normalizer_with_acf_fields( array $fields ): Normalizer {
		update_option(
			'classifai_feature_title_generation',
			[
				'acf_fields' => $fields,
			]
		);

		return new Normalizer( new \Classifai\Features\TitleGeneration() );
	}

	function test_it_includes_post_content_text() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		$actual = $this->normalizer->normalize( $post_id );
		$this->assertStringContainsString( 'lorem ipsum', $actual );
	}

	function test_it_includes_post_title() {
		$post_id = $this->factory->post->create( [
			'post_title' => 'foo title',
		] );

		$actual = $this->normalizer->normalize( $post_id );
		$this->assertStringContainsString( 'foo title', $actual );
	}

	function test_it_strips_out_tags() {
		$post_id = $this->factory->post->create( [
			'post_content' => '<b>lorem</b> <i>ipsum</i>',
		] );

		$actual = $this->normalizer->normalize( $post_id );
		$this->assertStringNotContainsString( '<b>', $actual );
		$this->assertStringNotContainsString( '<i>', $actual );
		$this->assertStringContainsString( 'lorem ipsum', $actual );
	}

	function test_it_keeps_caption_text() {
		$post_id = $this->factory->post->create( [
			'post_content' => '[caption]foo bar[/caption]',
		] );

		$actual = $this->normalizer->normalize( $post_id );
		$this->assertStringNotContainsString( '[caption]', $actual );
		$this->assertStringContainsString( 'foo bar', $actual );
	}

	function test_it_allows_custom_normalizations() {
		add_filter( 'classifai_normalize', function( $post_content, $post_id ) {
			return 'custom';
		}, 10, 2 );

		$post_id = $this->factory->post->create();
		$actual  = $this->normalizer->normalize( $post_id );

		$this->assertEquals( 'custom', $actual );
	}

	function test_it_ignores_post_meta_when_no_feature_is_set() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		update_post_meta( $post_id, 'subtitle', 'a subtitle' );

		$actual = $this->normalizer->normalize( $post_id );

		$this->assertStringNotContainsString( 'a subtitle', $actual );
	}

	function test_it_includes_selected_acf_fields_from_post_meta() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		update_post_meta( $post_id, 'subtitle', 'a subtitle' );
		update_post_meta( $post_id, 'location', 'New York' );

		$normalizer = $this->get_normalizer_with_acf_fields( [ 'subtitle', 'location' ] );
		$actual     = $normalizer->normalize( $post_id );

		$this->assertStringContainsString( 'a subtitle', $actual );
		$this->assertStringContainsString( 'New York', $actual );
	}

	function test_it_excludes_acf_fields_that_are_not_selected() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		update_post_meta( $post_id, 'subtitle', 'a subtitle' );
		update_post_meta( $post_id, 'location', 'New York' );

		$normalizer = $this->get_normalizer_with_acf_fields( [ 'subtitle' ] );
		$actual     = $normalizer->normalize( $post_id );

		$this->assertStringContainsString( 'a subtitle', $actual );
		$this->assertStringNotContainsString( 'New York', $actual );
	}

	function test_it_strips_html_from_acf_field_values() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		update_post_meta( $post_id, 'subtitle', '<strong>a subtitle</strong>' );

		$normalizer = $this->get_normalizer_with_acf_fields( [ 'subtitle' ] );
		$actual     = $normalizer->normalize( $post_id );

		$this->assertStringNotContainsString( '<strong>', $actual );
		$this->assertStringContainsString( 'a subtitle', $actual );
	}

	function test_it_flattens_nested_acf_field_values() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		update_post_meta(
			$post_id,
			'ingredients',
			[
				[ 'name' => 'Flour', 'quantity' => '500g' ],
				[ 'name' => 'Water', 'quantity' => '300ml' ],
			]
		);

		$normalizer = $this->get_normalizer_with_acf_fields( [ 'ingredients' ] );
		$actual     = $normalizer->normalize( $post_id );

		$this->assertStringContainsString( 'Flour', $actual );
		$this->assertStringContainsString( '300ml', $actual );
	}

	function test_it_skips_empty_and_missing_acf_fields() {
		$post_id = $this->factory->post->create( [
			'post_content' => 'lorem ipsum',
		] );

		update_post_meta( $post_id, 'subtitle', '' );

		$normalizer = $this->get_normalizer_with_acf_fields( [ 'subtitle', 'location' ] );
		$actual     = $normalizer->normalize( $post_id );

		$this->assertSame( $this->normalizer->normalize( $post_id ), $actual );
	}

	function test_it_includes_acf_fields_when_normalizing_content_directly() {
		$post_id = $this->factory->post->create();

		update_post_meta( $post_id, 'subtitle', 'a subtitle' );

		$normalizer = $this->get_normalizer_with_acf_fields( [ 'subtitle' ] );
		$actual     = $normalizer->normalize_content( 'lorem ipsum', '', $post_id );

		$this->assertStringContainsString( 'a subtitle', $actual );
	}

}
