<?php
/**
 * The library: the site's own named palettes, kept by theme in one option,
 * and the REST routes the palette dialog saves them through.
 *
 * Stored as `{ "<theme>": { "<id>": { "name", "colors", "from" } } }`, with
 * `colors` and `from` as Lamplighter keeps its own custom palette: the
 * palette's colors by slug, and the theme palette it was copied from, whose
 * styles it keeps. Any change of this shape needs a migration.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sanitizes one palette of the library.
 *
 * @param mixed $entry The palette.
 * @return array `name`, `colors` (hex codes by slug) and `from` (a theme
 *               palette's slug, or '').
 */
function colorplate_sanitize_palette( $entry ) {
	$entry  = is_array( $entry ) ? $entry : array();
	$name   = is_string( $entry['name'] ?? null ) ? mb_substr( sanitize_text_field( $entry['name'] ), 0, 80 ) : '';
	$from   = $entry['from'] ?? '';
	$colors = array();
	foreach ( is_array( $entry['colors'] ?? null ) ? $entry['colors'] : array() as $slug => $color ) {
		if ( preg_match( '/^[\w-]+$/', (string) $slug ) && is_string( $color ) && preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color ) ) {
			$colors[ $slug ] = strtolower( $color );
		}
	}
	return array(
		/* translators: The name a palette gets when it is saved without one. */
		'name'   => '' !== $name ? $name : __( 'Palette', 'colorplate' ),
		'colors' => $colors,
		'from'   => is_string( $from ) && preg_match( '/^[\w-]+$/', $from ) ? $from : '',
	);
}

/**
 * Sanitizes the whole library, as stored and as read.
 *
 * @param mixed $value The option's value.
 * @return array Palettes by id, by theme.
 */
function colorplate_sanitize_library( $value ) {
	$out = array();
	foreach ( is_array( $value ) ? $value : array() as $theme => $palettes ) {
		if ( ! preg_match( '/^[\w.-]+$/', (string) $theme ) || ! is_array( $palettes ) ) {
			continue;
		}
		foreach ( $palettes as $id => $entry ) {
			if ( preg_match( '/^[a-z0-9]{8}$/', (string) $id ) ) {
				$out[ $theme ][ $id ] = colorplate_sanitize_palette( $entry );
			}
		}
	}
	return $out;
}

/**
 * Returns the active theme's palettes in the library, by id.
 *
 * @return array
 */
function colorplate_get_library() {
	return colorplate_sanitize_library( get_option( 'colorplate_palettes' ) )[ get_stylesheet() ] ?? array();
}

/**
 * Saves the active theme's palettes, keeping those of other themes. Read
 * again from the database first, so a save made a moment ago by someone
 * else isn't lost.
 *
 * @param callable $change Gets the theme's palettes by id, returns them changed.
 */
function colorplate_update_library( $change ) {
	wp_cache_delete( 'colorplate_palettes', 'options' );
	$library  = colorplate_sanitize_library( get_option( 'colorplate_palettes' ) );
	$palettes = $change( $library[ get_stylesheet() ] ?? array() );
	if ( $palettes ) {
		$library[ get_stylesheet() ] = $palettes;
	} else {
		unset( $library[ get_stylesheet() ] );
	}
	// Read on pages that use one of them only, so not loaded with every page.
	update_option( 'colorplate_palettes', $library, false );
}

/**
 * Returns how many pages and posts have a palette of the library, as either
 * of their two palettes.
 *
 * @param string $id The palette's id in the library.
 * @return int
 */
function colorplate_count_usage( $id ) {
	$query = new WP_Query(
		array(
			'post_type'              => colorplate_get_post_types(),
			'post_status'            => 'any',
			'fields'                 => 'ids',
			'posts_per_page'         => 1,
			'update_post_term_cache' => false,
			'update_post_meta_cache' => false,
			// Asked for when the palette dialog opens and when a palette is deleted, not on page views.
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query'             => array(
				array(
					'key'     => '_colorplate',
					'value'   => '"custom:' . $id . '"',
					'compare' => 'LIKE',
				),
			),
		)
	);
	return (int) $query->found_posts;
}

/**
 * Clears page caches after a palette changed or was deleted, since every
 * page that uses it looks different now: the cache plugins and hosts
 * Lamplighter knows, and an action for others.
 */
