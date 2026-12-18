<?php
/**
 * The editor: the data for the panel, the preview of a palette in the
 * canvas, and the notice for classic themes.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns what the editor needs to show a palette in the canvas: the global
 * styles and the color settings as WordPress builds them with the palette in
 * place, the same way as on the front end.
 *
 * @param array $palette A palette, as colorplate_get_palette() returns it.
 * @return array `styles` (entries for the editor's `styles` setting) and
 *               `color` (the palette, gradients and duotones for its color
 *               settings).
 */
function colorplate_get_editor_preview( $palette ) {
	$before = colorplate_applied();
	colorplate_applied( $palette );
	wp_clean_theme_json_cache();
	$styles = array();
	// The parts of the global styles a palette changes, with the types the
	// editor's own entries for them have.
	foreach ( array(
		'variables' => 'presets',
		'presets'   => 'presets',
		'styles'    => 'theme',
	) as $part => $type ) {
		$css = wp_get_global_stylesheet( array( $part ) );
		if ( '' !== $css ) {
			$styles[] = array(
				'css'            => $css,
				'__unstableType' => $type,
				'isGlobalStyles' => true,
				'colorplate'     => $palette['id'],
			);
		}
	}
	$color = array_intersect_key( (array) wp_get_global_settings( array( 'color' ) ), array_flip( array( 'palette', 'gradients', 'duotone' ) ) );
	// Back to the site's own styles for the rest of the request.
	colorplate_applied( $before ? $before : false );
	wp_clean_theme_json_cache();
	return array(
		'styles' => $styles,
		'color'  => $color,
	);
}

/**
 * Returns the site's colors in palette order: the theme's as the site has
 * them now, then the ones added under Styles.
 *
 * @return array `theme` and `custom`, each a list of colors with `slug`,
 *               `name` and `color`.
 */
function colorplate_get_site_colors() {
	$lists = (array) wp_get_global_settings( array( 'color', 'palette' ) );
	$valid = fn( $entries ) => array_values( array_filter( (array) $entries, fn( $color ) => isset( $color['slug'], $color['color'] ) ) );
	return array(
		'theme'  => $valid( $lists['theme'] ?? array() ),
		'custom' => $valid( $lists['custom'] ?? array() ),
	);
}

/**
 * Returns which palette colors a palette's styles use for what, for the
 * contrast check: from its own styles where they say, else from the site's.
 *
 * @param array $styles A palette's theme.json styles.
 * @return array `background`, `text`, `accent`, `heading`, `buttonText` and
 *               `buttonBack`, each with `slug` (a palette color, or null) and
 *               `raw` (a fixed color, or null).
 */
function colorplate_color_roles( $styles = array() ) {
	$site  = colorplate_get_site_colors();
	$slugs = array_column( array_merge( $site['theme'], $site['custom'] ), 'slug' );
	$get   = fn( $path ) => _wp_array_get( $styles, $path ) ?? wp_get_global_styles( $path );
	$use   = function ( $value, $fallbacks = array() ) use ( $slugs ) {
		$slug = colorplate_preset_slug( $value );
		return array(
			'slug' => $slug ?? ( array_values( array_intersect( $fallbacks, $slugs ) )[0] ?? null ),
			'raw'  => ! $slug && is_string( $value ) && colorplate_rgb( $value, array() ) ? $value : null,
		);
	};
	$text  = $use( $get( array( 'color', 'text' ) ), array( 'contrast', 'foreground' ) );
	$link  = $get( array( 'elements', 'link', 'color', 'text' ) );
	// A gradient set for buttons by the palette replaces the background color.
	$back = _wp_array_get( $styles, array( 'elements', 'button', 'color', 'gradient' ) ) && ! _wp_array_get( $styles, array( 'elements', 'button', 'color', 'background' ) ) ? null : $get( array( 'elements', 'button', 'color', 'background' ) );
	return array(
		'background' => $use( $get( array( 'color', 'background' ) ), array( 'base', 'background' ) ),
		'text'       => $text,
		// Links: the text color when they inherit it, nothing when unset.
		'accent'     => is_string( $link ) && preg_match( '/^\s*(?:inherit|currentcolor)\s*$/i', $link ) ? $text : $use( $link ),
		'heading'    => $use( $get( array( 'elements', 'heading', 'color', 'text' ) ) ),
		'buttonText' => $use( $get( array( 'elements', 'button', 'color', 'text' ) ) ),
		'buttonBack' => $use( $back ),
	);
}

/**
 * Returns which parts of the site are set to fixed colors under Styles, which
 * a palette's colors can't change.
 *
 * @return string[] Of `background`, `text`, `link`, `button`, `heading`,
 *                  `caption` and `cite`.
 */
