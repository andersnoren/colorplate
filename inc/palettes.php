<?php
/**
 * Reads the active theme's palettes.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Keeps keys named `color` at any depth, as the Site Editor does when it
 * applies a color variation.
 *
 * @param array $data Theme.json data.
 * @return array
 */
function colorplate_extract_colors( $data ) {
	$out = array();
	foreach ( $data as $key => $value ) {
		if ( 'color' === $key ) {
			$out[ $key ] = $value;
		} elseif ( is_array( $value ) ) {
			$colors = colorplate_extract_colors( $value );
			if ( $colors ) {
				$out[ $key ] = $colors;
			}
		}
	}
	return $out;
}

/**
 * Removes keys named `color` at any depth: the opposite of
 * colorplate_extract_colors(), for styles a palette replaces.
 *
 * @param array $data Theme.json styles.
 * @return array
 */
function colorplate_remove_colors( $data ) {
	$out = array();
	foreach ( $data as $key => $value ) {
		if ( 'color' === $key ) {
			continue;
		}
		if ( is_array( $value ) && $value ) {
			$value = colorplate_remove_colors( $value );
			// A branch that only held colors goes with them.
			if ( ! $value ) {
				continue;
			}
		}
		$out[ $key ] = $value;
	}
	return $out;
}

/**
 * Reads a transient that has an expiry, with one database query for its two
 * rows where WordPress would make two.
 *
 * @param string $key The transient's name.
 * @return mixed
 */
function colorplate_get_transient( $key ) {
	if ( ! wp_using_ext_object_cache() ) {
		wp_prime_option_caches( array( '_transient_timeout_' . $key, '_transient_' . $key ) );
	}
	return get_transient( $key );
}

/**
 * Returns the theme's palettes by slug: its own, then its variations. Each
 * has a title and its colors as theme.json data.
 *
 * Reading every style variation takes a few milliseconds on themes with many,
 * so the result is kept for a day, per theme and theme version. As core's own
 * theme.json caches, not in development mode, so edits to a theme's files
 * show at once. The cached titles are untranslated, so one copy serves every
 * language.
 *
 * @return array
 */
function colorplate_get_palettes() {
	static $palettes = null;
	if ( null !== $palettes ) {
		return $palettes;
	}
	$theme_dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
	$key        = md5(
		wp_json_encode(
			array(
				get_stylesheet(),
				wp_get_theme()->get( 'Version' ),
				wp_get_theme( get_template() )->get( 'Version' ),
				array_map( fn( $dir ) => file_exists( "$dir/theme.json" ) ? filemtime( "$dir/theme.json" ) : 0, $theme_dirs ),
				get_bloginfo( 'version' ),
				filemtime( __FILE__ ),
			)
		)
	);
	$develop    = in_array( wp_get_development_mode(), array( 'theme', 'all' ), true );
	$cached     = $develop ? false : colorplate_get_transient( 'colorplate_palettes' );
	if ( is_array( $cached ) && ( $cached['key'] ?? '' ) === $key && is_array( $cached['palettes'] ?? null ) ) {
		$palettes = $cached['palettes'];
	} else {
		$palettes = colorplate_read_palettes();
		if ( ! $develop ) {
			set_transient(
				'colorplate_palettes',
				array(
					'key'      => $key,
					'palettes' => $palettes,
				),
				DAY_IN_SECONDS
			);
		}
	}
	// Titles in the language of this request, translated with the function
	// and context core uses for a variation's title.
	$domain = wp_get_theme()->get( 'TextDomain' );
	foreach ( $palettes as $slug => $palette ) {
		/* translators: The name of the theme's own palette, among its other palettes. */
		$palettes[ $slug ]['title'] = 'default' === $slug ? _x( 'Default', 'palette name', 'colorplate' ) : translate_settings_using_i18n_schema( 'Style variation name', $palette['title'], $domain );
	}
	return $palettes;
}

/**
 * Reads the theme's palettes from its files.
 *
 * @return array
 */