function colorplate_clear_page_caches() {
	$functions = array( 'wp_cache_clear_cache', 'w3tc_flush_all', 'rocket_clean_domain', 'sg_cachepress_purge_cache', 'wpo_cache_flush', 'pantheon_wp_clear_edge_all', 'WpeCommon::purge_memcached', 'WpeCommon::purge_varnish_cache' );
	foreach ( $functions as $function ) {
		if ( is_callable( $function ) ) {
			call_user_func( $function );
		}
	}
	if ( class_exists( 'autoptimizeCache' ) ) {
		autoptimizeCache::clearall();
	}
	if ( class_exists( '\SpeedyCache\Delete' ) ) {
		\SpeedyCache\Delete::run( array() );
	}
	global $kinsta_cache;
	if ( isset( $kinsta_cache->kinsta_cache_purge ) && method_exists( $kinsta_cache->kinsta_cache_purge, 'purge_complete_caches' ) ) {
		$kinsta_cache->kinsta_cache_purge->purge_complete_caches();
	}
	if ( class_exists( '\WPaaS\Cache' ) ) {
		add_action( 'shutdown', array( '\WPaaS\Cache', 'ban' ), PHP_INT_MAX ); // GoDaddy.
	}
	$actions = array( 'litespeed_purge_all', 'wpfc_clear_all_cache', 'cache_enabler_clear_complete_cache', 'breeze_clear_all_cache', 'wphb_clear_page_cache', 'rt_nginx_helper_purge_all', 'jetpack_boost_clear_page_cache_all', 'epc_purge', 'edge_cache_purge_domain', 'colorplate_clear_caches' );
	foreach ( $actions as $action ) {
		do_action( $action ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
	}
}

/**
 * Registers the library's routes. Palettes are shared by many pages, so they
 * are for users who can edit the site's styles.
 */
function colorplate_register_library_routes() {
	$can  = fn() => current_user_can( 'edit_theme_options' );
	$args = array(
		'name'   => array( 'type' => 'string' ),
		'colors' => array( 'type' => 'object' ),
		'from'   => array( 'type' => 'string' ),
	);
	register_rest_route(
		'colorplate/v1',
		'/palettes',
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'colorplate_rest_library',
				'permission_callback' => $can,
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'colorplate_rest_save_palette',
				'permission_callback' => $can,
				'args'                => $args,
			),
		)
	);
	register_rest_route(
		'colorplate/v1',
		'/palettes/(?P<id>[a-z0-9]{8})',
		array(
			array(
				'methods'             => 'POST',
				'callback'            => 'colorplate_rest_save_palette',
				'permission_callback' => $can,
				'args'                => $args,
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => 'colorplate_rest_delete_palette',
				'permission_callback' => $can,
			),
		)
	);
}

/**
 * Answers with the palettes for the panel and how many pages use each of the
 * library's.
 *
 * @param WP_REST_Request|null $request The request.
 * @param string               $id      The id of a palette just saved.
 * @return array
 */
function colorplate_rest_library( $request = null, $id = '' ) {
	$usage = array();
	foreach ( array_keys( colorplate_get_library() ) as $key ) {
		$usage[ 'custom:' . $key ] = colorplate_count_usage( $key );
	}
	return array(
		'id'       => $id ? 'custom:' . $id : '',
		'palettes' => colorplate_get_editor_palettes(),
		'usage'    => (object) $usage,
	);
}

/**
 * Creates a palette, or changes one: one palette a request, so two people
 * working on different palettes don't undo each other's work.
 *
 * @param WP_REST_Request $request The request.
 * @return array|WP_Error
 */
function colorplate_rest_save_palette( $request ) {
	$id = (string) $request['id'];
	if ( $id && ! isset( colorplate_get_library()[ $id ] ) ) {
		return new WP_Error( 'colorplate_no_palette', __( 'This palette doesn’t exist anymore.', 'colorplate' ), array( 'status' => 404 ) );
	}
	colorplate_update_library(
		function ( $palettes ) use ( $request, &$id ) {
			while ( ! $id || ( ! $request['id'] && isset( $palettes[ $id ] ) ) ) {
				// Made here and never from the name, so a rename keeps the pages that use it.
				$id = strtolower( wp_generate_password( 8, false ) );
			}
			$palettes[ $id ] = colorplate_sanitize_palette(
				array(
					'name'   => $request['name'] ?? $palettes[ $id ]['name'] ?? '',
					'colors' => $request['colors'] ?? $palettes[ $id ]['colors'] ?? array(),
					// Where it came from is set once.
					'from'   => $palettes[ $id ]['from'] ?? $request['from'] ?? '',
				)
			);
			return $palettes;
		}
	);
	if ( $request['id'] ) {
		colorplate_clear_page_caches();
	}
	return colorplate_rest_library( null, $id );
}

/**
 * Deletes a palette. The pages that have it go back to the site's colors;
 * their stored choice is left as it is.
 *
 * @param WP_REST_Request $request The request.
 * @return array
 */
function colorplate_rest_delete_palette( $request ) {
	colorplate_update_library(
		function ( $palettes ) use ( $request ) {
			unset( $palettes[ $request['id'] ] );
			return $palettes;
		}
	);
	colorplate_clear_page_caches();
	return colorplate_rest_library();
}