function colorplate_fixed_colors() {
	$styles = (array) wp_get_global_styles();
	// A value that uses no palette color (or other variable) and isn't a keyword.
	$fixed  = fn( $value ) => is_string( $value ) && '' !== trim( $value ) && ! preg_match( '/var\b|^\s*(?:inherit|initial|unset|currentcolor|transparent)\s*$/i', $value );
	$checks = array(
		'background' => array( array( 'color', 'background' ) ),
		'text'       => array( array( 'color', 'text' ) ),
		'link'       => array( array( 'elements', 'link', 'color', 'text' ), array( 'elements', 'link', ':hover', 'color', 'text' ) ),
		'button'     => array( array( 'elements', 'button', 'color', 'text' ), array( 'elements', 'button', 'color', 'background' ) ),
		'heading'    => array(),
		'caption'    => array( array( 'elements', 'caption', 'color', 'text' ), array( 'elements', 'caption', 'color', 'background' ) ),
		'cite'       => array( array( 'elements', 'cite', 'color', 'text' ) ),
	);
	foreach ( array( 'heading', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $element ) {
		$checks['heading'][] = array( 'elements', $element, 'color', 'text' );
		$checks['heading'][] = array( 'elements', $element, 'color', 'background' );
	}
	$found = array();
	foreach ( $checks as $id => $paths ) {
		foreach ( $paths as $path ) {
			if ( $fixed( _wp_array_get( $styles, $path ) ) ) {
				$found[] = $id;
				break;
			}
		}
	}
	return $found;
}

/**
 * Returns the palettes for the panel: the site's own colors first, under the
 * id '', then the theme's, the library's and Lamplighter's custom palette.
 *
 * @return array[] Each with `id`, `title`, `kind` (`site`, `theme`, `custom`
 *                 or `lamplighter`), `values` (its colors by slug, for every
 *                 color the site has), `dark`, `roles` (see
 *                 colorplate_color_roles()), and `same` for a theme palette
 *                 that is what the site has now. The library's also have
 *                 `from`.
 */
function colorplate_get_editor_palettes() {
	$site    = colorplate_get_site_colors();
	$colors  = fn( $entries ) => array_map( 'strtolower', array_column( (array) $entries, 'color', 'slug' ) );
	$current = $colors( array_merge( $site['theme'], $site['custom'] ) );
	$themes  = colorplate_get_palettes();
	// Whether a palette is dark: by the color its styles put behind the page.
	$item = function ( $id, $kind, $title, $values, $styles ) use ( $current ) {
		$roles      = colorplate_color_roles( $styles );
		$background = colorplate_rgb( $roles['background']['raw'] ?? $values[ $roles['background']['slug'] ] ?? '', $values );
		return array(
			'id'     => $id,
			'kind'   => $kind,
			'title'  => $title,
			'values' => (object) ( $values + $current ),
			'dark'   => $background && colorplate_luminance( $background ) < 0.2,
			'roles'  => $roles,
			'same'   => false,
		);
	};
	$out  = array( $item( '', 'site', '', $current, array() ) );
	foreach ( $themes as $slug => $palette ) {
		$own   = $colors( $palette['data']['settings']['color']['palette'] );
		$entry = $item( 'theme:' . $slug, 'theme', $palette['title'], $own, $palette['data']['styles'] ?? array() );
		// The site's own colors under another name change nothing.
		$entry['same'] = ! array_diff_assoc( $own, $colors( $site['theme'] ) ) && ! array_diff_assoc( $colors( $site['theme'] ), $own ) && ! strcmp( (string) colorplate_get_background()['hex'], (string) colorplate_get_background( $palette['data'] )['hex'] );
		$out[]         = $entry;
	}
	$library = array();
	foreach ( array_keys( colorplate_get_library() ) as $key ) {
		$library[] = 'custom:' . $key;
	}
	$library[] = 'lamplighter:own';
	foreach ( $library as $id ) {
		$palette = colorplate_get_palette( $id );
		if ( ! $palette ) {
			continue;
		}
		$from          = $palette['from'] ? $themes[ $palette['from'] ]['data'] : array();
		$entry         = $item( $id, 'lamplighter:own' === $id ? 'lamplighter' : 'custom', $palette['title'], $palette['colors'] + $colors( $from['settings']['color']['palette'] ?? array() ), $from['styles'] ?? array() );
		$entry['from'] = $palette['from'];
		$out[]         = $entry;
	}
	return $out;
}

/**
 * Returns what the panel needs to know about how a second palette is shown.
 *
 * @return array `lamplighter` (`active`, `installed` or `none`), `link` (where
 *               this user can install or activate it, or ''), and `own`:
 *               whether a filter has replaced the visitor's system setting
 *               as the condition.
 */
function colorplate_get_pair_data() {
	$state = 'none';
	$link  = '';
	if ( function_exists( 'lamplighter_get_config' ) ) {
		$state = 'active';
	} elseif ( file_exists( WP_PLUGIN_DIR . '/lamplighter/lamplighter.php' ) ) {
		$state = 'installed';
		$link  = current_user_can( 'activate_plugins' ) ? admin_url( 'plugins.php' ) : '';
	} elseif ( current_user_can( 'install_plugins' ) ) {
		// The plugin installer, with Lamplighter searched for.
		$link = admin_url( 'plugin-install.php?s=lamplighter&tab=search&type=term' );
	}
	return array(
		'lamplighter' => $state,
		'link'        => $link,
		'own'         => colorplate_get_condition( 'dark' ) !== '@media (prefers-color-scheme: dark)',
	);
}

/**
 * Loads the panel in the post editor, for post types that can have a
 * palette, and in the Site Editor, where pages are edited too.
 */
function colorplate_enqueue_editor() {
	$screen = get_current_screen();
	if ( ! $screen || ! wp_is_block_theme() ) {
		return;
	}
	$post = 'post' === $screen->base ? get_post() : null;
	if ( 'site-editor' !== $screen->base && ! ( $post && in_array( $post->post_type, colorplate_get_post_types(), true ) ) ) {
		return;
	}
	$main  = dirname( __DIR__ ) . '/colorplate.php';
	$asset = require dirname( __DIR__ ) . '/build/index.asset.php';
	wp_enqueue_script( 'colorplate-editor', plugins_url( 'build/index.js', $main ), $asset['dependencies'], $asset['version'], true );
	wp_set_script_translations( 'colorplate-editor', 'colorplate' );
	wp_enqueue_style( 'colorplate-editor', plugins_url( 'build/index.css', $main ), array( 'wp-components' ), $asset['version'] );
	wp_style_add_data( 'colorplate-editor', 'rtl', 'replace' );
	$data = array(
		'palettes'  => colorplate_get_editor_palettes(),
		'postTypes' => colorplate_get_post_types(),
		'previews'  => array(),
		// For the palette dialog: the site's colors, which parts of it have
		// fixed colors, and whether this user can make and change palettes.
		'colors'    => colorplate_get_site_colors(),
		'fixed'     => colorplate_fixed_colors(),
		'canEdit'   => current_user_can( 'edit_theme_options' ),
		// For the second palette: whether Lamplighter switches it, and
		// whether the site has a condition of its own for it.
		'pair'      => colorplate_get_pair_data(),
	);
	// The preview of the palette this post has now, so the canvas doesn't
	// start in the site's colors.
	$palette = $post ? colorplate_get_palette( colorplate_get_choice( $post->ID )['palette'] ) : null;
	if ( $palette ) {
		$data['previews'][ $palette['id'] ] = colorplate_get_editor_preview( $palette );
	}
	wp_add_inline_script( 'colorplate-editor', 'var colorplateEditor = ' . wp_json_encode( $data ) . ';', 'before' );
}

/**
 * Registers the route the editor gets a palette's preview from.
 */
function colorplate_register_routes() {
	register_rest_route(
		'colorplate/v1',
		'/preview',
		array(
			'methods'             => 'GET',
			'callback'            => 'colorplate_rest_preview',
			// For whoever is editing the post the preview is for.
			'permission_callback' => fn( $request ) => current_user_can( 'edit_post', $request['post'] ),
			'args'                => array(
				'palette' => array(
					'type'     => 'string',
					'required' => true,
					'pattern'  => '^((theme|custom):[a-z0-9_-]+|lamplighter:own)$',
				),
				'post'    => array(
					'type'     => 'integer',
					'required' => true,
				),
			),
		)
	);
}

/**
 * Answers with a palette's preview.
 *
 * @param WP_REST_Request $request The request.
 * @return array|WP_Error
 */
function colorplate_rest_preview( $request ) {
	$palette = colorplate_get_palette( $request['palette'] );
	if ( ! $palette ) {
		return new WP_Error( 'colorplate_no_palette', __( 'This palette doesn’t exist in the active theme.', 'colorplate' ), array( 'status' => 404 ) );
	}
	return colorplate_get_editor_preview( $palette );
}

/**
 * Says on the Plugins screen that the plugin does nothing with a classic
 * theme.
 */
function colorplate_classic_theme_notice() {
	$screen = get_current_screen();
	if ( ! $screen || 'plugins' !== $screen->id || wp_is_block_theme() || ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	wp_admin_notice(
		sprintf(
			/* translators: %s: The name of the active theme. */
			__( 'Colorplate works with block themes. %s is a classic theme, so pages keep the site’s colors while it’s active.', 'colorplate' ),
			wp_get_theme()->display( 'Name' )
		),
		array( 'type' => 'warning' )
	);
}
