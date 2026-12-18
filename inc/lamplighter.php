<?php
/**
 * With Lamplighter: a page's own pair of palettes for its toggle, in place of
 * the site's pair.
 *
 * Through Lamplighter's existing hooks only: its `lamplighter_palettes`
 * filter, and WordPress's filter on its option. Lamplighter reads both the
 * first time a toggle renders, when the view is known, and takes the page's
 * first palette as the site's colors by itself, since it is the global
 * styles of the request by then. Nothing here calls Lamplighter's functions,
 * and nothing happens without Lamplighter.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the custom palette made in Lamplighter for the active theme, as
 * Lamplighter stores it, in the shape of a palette of the library. It is
 * edited in Lamplighter and never written here.
 *
 * Read without the filter below, which changes Lamplighter's setting for the
 * page and needs the page's palettes for that: this is one of them.
 *
 * @return array|null `name`, `colors` and `from`, or null if there is none.
 */
function colorplate_get_lamplighter_own() {
	remove_filter( 'option_lamplighter', 'colorplate_lamplighter_option' );
	remove_filter( 'default_option_lamplighter', 'colorplate_lamplighter_option' );
	$option = get_option( 'lamplighter' );
	add_filter( 'option_lamplighter', 'colorplate_lamplighter_option' );
	add_filter( 'default_option_lamplighter', 'colorplate_lamplighter_option' );
	$own = $option['own'][ get_stylesheet() ] ?? null;
	if ( ! is_array( $own ) || empty( $own['colors'] ) ) {
		return null;
	}
	return colorplate_sanitize_palette(
		array(
			/* translators: The name of the custom palette made in the Lamplighter plugin. Lamplighter is the plugin's name; keep it as it is. */
			'name' => __( 'Lamplighter’s custom palette', 'colorplate' ),
		) + $own
	);
}

/**
 * Returns the palettes of the view if it has any, on the front end, once the
 * view is known.
 *
 * @return array|null As colorplate_resolve() returns them.
 */
function colorplate_get_pair() {
	if ( ! did_action( 'wp' ) || is_admin() || ! wp_is_block_theme() ) {
		return null;
	}
	// Finding the view's palettes can read Lamplighter's setting, which
	// leads back here: while that is under way, there is no pair yet.
	static $resolving = false;
	if ( $resolving ) {
		return null;
	}
	$resolving = true;
	$view      = colorplate_resolve();
	$resolving = false;
	return $view['palette'] || $view['second'] ? $view : null;
}

/**
 * Returns a palette as theme.json data for Lamplighter: one list of colors,
 * and the styles of the theme palette it is or was copied from.
 *
 * @param array $palette A palette, as colorplate_get_palette() returns it.
 * @return array
 */
function colorplate_get_lamplighter_data( $palette ) {
	$data = $palette['data'];
	$own  = $palette['colors'] ?? array();
	if ( $own ) {
		// A custom palette's colors go over the theme palette's, or the
		// site's, and over the colors the site has added.
		$site    = colorplate_get_site_colors();
		$entries = array_merge( array_values( $data['settings']['color']['palette'] ?? $site['theme'] ), $site['custom'] );
		foreach ( $entries as $index => $color ) {
			if ( isset( $color['slug'], $own[ $color['slug'] ] ) ) {
				$entries[ $index ]['color'] = $own[ $color['slug'] ];
			}
		}
		$data['settings']['color']['palette'] = $entries;
	}
	return $data;
}

/**
 * Gives Lamplighter the page's second palette as the only one to switch to,
 * or nothing to switch to on a page with one palette.
 *
 * @param array $palettes The theme's palettes, as Lamplighter read them.
 * @return array
 */
function colorplate_lamplighter_palettes( $palettes ) {
	$pair = colorplate_get_pair();
	if ( ! $pair ) {
		return $palettes;
	}
	if ( ! $pair['second'] ) {
		return array();
	}
	return array(
		'colorplate' => array(
			'title' => $pair['second']['title'],
			'data'  => colorplate_get_lamplighter_data( $pair['second'] ),
		),
	);
}

/**
 * Sets what Lamplighter switches to on the page: the page's second palette.
 * On a page with one palette, nothing, its own custom palette included, so
 * the page stays as it is and the toggle isn't shown.
 *
 * @param mixed $value Lamplighter's setting.
 * @return mixed
 */
function colorplate_lamplighter_option( $value ) {
	$pair = colorplate_get_pair();
	if ( ! $pair ) {
		return $value;
	}
	$value              = is_array( $value ) ? $value : array();
	$value['alternate'] = $pair['second'] ? 'colorplate' : '';
	if ( ! $pair['second'] ) {
		$value['own'] = array();
	}
	return $value;
}
