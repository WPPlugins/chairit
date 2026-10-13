<?php
/**
 * Gezamenlijke instellingen voor de blokken.
 *
 * @package ChairIt
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Eigen blokcategorie "ChairIt", zodat alle ChairIt-blokken bij elkaar staan in de invoegfunctie.
 */
class Chairit_Blocks {

	const CATEGORY = 'chairit';

	/**
	 * Voegt de categorie vooraan toe (filter block_categories_all).
	 *
	 * @param array[] $categories Bestaande categorieën.
	 * @return array[]
	 */
	public function add_category( $categories ) {
		foreach ( $categories as $category ) {
			if ( self::CATEGORY === $category['slug'] ) {
				return $categories;
			}
		}

		array_unshift(
			$categories,
			array(
				'slug'  => self::CATEGORY,
				'title' => __( 'ChairIt', 'chairit' ),
				'icon'  => null,
			)
		);
		return $categories;
	}
}
