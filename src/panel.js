/**
 * The Color palette panel in a page's or post's settings.
 */
import { __, _x, sprintf } from '@wordpress/i18n';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
// The experimental components are the ones core's own sidebars use (ItemGroup
// for the rows in Styles → Colors), so the panel looks like the rest of the
// editor. Recheck them on each release.
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	Dropdown,
	FlexItem,
	MenuGroup,
	MenuItem,
	NavigableMenu,
	__experimentalHStack as HStack,
	__experimentalItem as Item,
	__experimentalItemGroup as ItemGroup,
} from '@wordpress/components';
/* eslint-enable @wordpress/no-unsafe-wp-apis */
import { check } from '@wordpress/icons';

import { usePreview } from './preview';

/**
 * A palette's first four colors as stripes, as core previews color variations
 * in Styles → Browse styles. The white base keeps semitransparent colors
 * from showing the sidebar through them.
 *
 * Hidden from screen readers: the title beside it names the palette.
 *
 * @param {Object}   props
 * @param {string[]} props.colors Colors.
 */
function Swatches( { colors } ) {
	return (
		<span className="colorplate-swatches" aria-hidden="true">
			{ colors.map( ( color, index ) => (
				<span key={ index } style={ { background: color } } />
			) ) }
		</span>
	);
}

/**
 * The palette picker: a row that opens a menu under it, with the site's
 * colors first and the theme's palettes grouped into dark and light.
 *
 * @param {Object}               props
 * @param {Object[]}             props.palettes Palettes to choose from, the site's colors first.
 * @param {Object}               props.value    The chosen palette.
 * @param {(id: string) => void} props.onChange Called with a palette's id.
 */
function PalettePicker( { palettes, value, onChange } ) {
	const [ site, ...others ] = palettes;
	const groups = [
		{
			label: _x( 'Light', 'group of palettes', 'colorplate' ),
			palettes: others.filter( ( palette ) => ! palette.dark ),
		},
		{
			label: _x( 'Dark', 'group of palettes', 'colorplate' ),
			palettes: others.filter( ( palette ) => palette.dark ),
		},
	];
	// The side the site's own colors are on comes first.
	if ( site.dark ) {
		groups.reverse();
	}
	const shown = groups.filter( ( group ) => group.palettes.length );
	const renderItem = ( palette, close ) => (
		<MenuItem
			key={ palette.id }
			role="menuitemradio"
			className="components-menu-items-choice"
			isSelected={ palette.id === value.id }
			icon={ palette.id === value.id ? check : null }
			onClick={ () => {
				onChange( palette.id );
				close();
			} }
		>
			<HStack justify="flex-start">
				<Swatches colors={ palette.colors } />
				<span className="colorplate-item__title">
					{ palette.title }
				</span>
			</HStack>
		</MenuItem>
	);
	return (
		<Dropdown
			className="colorplate-dropdown"
			popoverProps={ { placement: 'bottom-start', shift: true } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<ItemGroup isBordered isSeparated>
					<Item
						className="colorplate-item"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						aria-haspopup="menu"
						aria-label={ sprintf(
							/* translators: %s: The name of the chosen palette, such as Evening. The button opens the list of palettes. */
							__( 'Color palette: %s', 'colorplate' ),
							value.title
						) }
					>
						<HStack justify="flex-start">
							<Swatches colors={ value.colors } />
							<FlexItem
								isBlock
								className="colorplate-item__title"
							>
								{ value.title }
							</FlexItem>
						</HStack>
					</Item>
				</ItemGroup>
			) }
			renderContent={ ( { onClose } ) => (
				<NavigableMenu
					role="menu"
					aria-label={ __( 'Color palette', 'colorplate' ) }
					className="colorplate-dropdown__content"
				>
					<MenuGroup>{ renderItem( site, onClose ) }</MenuGroup>
					{ shown.map( ( group ) => (
						<MenuGroup
							key={ group.label }
							label={ shown.length > 1 ? group.label : undefined }
						>
							{ group.palettes.map( ( palette ) =>
								renderItem( palette, onClose )
							) }
						</MenuGroup>
					) ) }
				</NavigableMenu>
			) }
		/>
	);
}

/**
 * The panel. It also shows the page's palette in the canvas, for everyone
 * editing the page, whether they can change it or not.
 */
export default function Panel() {
	const { postType, postId, saved, choice } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postType: editor.getCurrentPostType(),
			postId: editor.getCurrentPostId(),
			saved: editor.getCurrentPost()?.colorplate,
			choice: editor.getEditedPostAttribute( 'colorplate' ),
		};
	}, [] );
	const { editPost } = useDispatch( editorStore );
	const { palettes = [], postTypes = [] } = window.colorplateEditor ?? {};

	const supported = postTypes.includes( postType ) && !! saved;
	// A palette that is gone (another theme's, or removed in a theme update)
	// shows as Default. The stored choice stays until another one is made.
	const chosen =
		( supported &&
			palettes.find( ( palette ) => palette.id === choice?.palette ) ) ||
		palettes[ 0 ];
	usePreview( chosen?.id ?? '', postId );

	if ( ! supported || saved.can_pick === false || ! chosen ) {
		return null;
	}
	const named = palettes
		// A palette with the colors the site has now would change nothing,
		// unless the page already has it.
		.filter( ( palette ) => ! palette.same || palette.id === chosen.id )
		.map( ( palette ) =>
			palette.id
				? palette
				: {
						...palette,
						title:
							/* translators: The choice of no palette for a page: the page keeps the site's own colors. */
							_x( 'Default', 'no palette', 'colorplate' ),
					}
		);
	return (
		<PluginDocumentSettingPanel
			name="palette"
			title={ __( 'Color palette', 'colorplate' ) }
			className="colorplate-panel"
		>
			<PalettePicker
				palettes={ named }
				value={ named.find( ( palette ) => palette.id === chosen.id ) }
				onChange={ ( id ) =>
					editPost( {
						colorplate: {
							palette: id,
							second: choice?.second ?? '',
						},
					} )
				}
			/>
			<p className="colorplate-help components-base-control__help">
				{ chosen.id
					? __(
							'Used on this page’s own view. The rest of the site keeps its colors.',
							'colorplate'
						)
					: __(
							'This page has the site’s colors. Choose a palette to give it its own.',
							'colorplate'
						) }
			</p>
		</PluginDocumentSettingPanel>
	);
}
