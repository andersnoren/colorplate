/**
 * Shows a palette in the editor's canvas, by putting the global styles and
 * color settings the server built for it in place of the site's own in the
 * editor's settings. WordPress then styles the canvas with them as it does
 * with its own, in the post editor and the Site Editor, and the color
 * pickers show the palette's colors.
 */
import apiFetch from '@wordpress/api-fetch';
import { dispatch, select, subscribe } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { useEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { addQueryArgs } from '@wordpress/url';

// The types of the global styles a palette's own take the place of: the
// editor's entries for the variables, the preset classes and the styles.
const SWAPPED = [ 'presets', 'theme' ];
// The color settings a palette's own take the place of.
const COLOR_KEYS = [ 'palette', 'gradients', 'duotone' ];

// Previews by palette id: the page's own palette from PHP, the rest as they
// are picked.
const previews = new Map();
// Color settings that are a palette's, to tell them from the site's.
const ourColors = new WeakSet();

const keep = ( id, preview ) => {
	if ( preview?.color?.palette ) {
		ourColors.add( preview.color.palette );
	}
	previews.set( id, Promise.resolve( preview ) );
	return preview;
};
Object.entries( window.colorplateEditor?.previews ?? {} ).forEach(
	( [ id, preview ] ) => keep( id, preview )
);

/**
 * Returns a palette's preview, from the server the first time.
 *
 * @param {string} id     Palette id.
 * @param {number} postId The post being edited.
 * @return {Promise<Object>} The preview.
 */
function getPreview( id, postId ) {
	if ( ! previews.has( id ) ) {
		previews.set(
			id,
			apiFetch( {
				path: addQueryArgs( '/colorplate/v1/preview', {
					palette: id,
					post: postId,
				} ),
			} ).then(
				( preview ) => keep( id, preview ),
				( error ) => {
					// Asked for again the next time it is picked.
					previews.delete( id );
					throw error;
				}
			)
		);
	}
	return previews.get( id );
}

// The preview to show, or null for the site's own colors.
let wanted = null;
// The site's own styles taken out for a preview, to put back after it, and
// the site's color settings as last seen.
let removed = [];
let heldColor = null;
// The settings as they were after the last look, and when changes were made.
let seen = null;
let busy = false;
let changes = [];
let retry = null;

const isOurs = ( style ) => !! style?.colorplate;
const isSwapped = ( style ) =>
	isOurs( style ) ||
	( style?.isGlobalStyles && SWAPPED.includes( style.__unstableType ) );

/**
 * Returns the styles with the wanted preview's in place of the site's, or
 * the site's back in place.
 *
 * Where the editor has the server's global styles (entries of those types),
 * the preview's take their place. Where it builds its global styles itself
 * and has none of those types (the Site Editor, and the post editor in newer
 * versions), nothing is taken out and the preview's go after them.
 *
 * @param {Object[]} styles The editor's styles.
 * @return {Object[]} The styles to set.
 */
function composeStyles( styles ) {
	const site = styles.filter(
		( style ) => isSwapped( style ) && ! isOurs( style )
	);
	const hasOurs = styles.some( isOurs );
	const rest = styles.filter( ( style ) => ! isSwapped( style ) );
	let at = styles.findIndex( isSwapped );
	if ( at < 0 ) {
		at = rest.reduce(
			( last, style, index ) =>
				style?.isGlobalStyles ? index + 1 : last,
			0
		);
	}
	let insert;
	if ( wanted ) {
		insert = wanted.styles;
		if ( site.length ) {
			removed = site;
		} else if ( ! hasOurs ) {
			// The editor has set its styles again without the ones taken
			// out, so they aren't ours to put back.
			removed = [];
		}
	} else {
		insert = site.length || ! hasOurs ? site : removed;
		removed = [];
	}
	return [ ...rest.slice( 0, at ), ...insert, ...rest.slice( at ) ];
}

/**
 * Returns the editor's features with the wanted preview's colors, or the
 * site's back in place.
 *
 * @param {Object|undefined} features The editor's features.
 * @return {Object|undefined} The features to set.
 */
function composeFeatures( features ) {
	if ( ! features ) {
		return features;
	}
	const color = features.color ?? {};
	if ( ! ourColors.has( color.palette ) ) {
		heldColor = color;
	}
	const from = wanted?.color ?? heldColor;
	if (
		! from ||
		COLOR_KEYS.every( ( key ) => color[ key ] === from[ key ] )
	) {
		return features;
	}
	const next = { ...color };
	COLOR_KEYS.forEach( ( key ) => {
		if ( from[ key ] === undefined ) {
			delete next[ key ];
		} else {
			next[ key ] = from[ key ];
		}
	} );
	return { ...features, color: next };
}

/**
 * Brings the editor's settings in line with the wanted preview. Called when
 * the preview changes and whenever the editor's settings do, since the
 * editor sets its styles again from time to time (in the Site Editor, on
 * every change under Styles).
 *
 * @param {boolean} asked Whether the user asked for the change.
 */
function sync( asked = false ) {
	if ( busy ) {
		return;
	}
	const settings = select( editorStore ).getEditorSettings();
	if ( settings === seen ) {
		return;
	}
	const styles = settings.styles ?? [];
	const nextStyles = composeStyles( styles );
	const nextFeatures = composeFeatures( settings.__experimentalFeatures );
	const same =
		nextFeatures === settings.__experimentalFeatures &&
		nextStyles.length === styles.length &&
		nextStyles.every( ( style, index ) => style === styles[ index ] );
	if ( same ) {
		seen = settings;
		return;
	}
	// Putting the preview back after the editor has set its styles again:
	// no more than a few times a second, whatever the editor does. A change
	// the user asked for goes through at once.
	if ( asked !== true ) {
		const now = Date.now();
		changes = changes.filter( ( time ) => now - time < 2000 );
		if ( changes.length >= 10 ) {
			retry = retry ?? setTimeout( later, 500 );
			return;
		}
		changes.push( now );
	}
	busy = true;
	dispatch( editorStore ).updateEditorSettings( {
		styles: nextStyles,
		...( nextFeatures ? { __experimentalFeatures: nextFeatures } : {} ),
	} );
	busy = false;
	seen = select( editorStore ).getEditorSettings();
}

function later() {
	retry = null;
	sync();
}

let subscribed = false;

/**
 * Sets the preview to show.
 *
 * @param {Object|null} preview A preview, or null for the site's colors.
 * @param {Object|null} live    Colors by slug to show over it: the ones being
 *                              edited in the palette dialog.
 */
function show( preview, live = null ) {
	wanted = preview;
	if ( live ) {
		// The palette's colors are CSS variables, so new values for them
		// are all it takes to show a change before it is saved.
		const css = `:root{${ Object.entries( live )
			.map(
				( [ slug, color ] ) =>
					`--wp--preset--color--${ slug }:${ color }`
			)
			.join( ';' ) }}`;
		wanted = {
			styles: [
				...( preview?.styles ?? [] ),
				{ css, isGlobalStyles: true, colorplate: 'live' },
			],
			color: preview?.color,
		};
	}
	seen = null;
	if ( ! subscribed ) {
		subscribed = true;
		subscribe( () => sync(), editorStore );
	}
	sync( true );
}

/**
 * Forgets a palette's preview, after the palette changed.
 *
 * @param {string} id Palette id.
 */
export function forgetPreview( id ) {
	previews.delete( id );
}

/**
 * Shows a palette in the canvas while the component using it is mounted.
 *
 * @param {string}      id      Palette id, or '' for the site's colors.
 * @param {number}      postId  The post being edited.
 * @param {Object|null} live    Colors by slug to show over the palette.
 * @param {number}      version Changes when the palette's preview has to be
 *                              asked for again.
 */
export function usePreview( id, postId, live = null, version = 0 ) {
	useEffect( () => {
		if ( ! id ) {
			show( null, live );
			return;
		}
		let current = true;
		getPreview( id, postId ).then(
			( preview ) => {
				if ( current ) {
					show( preview, live );
				}
			},
			() => {
				if ( current ) {
					show( null, live );
					dispatch( noticesStore ).createErrorNotice(
						__(
							'The palette couldn’t be shown in the editor.',
							'colorplate'
						),
						{ type: 'snackbar', id: 'colorplate-preview' }
					);
				}
			}
		);
		return () => {
			current = false;
		};
	}, [ id, postId, live, version ] );
	useEffect( () => () => show( null ), [] );
}
