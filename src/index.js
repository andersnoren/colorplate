/**
 * Colorplate in the editor: the Color palette panel in a page's or post's
 * settings, and the page's choice sent along with autosaves.
 */
import apiFetch from '@wordpress/api-fetch';
import { select } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';
import { registerPlugin } from '@wordpress/plugins';

import Panel from './panel';
import './editor.scss';

// The editor sends an autosave with the title, content and excerpt only, and
// a preview shows what the autosave holds. The page's choice goes with it
// here, so the preview has the palette that is picked, saved or not.
apiFetch.use( ( options, next ) => {
	const { path = '', method, data } = options;
	if ( method === 'POST' && data && /\/autosaves(\?|$)/.test( path ) ) {
		const editor = select( editorStore );
		const choice = editor.getEditedPostAttribute( 'colorplate' );
		const ours = new RegExp(
			`/${ editor.getCurrentPostId() }/autosaves(\\?|$)`
		);
		if ( choice && ours.test( path ) ) {
			return next( {
				...options,
				data: {
					...data,
					colorplate: {
						palette: choice.palette ?? '',
						second: choice.second ?? '',
					},
				},
			} );
		}
	}
	return next( options );
} );

registerPlugin( 'colorplate', { render: Panel } );
