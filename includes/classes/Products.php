<?php
/**
 * Contains relatable methods for managing products.
 *
 * @since 1.1.2
 * @package SSGS
 */

namespace WSMGS\classes;

// if direct access than exit the file.
defined( 'ABSPATH' ) || exit;

/**
 * Responsible for managing products.
 *
 * @since 1.1.2
 */
class Products {

	/**
	 * Define post type to sync.
	 *
	 * @since 1.1.2
	 */
	const TYPE = 'product';

	/**
	 * Define post count to sync.
	 *
	 * @since 1.1.2
	 */
	const COUNT = 20;

	/**
	 * Define post type status to sync.
	 *
	 * @since 1.1.2
	 */
	const STATUS = 'any';

	/**
	 * Retrive products from db.
	 *
	 * @since 1.1.2
	 * @return array
	 */
	public function get() {
		$args = [
			'post_type'      => self::TYPE,
			'posts_per_page' => self::COUNT,
			'post_status'    => self::STATUS
		];

		$products = get_posts( $args );

		return $products;
	}
}