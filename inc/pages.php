<?php
/**
 * The page's setting: which palettes a page or post has, stored in post meta
 * by theme, and offered to the editor as a REST field.
 *
 * A REST field of the plugin's own, since WordPress saves post meta from the
 * editor only for post types that support custom fields, and many don't.
 * The meta key is registered for revisions, so WordPress copies it to each
 * revision, restores it with one, and reads an autosave's value in a preview.
 * Stored as JSON text: `{"<theme>":{"palette":"theme:evening","second":""}}`.
 *
 * @package Colorplate
 */

defined( 'ABSPATH' ) || exit;

/**
 * Returns the post types whose posts can have a palette: those with a public
 * view of their own that are edited in the block editor.
 *
 * @return string[]
 */
function colorplate_get_post_types() {
	$types = array();
	foreach ( get_post_types( array(), 'objects' ) as $type ) {
		if ( 'attachment' !== $type->name && is_post_type_viewable( $type ) && use_block_editor_for_post_type( $type->name ) ) {
			$types[] = $type->name;
		}
	}
	/**
	 * Filters the post types whose posts can have a palette.
	 *
	 * @param string[] $types Post type names.
	 */
	return array_values( array_unique( array_filter( (array) apply_filters( 'colorplate_post_types', $types ), 'post_type_exists' ) ) );
}

/**
 * Returns a palette id if it's in a form the plugin stores, else ''.
 *
 * @param mixed $id `theme:<slug>`, `custom:<id>` or `lamplighter:own`.
 * @return string
 */
function colorplate_sanitize_id( $id ) {
	return is_string( $id ) && preg_match( '/^(?:(?:theme|custom):[a-z0-9_-]+|lamplighter:own)$/', $id ) ? $id : '';
}

/**
 * Sanitizes one theme's choice for a page: its palette and a second one for
 * the other mode.
 *
 * @param mixed $choice The choice.
 * @return array `palette` and `second`, each a palette id or ''.
 */
function colorplate_sanitize_choice( $choice ) {
	$choice = is_array( $choice ) ? $choice : array();
	return array(
		'palette' => colorplate_sanitize_id( $choice['palette'] ?? '' ),
		'second'  => colorplate_sanitize_id( $choice['second'] ?? '' ),
	);
}

/**
 * Sanitizes the setting: choices by theme. Themes with nothing chosen are
 * left out.
 *
 * @param mixed $value The setting, as an array or as the JSON it is stored as.
 * @return array
 */
function colorplate_sanitize_meta( $value ) {
	$value = is_string( $value ) ? json_decode( $value, true ) : $value;
	$out   = array();
	foreach ( is_array( $value ) ? $value : array() as $theme => $choice ) {
		$choice = colorplate_sanitize_choice( $choice );
		if ( preg_match( '/^[\w.-]+$/', (string) $theme ) && ( $choice['palette'] || $choice['second'] ) ) {
			$out[ $theme ] = $choice;
		}
	}
	return $out;
}

/**
 * Sanitizes the setting as it is stored: JSON text, or '' for nothing.
 *
 * Text and not an array, because WordPress reads a post's meta from its
 * autosave in a preview, and that reading returns nothing for an array.
 *
 * @param mixed $value The setting.
 * @return string
 */
function colorplate_sanitize_meta_value( $value ) {
	$meta = colorplate_sanitize_meta( $value );
	return $meta ? wp_json_encode( $meta ) : '';
}

/**
 * Registers the meta key, for every post type.
 */
function colorplate_register_meta() {
	register_post_meta(
		'',
		'_colorplate',
		array(
			'type'              => 'string',
			'single'            => true,
			'sanitize_callback' => 'colorplate_sanitize_meta_value',
			'auth_callback'     => '__return_false',
			'revisions_enabled' => true,
		)
	);
}

/**
 * Returns a page's choice for the active theme.
 *
 * @param int $post_id Post ID.
 * @return array `palette` and `second`, each a palette id or ''.
 */
function colorplate_get_choice( $post_id ) {
	$meta = colorplate_sanitize_meta( get_post_meta( $post_id, '_colorplate', true ) );
	return colorplate_sanitize_choice( $meta[ get_stylesheet() ] ?? array() );
}

/**
 * Saves a page's choice for the active theme, keeping its choices for other
 * themes. Also used for an autosave, by its own ID.
 *
 * @param int   $post_id Post ID.
 * @param mixed $choice  `palette` and `second`.
 */
