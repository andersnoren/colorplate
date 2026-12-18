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
 * Returns the palettes for the panel: the site's own colors first, under the
 * id '', then the theme's.
 *
 * @return array[] Each with `id`, `title`, `colors` (its first four, for the
 *                 stripes), `dark`, and `same` for a palette that is what the
 *                 site has now.
 */
function colorplate_get_editor_palettes() {
	$colors  = fn( $entries ) => array_map( 'strtolower', array_column( (array) $entries, 'color', 'slug' ) );
	$site    = $colors( wp_get_global_settings( array( 'color', 'palette', 'theme' ) ) );
	$current = colorplate_get_background();
	$out     = array(
		array(
			'id'     => '',
			'title'  => '',
			'colors' => array_slice( array_values( $site ), 0, 4 ),
			'dark'   => $current['dark'],
			'same'   => false,
		),
	);
	foreach ( colorplate_get_palettes() as $slug => $palette ) {
		$own        = $colors( $palette['data']['settings']['color']['palette'] );
		$background = colorplate_get_background( $palette['data'] );
		$out[]      = array(
			'id'     => 'theme:' . $slug,
			'title'  => $palette['title'],
			'colors' => array_slice( array_values( $own ), 0, 4 ),
			'dark'   => $background['dark'],
			'same'   => $own === $site && $background['hex'] === $current['hex'],
		);
	}
	return $out;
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
