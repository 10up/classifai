<?php
/**
 * TaxonomyFactory builds the Taxonomy taxonomy class instances. Instances.
 *
 * @package Classifai
 */

namespace Classifai\Taxonomy;

use Classifai\Features\Classification;

/**
 * TaxonomyFactory builds the Taxonomy taxonomy class instances. Instances
 * are stored locally and returned from cache on subsequent build calls.
 *
 * All taxonomies supported by Taxonomy are also declared here.
 *
 * Usage:
 *
 * ```php
 *
 * $factory = new TaxonomyFactory();
 * $factory->build_all();
 *
 * ```
 */
class TaxonomyFactory {

	/**
	 * Define the taxonomy mapping object.
	 *
	 * @var array<mixed> $mapping A map of Watson taxonomies.
	 */
	public $mapping = array(
		WATSON_CATEGORY_TAXONOMY => 'CategoryTaxonomy',
		WATSON_KEYWORD_TAXONOMY  => 'KeywordTaxonomy',
		WATSON_CONCEPT_TAXONOMY  => 'ConceptTaxonomy',
		WATSON_ENTITY_TAXONOMY   => 'EntityTaxonomy',
	);

	/**
	 * Previously created taxonomies instances.
	 *
	 * @var array<mixed> $taxonomies Taxonomies instances.
	 */
	public $taxonomies = array();

	/**
	 * Builds all supported taxonomies.
	 *
	 * This is bound to the 'init' hook to allow both
	 * frontend and backend to get these taxonomies.
	 *
	 * @return void
	 */
	public function build_all() {
		$supported_post_types = ( new Classification() )->get_supported_post_types();

		foreach ( $this->get_supported_taxonomies() as $taxonomy ) {
			$this->build_if( $taxonomy, $supported_post_types );
		}
	}

	/**
	 * Conditionally builds a taxonomy or returns the stored instance.
	 *
	 * @param string       $taxonomy             The taxonomy name.
	 * @param array<mixed> $supported_post_types The supported post types.
	 * @return AbstractTaxonomy A base taxonomy subclass instance.
	 */
	public function build_if( string $taxonomy, array $supported_post_types = array() ) {
		if ( ! $this->exists( $taxonomy ) ) {
			$this->taxonomies[ $taxonomy ] = $this->build( $taxonomy );
			$instance                      = $this->taxonomies[ $taxonomy ];
			$instance->register();

			if ( ! empty( $supported_post_types ) ) {
				foreach ( $supported_post_types as $post_type ) {
					register_taxonomy_for_object_type( $taxonomy, $post_type );
				}
			}
		}

		return $this->taxonomies[ $taxonomy ];
	}

	/**
	 * Instantiates and returns a instance for the specified taxonomy.
	 *
	 * An exception is thrown if an invalid taxonomy name was specified.
	 *
	 * @param string $taxonomy The taxonomy name.
	 * @return \Classifai\Taxonomy\AbstractTaxonomy A base taxonomy subclass instance.
	 * @throws \Exception An exception.
	 */
	public function build( string $taxonomy ) {
		if ( ! empty( $this->mapping[ $taxonomy ] ) ) {
			$class = $this->mapping[ $taxonomy ];

			/* If mapping is not fully qualified, qualify it now */
			if ( strpos( $class, 'Taxonomy' ) !== 0 ) {
				$class = 'Classifai\Taxonomy\\' . $class;
			}

			$instance = new $class();

			return $instance;
		} else {
			throw new \Exception( esc_html( "Mapping not found for Taxonomy: $taxonomy " ) );
		}
	}

	/**
	 * Checks if the taxonomy specified was previously built.
	 *
	 * @param string $taxonomy The taxonomy name.
	 * @return bool True if the taxonomy exists else false
	 */
	public function exists( string $taxonomy ): bool {
		return ! empty( $this->taxonomies[ $taxonomy ] );
	}

	/**
	 * The list of supported taxonomy instances for Taxonomy.
	 *
	 * @return array<mixed> List of taxonomy names
	 */
	public function get_supported_taxonomies(): array {
		return array_keys( $this->mapping );
	}
}
