<?php
/**
 * Product text builder service.
 *
 * @package WC_Semantic_Search\Services
 * @since   1.0.0
 */

namespace WCSS\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Product_Text_Builder
 *
 * Builds a structured text representation of a WooCommerce product
 * suitable for generating embeddings. Extracts title, categories,
 * description, tags, SKU, and price.
 *
 * @since 1.0.0
 */
class Product_Text_Builder {

	/**
	 * Build a structured text string from a WooCommerce product.
	 *
	 * @since 1.0.0
	 *
	 * @param \WC_Product $product The WooCommerce product object.
	 * @return string The structured product text.
	 */
	public function build( \WC_Product $product ): string {
		$title       = $product->get_name();
		$categories  = $this->get_term_names( $product->get_id(), 'product_cat' );
		$tags        = $this->get_term_names( $product->get_id(), 'product_tag' );
		$description = wp_strip_all_tags( $product->get_short_description() );
		$sku         = $product->get_sku();
		$price       = $product->get_price();

		// Fall back to full description if short description is empty.
		if ( empty( $description ) ) {
			$description = wp_strip_all_tags( $product->get_description() );
		}

		// Truncate description to avoid overly long embeddings.
		if ( strlen( $description ) > 500 ) {
			$description = substr( $description, 0, 500 ) . '...';
		}

		$parts = array();

		$parts[] = 'Product: ' . $title . '.';

		if ( ! empty( $categories ) ) {
			$parts[] = 'Category: ' . $categories . '.';
		}

		if ( ! empty( $description ) ) {
			$parts[] = 'Description: ' . $description . '.';
		}

		if ( ! empty( $tags ) ) {
			$parts[] = 'Tags: ' . $tags . '.';
		}

		if ( ! empty( $sku ) ) {
			$parts[] = 'SKU: ' . $sku . '.';
		}

		if ( ! empty( $price ) ) {
			$parts[] = 'Price: ' . $price . '.';
		}

		$text = implode( ' ', $parts );

		/**
		 * Filters the product text before it is used for embedding generation.
		 *
		 * @since 1.0.0
		 *
		 * @param string      $text    The structured product text.
		 * @param \WC_Product $product The WooCommerce product object.
		 */
		return apply_filters( 'wcss_product_text', $text, $product );
	}

	/**
	 * Build an MD5 hash of the given text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text The text to hash.
	 * @return string The MD5 hash.
	 */
	public function build_hash( string $text ): string {
		return md5( $text );
	}

	/**
	 * Get comma-separated term names for a product.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $product_id The product ID.
	 * @param string $taxonomy   The taxonomy slug.
	 * @return string Comma-separated term names.
	 */
	private function get_term_names( int $product_id, string $taxonomy ): string {
		$terms = get_the_terms( $product_id, $taxonomy );

		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '';
		}

		$names = wp_list_pluck( $terms, 'name' );

		return implode( ', ', $names );
	}
}
