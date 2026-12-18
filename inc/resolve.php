<?php
/**
 * Decides which palettes the current view has.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the palettes of the current view. Meant for the `wp` action and
 * later, when WordPress knows what is being shown.
 *
 * A page or post has its palettes on its own view only, and the page set as
 * the posts page has them on the blog index. Lists, archives, search and
 * feeds use the site's colors.
 *
 * @return array `post_id` (0 when the view isn't a single page), and `palette`
 *               and `second`: each a palette as colorplate_get_palette()
 *               returns it, or null.
 */
function colorplate_resolve() {
	static $view = null;
	if ( null !== $view ) {
		return $view;
	}
	$post_id = 0;
	// Before the `wp` action there is no view to ask about, and nothing is
	// remembered.
	$known = did_action( 'wp' );
	if ( $known && ! is_feed() && ! is_embed() && ( is_singular() || ( is_home() && ! is_front_page() ) ) ) {
		$post_id = (int) get_queried_object_id();
	}
	$choice = array(
		'palette' => '',
		'second'  => '',
	);
	if ( $post_id && in_array( get_post_type( $post_id ), colorplate_get_post_types(), true ) ) {
		$choice = colorplate_get_choice( $post_id );
	}
	/**
	 * Filters the palettes of the current view.
	 *
	 * @param array $choice  `palette`, and `second` for the other mode: each
	 *                       a palette id (`theme:<slug>`, `custom:<id>` or
	 *                       `lamplighter:own`), or '' for the site's colors.
	 * @param int   $post_id The page or post shown, or 0 on other views.
	 */
	$choice = colorplate_sanitize_choice( apply_filters( 'colorplate_choice', $choice, $post_id ) );
	$found  = array(
		'post_id' => $post_id,
		'palette' => colorplate_get_palette( $choice['palette'] ),
		// The same palette twice is one palette.
		'second'  => $choice['second'] === $choice['palette'] ? null : colorplate_get_palette( $choice['second'] ),
	);
	if ( $known ) {
		$view = $found;
	}
	return $found;
}