function colorplate_set_choice( $post_id, $choice ) {
	$meta   = colorplate_sanitize_meta( get_metadata_raw( 'post', $post_id, '_colorplate', true ) );
	$choice = colorplate_sanitize_choice( $choice );
	if ( $choice['palette'] || $choice['second'] ) {
		$meta[ get_stylesheet() ] = $choice;
	} else {
		unset( $meta[ get_stylesheet() ] );
	}
	if ( $meta ) {
		update_metadata( 'post', $post_id, '_colorplate', wp_slash( wp_json_encode( $meta ) ) );
	} else {
		delete_metadata( 'post', $post_id, '_colorplate' );
	}
}

/**
 * Whether the current user can pick a palette for a post: anyone who can edit
 * it, unless a filter says otherwise.
 *
 * @param int $post_id Post ID.
 * @return bool
 */
function colorplate_can_pick( $post_id ) {
	/**
	 * Filters whether the current user can pick a palette for a post.
	 *
	 * @param bool $can     Whether the user can edit the post.
	 * @param int  $post_id Post ID.
	 */
	return (bool) apply_filters( 'colorplate_can_pick', current_user_can( 'edit_post', $post_id ), $post_id );
}

/**
 * Registers the REST field the editor reads and saves the choice through.
 */
function colorplate_register_rest_field() {
	$id = array(
		'type'    => 'string',
		'pattern' => '^((theme|custom):[a-z0-9_-]+|lamplighter:own)?$',
	);
	register_rest_field(
		colorplate_get_post_types(),
		'colorplate',
		array(
			'get_callback'    => fn( $post ) => colorplate_get_choice( $post['id'] ) + array( 'can_pick' => colorplate_can_pick( $post['id'] ) ),
			'update_callback' => 'colorplate_update_rest_field',
			'schema'          => array(
				'description' => __( 'The color palettes of this page, for the active theme.', 'colorplate' ),
				'type'        => 'object',
				'context'     => array( 'edit' ),
				'properties'  => array(
					'palette'  => $id,
					'second'   => $id,
					'can_pick' => array(
						'type'     => 'boolean',
						'readonly' => true,
					),
				),
			),
		)
	);
}

/**
 * Saves the REST field.
 *
 * @param mixed   $value The choice sent.
 * @param WP_Post $post  The post.
 * @return true|WP_Error
 */
function colorplate_update_rest_field( $value, $post ) {
	if ( ! colorplate_can_pick( $post->ID ) ) {
		return new WP_Error( 'colorplate_cannot_pick', __( 'Sorry, you are not allowed to change this page’s color palette.', 'colorplate' ), array( 'status' => rest_authorization_required_code() ) );
	}
	colorplate_set_choice( $post->ID, $value );
	return true;
}

/**
 * Copies the choice to an autosave. WordPress saves post meta sent as `meta`
 * with an autosave, but not registered REST fields, and a preview of a
 * published post reads the autosave. An autosave sent without a choice gets
 * the post's own, so the preview doesn't lose it.
 *
 * @param WP_REST_Response|WP_HTTP_Response|WP_Error|mixed $response The response.
 * @param array                                            $handler  The route's handler.
 * @param WP_REST_Request                                  $request  The request.
 * @return mixed The response, unchanged.
 */
function colorplate_save_autosave( $response, $handler, $request ) {
	if ( 'POST' !== $request->get_method() || is_wp_error( $response ) || ! preg_match( '#^/wp/v2/[\w-]+/(\d+)/autosaves$#', $request->get_route(), $match ) ) {
		return $response;
	}
	$parent = get_post( (int) $match[1] );
	$data   = rest_ensure_response( $response )->get_data();
	if ( $parent && ! empty( $data['id'] ) && in_array( $parent->post_type, colorplate_get_post_types(), true ) && colorplate_can_pick( $parent->ID ) ) {
		// The autosave of a draft is the draft itself; otherwise a revision.
		$autosave = get_post( (int) $data['id'] );
		if ( $autosave && in_array( (int) $parent->ID, array( (int) $autosave->ID, (int) $autosave->post_parent ), true ) ) {
			colorplate_set_choice( $autosave->ID, $request['colorplate'] ?? colorplate_sanitize_meta( get_metadata_raw( 'post', $parent->ID, '_colorplate', true ) )[ get_stylesheet() ] ?? array() );
		}
	}
	return $response;
}
