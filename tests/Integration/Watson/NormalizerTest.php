<?php

namespace Classifai;

class NormalizeTest extends \WP_UnitTestCase {

	public $normalizer;

	function set_up() {
		parent::set_up();

		$this->normalizer = new Normalizer();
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

	/**
	 * @dataProvider data_shortcode_content
	 */
	function test_it_strips_shortcode_tags_but_keeps_text( $content, $expected ) {
		$this->assertSame( $expected, $this->normalizer->strip_shortcode_tags( $content ) );
	}

	function data_shortcode_content() {
		return [
			'text between two shortcodes'       => [
				'[caption]First[/caption] Middle text [caption]Second[/caption] Tail',
				'First Middle text Second Tail',
			],
			'different shortcodes'              => [
				'[caption id="a" width="300"]First[/caption] Middle [embed]Second[/embed]',
				'First Middle Second',
			],
			'nested shortcodes'                 => [
				'[vc_row][vc_column width="1/2"]One[/vc_column][vc_column]Two[/vc_column][/vc_row] Tail',
				'OneTwo Tail',
			],
			'shortcode over several lines'      => [
				"[caption]First\nline[/caption]\nMiddle\n[caption]Second[/caption]",
				"First\nline\nMiddle\nSecond",
			],
			'shortcode names that start alike'  => [
				'[col]One [column]Two[/column][/col]',
				'One Two',
			],
			'shortcode without a closing tag'   => [
				'[gallery ids="1,2"] Text [caption]First[/caption]',
				'[gallery ids="1,2"] Text First',
			],
			'brackets that are not a shortcode' => [
				'See [1] and [2] for details.',
				'See [1] and [2] for details.',
			],
			'empty content'                     => [ '', '' ],
		];
	}

	function test_normalize_keeps_text_between_shortcodes() {
		$post_id = $this->factory->post->create( [ 'post_title' => 'Title' ] );

		$actual = $this->normalizer->normalize( $post_id, '[caption]First[/caption] Middle text [caption]Second[/caption] Tail' );
		$this->assertSame( "Title.\n\nFirst Middle text Second Tail", $actual );
	}

	function test_it_allows_custom_normalizations() {
		add_filter( 'classifai_normalize', function( $post_content, $post_id ) {
			return 'custom';
		}, 10, 2 );

		$post_id = $this->factory->post->create();
		$actual  = $this->normalizer->normalize( $post_id );

		$this->assertEquals( 'custom', $actual );
	}

}
