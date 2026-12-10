<?php

namespace Classifai;

/**
 * Normalize takes the post_content within a post and cleans it up for
 * sending to various APIs. Shortcodes, appreviations, HTML tags
 * are all stripped out here.
 *
 * A 'classifai_normalize' filter is provided to extend this to add
 * metadata or to perform additional cleanup.
 */
class Normalizer {

	/**
	 * Feature instance the normalizer is used for.
	 *
	 * Used to read feature specific settings, such as which ACF
	 * fields should be included in the normalized content.
	 *
	 * @var \Classifai\Features\Feature|null
	 */
	protected $feature_instance = null;

	/**
	 * Constructor.
	 *
	 * @since 4.0.0
	 *
	 * @param \Classifai\Features\Feature|null $feature_instance Optional feature instance.
	 */
	public function __construct( $feature_instance = null ) {
		$this->feature_instance = $feature_instance;
	}

	/**
	 * Creates a plain text normalized version of the post's content.
	 *
	 * The post title is also included in the content to improve
	 * accuracy.
	 *
	 * @param int    $post_id The post to normalize
	 * @param string $post_content The post content to normalize
	 * @return string
	 */
	public function normalize( $post_id, $post_content = '' ) {
		$post = get_post( $post_id );

		// Remove any query blocks from the content.
		// This is to avoid content from other posts getting added.
		if ( empty( $post_content ) && has_block( 'core/query', $post->post_content ) ) {
			$blocks       = parse_blocks( $post->post_content );
			$blocks       = array_filter(
				$blocks,
				function ( $block ) {
					return 'core/query' !== $block['blockName'];
				}
			);
			$post_content = serialize_blocks( $blocks );
		}

		$post_content = empty( $post_content ) ? apply_filters( 'the_content', $post->post_content ) : $post_content;
		$post_title   = apply_filters( 'the_title', $post->post_title );

		/* Strip shortcodes but keep internal caption text */
		$post_content = preg_replace( '#\[.+\](.+)\[/.+\]#', '$1', $post_content );

		$post_content = $this->normalize_content( $post_content, $post_title, $post_id );

		return $post_content;
	}

	/**
	 * Normalizes post_content into plain text.
	 *
	 * @param string    $post_content The post content.
	 * @param string    $post_title   The post title. Optional: append to content to improve accuracy.
	 * @param int|false $post_id   The post id. Optional.
	 */
	public function normalize_content( $post_content, $post_title = '', $post_id = false ) {
		$post_content = $post_content . $this->get_acf_content( $post_id );

		/**
		 * Hook to filter post content before stripping HTML tags.
		 *
		 * @since 3.1.0
		 * @hook classifai_pre_normalize
		 *
		 * @param string $post_content The post content.
		 *
		 * @return string The filtered Post content.
		 */
		$post_content = apply_filters( 'classifai_pre_normalize', $post_content );

		/* Strip HTML entities */
		$post_content = preg_replace( '/&#?[a-z0-9]{2,8};/i', '', $post_content );

		/* Replace HTML linebreaks with newlines */
		$post_content = preg_replace( '#<br\s?/?>#', "\n\n", $post_content );

		/* Strip all HTML tags */
		$post_content = wp_strip_all_tags( $post_content );

		if ( ! empty( $post_title ) ) {
			/* Include title to improve relevancy */
			$post_content = $post_title . ".\n\n" . $post_content;
		}

		/**
		 * Filters the normalized content to allow for additional cleanup.
		 *
		 * @since 0.1.0
		 * @hook classifai_normalize
		 *
		 * @param string $post_content The normalized post content.
		 * @param int    $post_id      The ID of the post whose content is being normalized.
		 *
		 * @return string The filtered normalized post content.
		 */
		$post_content = apply_filters( 'classifai_normalize', trim( $post_content ), $post_id );

		return $post_content;
	}

	/**
	 * Returns the values of the ACF fields selected for the current feature.
	 *
	 * Field values are returned as plain text so they go through the same
	 * cleanup as the rest of the content.
	 *
	 * @since 4.0.0
	 *
	 * @param int|false $post_id The post ID.
	 * @return string
	 */
	protected function get_acf_content( $post_id ): string {
		if ( empty( $post_id ) || ! $this->feature_instance ) {
			return '';
		}

		$fields = $this->feature_instance->get_settings( 'acf_fields' );

		if ( empty( $fields ) || ! is_array( $fields ) ) {
			return '';
		}

		$values = array();

		foreach ( $fields as $field_name ) {
			$field_name = sanitize_text_field( $field_name );

			if ( '' === $field_name ) {
				continue;
			}

			$value = $this->get_acf_field_value( (int) $post_id, $field_name );

			if ( '' !== $value ) {
				$values[] = $value;
			}
		}

		if ( empty( $values ) ) {
			return '';
		}

		return "\n\n" . implode( "\n\n", $values );
	}

	/**
	 * Returns a single ACF field value as plain text.
	 *
	 * Falls back to post meta when ACF is not active.
	 *
	 * @since 4.0.0
	 *
	 * @param int    $post_id    The post ID.
	 * @param string $field_name The field name.
	 * @return string
	 */
	protected function get_acf_field_value( int $post_id, string $field_name ): string {
		$value = function_exists( 'get_field' )
			? get_field( $field_name, $post_id )
			: get_post_meta( $post_id, $field_name, true );

		return $this->flatten_acf_value( $value );
	}

	/**
	 * Flattens an ACF field value into a plain text string.
	 *
	 * Handles repeaters, flexible content and other fields that
	 * return nested arrays.
	 *
	 * @since 4.0.0
	 *
	 * @param mixed $value The field value.
	 * @return string
	 */
	protected function flatten_acf_value( $value ): string {
		if ( is_scalar( $value ) ) {
			return trim( (string) $value );
		}

		if ( $value instanceof \WP_Post ) {
			return $value->post_title;
		}

		if ( ! is_array( $value ) ) {
			return '';
		}

		$parts = array();

		array_walk_recursive(
			$value,
			function ( $item ) use ( &$parts ) {
				if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
					$parts[] = trim( (string) $item );
				}
			}
		);

		return implode( ' ', $parts );
	}
}