function colorplate_read_palettes() {
	$palettes = array();
	$theme    = WP_Theme_JSON_Resolver::get_theme_data( array(), array( 'with_supports' => false ) )->get_raw_data();
	$theme    = array(
		'slug'  => 'default',
		'title' => 'Default',
	) + $theme;
	// Core translates the variations' titles as it reads them; this keeps the
	// originals for that one call, so a palette's slug is the same in every
	// language.
	$original   = fn( $translation, $text, $context ) => 'Style variation name' === $context ? $text : $translation;
	add_filter( 'gettext_with_context', $original, 10, 3 );
	$variations = WP_Theme_JSON_Resolver::get_style_variations();
	remove_filter( 'gettext_with_context', $original, 10 );
	foreach ( array_merge( array( $theme ), $variations ) as $variation ) {
		// Variations with no palette (fonts only, say) change no colors.
		if ( empty( $variation['settings']['color']['palette'] ) ) {
			continue;
		}
		$data = colorplate_extract_colors(
			array(
				'settings' => $variation['settings'] ?? array(),
				'styles'   => $variation['styles'] ?? array(),
			)
		);
		// Palettes of single blocks are left out: rare, and keyed differently.
		unset( $data['settings']['blocks'] );
		foreach ( array( 'palette', 'gradients', 'duotone' ) as $preset ) {
			if ( isset( $data['settings']['color'][ $preset ]['theme'] ) ) {
				$data['settings']['color'][ $preset ] = $data['settings']['color'][ $preset ]['theme'];
			}
		}
		$data += array( 'version' => $variation['version'] ?? 3 );
		if ( empty( $data['settings']['color']['palette'] ) || in_array( $data, array_column( $palettes, 'data' ), true ) ) {
			continue;
		}
		$slug = sanitize_title( $variation['slug'] ?? $variation['title'] );
		// Titles in other scripts give slugs the setting can't hold.
		if ( '' === $slug || sanitize_key( $slug ) !== $slug ) {
			$slug = 'palette-' . substr( md5( $variation['title'] ), 0, 8 );
		}
		while ( isset( $palettes[ $slug ] ) ) {
			$slug .= '-2';
		}
		$palettes[ $slug ] = array(
			'title' => $variation['title'],
			'data'  => $data,
		);
	}
	return $palettes;
}

/**
 * Deletes the cached copy of the theme's palettes.
 */
function colorplate_delete_palette_cache() {
	delete_transient( 'colorplate_palettes' );
}

/**
 * Returns a background as a hex code and whether it is dark: the one
 * WordPress has resolved for this request (the site's, or the page's with a
 * palette applied), or the one a palette's own data gives.
 *
 * Dark is a luminance under 0.2, as in Lamplighter: where white text reads
 * better than black.
 *
 * @param array|null $data A palette's theme.json data.
 * @return array `hex` (null if it can't be read) and `dark`.
 */
function colorplate_get_background( $data = null ) {
	$lists      = (array) wp_get_global_settings( array( 'color', 'palette' ) );
	$background = wp_get_global_styles( array( 'color', 'background' ) );
	if ( $data ) {
		$lists[]    = $data['settings']['color']['palette'] ?? array();
		$background = $data['styles']['color']['background'] ?? $background;
	}
	$palette = array();
	foreach ( $lists as $list ) {
		$palette = array_merge( $palette, array_column( (array) $list, 'color', 'slug' ) );
	}
	$rgb = colorplate_rgb( $background, $palette ) ?? colorplate_rgb( $palette['base'] ?? $palette['background'] ?? '', $palette );
	return array(
		'hex'  => $rgb ? colorplate_hex( $rgb ) : null,
		'dark' => $rgb && colorplate_luminance( $rgb ) < 0.2,
	);
}

/**
 * Returns a palette by the id a page stores for it: `theme:<slug>` for one of
 * the theme's palettes.
 *
 * @param string $id Palette id.
 * @return array|null The palette, with its `id`, `title`, `data` and whether
 *                    it replaces the site's own color settings. Null if it
 *                    doesn't exist in the active theme.
 */
function colorplate_get_palette( $id ) {
	if ( ! is_string( $id ) || ! str_starts_with( $id, 'theme:' ) ) {
		return null;
	}
	$palette = colorplate_get_palettes()[ substr( $id, 6 ) ] ?? null;
	if ( ! $palette ) {
		return null;
	}
	return array(
		'id'      => $id,
		'title'   => $palette['title'],
		'data'    => $palette['data'],
		'replace' => true,
	);
}
