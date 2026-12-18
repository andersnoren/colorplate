/**
 * The palette dialog: the site's own palettes, made, named, edited,
 * duplicated and deleted. Opened from the Color palette panel, by users who
 * can edit the site's styles. It saves by itself, apart from the page.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import { useEffect, useMemo, useState } from '@wordpress/element';
/* eslint-disable @wordpress/no-unsafe-wp-apis */
import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	Modal,
	Notice,
	TextControl,
	__experimentalConfirmDialog as ConfirmDialog,
	__experimentalHStack as HStack,
	__experimentalItem as Item,
	__experimentalItemGroup as ItemGroup,
	__experimentalVStack as VStack,
} from '@wordpress/components';
/* eslint-enable @wordpress/no-unsafe-wp-apis */
import { plus } from '@wordpress/icons';

import { ColorGroup, ContrastNotice, FixedNote } from './colors';
import { Swatches } from './panel';

const same = ( a, b ) =>
	( a ?? '' ).toLowerCase() === ( b ?? '' ).toLowerCase();

/**
 * A palette to edit, made from one in the list: itself, or a copy of it.
 *
 * @param {Object}  palette A palette from PHP.
 * @param {boolean} copy    Whether to make a new palette from it.
 * @return {Object} What the dialog edits: `id` (empty until saved), `name`,
 *                  `colors`, `from` and `roles`.
 */
function draftOf( palette, copy ) {
	let name = palette.title;
	let from = palette.from ?? '';
	if ( copy && palette.kind === 'site' ) {
		/* translators: The name a new palette starts with. */
		name = __( 'New palette', 'colorplate' );
	} else if ( copy ) {
		/* translators: %s: The name of the palette this one is a copy of, such as Dusk. */
		name = sprintf( __( '%s (copy)', 'colorplate' ), palette.title );
	}
	if ( copy && palette.kind === 'theme' ) {
		from = palette.id.slice( 'theme:'.length );
	}
	return {
		id: copy ? '' : palette.id,
		name,
		colors: { ...palette.values },
		from,
		roles: palette.roles,
	};
}

/**
 * The dialog.
 *
 * @param {Object}                       props
 * @param {Object[]}                     props.palettes  Every palette, from PHP.
 * @param {Object}                       props.start     Where to start: `edit` (a palette id) or `copy` (the id of the palette to copy, '' for the site's colors).
 * @param {(palettes: Object[]) => void} props.onChange  Called with the palettes after a save or a delete.
 * @param {(id: string) => void}         props.onCreated Called with the id of a palette just made.
 * @param {(id: string) => void}         props.onSaved   Called with the id of a palette just changed or deleted.
 * @param {(live: Object|null) => void}  props.onPreview Called with what to show in the canvas: `{ id, colors }`, or null for the page's own palette.
 * @param {() => void}                   props.onClose   Closes the dialog.
 */
export default function Library( {
	palettes,
	start,
	onChange,
	onCreated,
	onSaved,
	onPreview,
	onClose,
} ) {
	const { colors: site = {}, fixed = [] } = window.colorplateEditor ?? {};
	const slots = useMemo(
		() => [ ...( site.theme ?? [] ), ...( site.custom ?? [] ) ],
		[ site ]
	);
	const custom = palettes.filter( ( palette ) => palette.kind === 'custom' );
	const themes = palettes.filter( ( palette ) => palette.kind === 'theme' );
	const find = ( id ) => palettes.find( ( palette ) => palette.id === id );

	const first = () => {
		if ( start.copy !== undefined && find( start.copy ) ) {
			return draftOf( find( start.copy ), true );
		}
		const palette = find( start.edit ) ?? custom[ 0 ];
		return palette ? draftOf( palette, false ) : null;
	};
	// The palette being edited, as it was when it was opened, and as it is.
	const [ opened, setOpened ] = useState( first );
	const [ draft, setDraft ] = useState( opened );
	// Whether the palette being edited is the new one the panel asked for,
	// which becomes the page's palette when it is saved.
	const [ forPage, setForPage ] = useState( start.copy !== undefined );
	const [ usage, setUsage ] = useState( {} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	// A question to answer before something is thrown away or deleted.
	const [ asking, setAsking ] = useState( null );

	const changed =
		!! draft &&
		( ! draft.id ||
			draft.name !== opened.name ||
			slots.some(
				( color ) =>
					! same(
						draft.colors[ color.slug ],
						opened.colors[ color.slug ]
					)
			) );

	// How many pages use each palette, asked for when the dialog opens.
	useEffect( () => {
		apiFetch( { path: '/colorplate/v1/palettes' } ).then(
			( response ) => setUsage( response.usage ?? {} ),
			() => {}
		);
	}, [] );

	// The canvas shows the palette being edited, changes included.
	useEffect( () => {
		if ( ! draft ) {
			onPreview( null );
			return;
		}
		let base = draft.id;
		if ( ! base ) {
			base = draft.from ? `theme:${ draft.from }` : '';
		}
		onPreview( { id: base, colors: draft.colors } );
	}, [ draft, onPreview ] );
	useEffect( () => () => onPreview( null ), [ onPreview ] );

	const open = ( next ) => {
		setForPage( false );
		setOpened( next );
		setDraft( next );
		setError( '' );
	};
	// Opens another palette, after asking if changes would be lost.
	const leaveFor = ( next ) => {
		if ( ! changed ) {
			open( next );
			return;
		}
		setAsking( {
			message: __( 'Discard the changes to this palette?', 'colorplate' ),
			/* translators: Button that throws away unsaved changes. */
			confirm: __( 'Discard', 'colorplate' ),
			then: () => open( next ),
		} );
	};
	const close = () => {
		if ( ! changed ) {
			onClose();
			return;
		}
		setAsking( {
			message: __( 'Discard the changes to this palette?', 'colorplate' ),
			confirm: __( 'Discard', 'colorplate' ),
			then: onClose,
		} );
	};

	const request = ( options, after ) => {
		setBusy( true );
		setError( '' );
		apiFetch( options ).then(
			( response ) => {
				setBusy( false );
				setUsage( response.usage ?? {} );
				onChange( response.palettes );
				after( response );
			},
			( failure ) => {
				setBusy( false );
				setError(
					failure?.message ??
						__( 'The palette couldn’t be saved.', 'colorplate' )
				);
			}
		);
	};
	const save = () =>
		request(
			{
				path: draft.id
					? `/colorplate/v1/palettes/${ draft.id.slice(
							'custom:'.length
						) }`
					: '/colorplate/v1/palettes',
				method: 'POST',
				data: {
					name: draft.name,
					colors: draft.colors,
					from: draft.from,
				},
			},
			( response ) => {
				const saved = response.palettes.find(
					( palette ) => palette.id === response.id
				);
				if ( ! draft.id && forPage ) {
					onCreated( response.id );
				}
				onSaved( response.id );
				if ( saved ) {
					open( draftOf( saved, false ) );
				}
			}
		);
	const remove = () =>
		request(
			{
				path: `/colorplate/v1/palettes/${ draft.id.slice(
					'custom:'.length
				) }`,
				method: 'DELETE',
			},
			( response ) => {
				onSaved( draft.id );
				const next = response.palettes.find(
					( palette ) => palette.kind === 'custom'
				);
				open( next ? draftOf( next, false ) : null );
			}
		);
	const used = draft?.id ? ( usage[ draft.id ] ?? 0 ) : 0;
	const askToDelete = () =>
		setAsking( {
			message: used
				? sprintf(
						/* translators: 1: The name of a palette. 2: The number of pages and posts that use it. */
						_n(
							'Delete “%1$s”? %2$d page uses it and will go back to the site’s colors.',
							'Delete “%1$s”? %2$d pages use it and will go back to the site’s colors.',
							used,
							'colorplate'
						),
						opened.name,
						used
					)
				: sprintf(
						/* translators: %s: The name of a palette. */
						__( 'Delete “%s”? No page uses it.', 'colorplate' ),
						opened.name
					),
			/* translators: Button that deletes a palette. */
			confirm: __( 'Delete', 'colorplate' ),
			then: remove,
		} );

	return (
		<Modal
			title={
				/* translators: Title of the dialog with the site's own palettes. */
				__( 'Your palettes', 'colorplate' )
			}
			onRequestClose={ close }
			size="large"
			className="colorplate-library"
		>
			<div className="colorplate-library__columns">
				<VStack spacing={ 3 } className="colorplate-library__list">
					{ !! custom.length && (
						<ItemGroup
							isBordered
							isSeparated
							aria-label={ __( 'Your palettes', 'colorplate' ) }
						>
							{ custom.map( ( palette ) => (
								<Item
									key={ palette.id }
									className="colorplate-item"
									aria-current={
										palette.id === draft?.id
											? 'true'
											: undefined
									}
									onClick={ () =>
										palette.id !== draft?.id &&
										leaveFor( draftOf( palette, false ) )
									}
								>
									<HStack justify="flex-start">
										<Swatches palette={ palette } />
										<span className="colorplate-item__title">
											{ palette.title }
										</span>
									</HStack>
								</Item>
							) ) }
						</ItemGroup>
					) }
					<DropdownMenu
						icon={ plus }
						text={ __( 'New palette', 'colorplate' ) }
						label={ __( 'New palette', 'colorplate' ) }
						toggleProps={ {
							variant: 'secondary',
							className: 'colorplate-library__new',
							__next40pxDefaultSize: true,
						} }
					>
						{ ( { onClose: closeMenu } ) => (
							<>
								<MenuGroup>
									<MenuItem
										onClick={ () => {
											leaveFor(
												draftOf( find( '' ), true )
											);
											closeMenu();
										} }
									>
										{ __(
											'From the site’s colors',
											'colorplate'
										) }
									</MenuItem>
								</MenuGroup>
								<MenuGroup
									label={
										/* translators: Heading in a menu, over the palettes a new one can be copied from. */
										__( 'As a copy of', 'colorplate' )
									}
								>
									{ [ ...themes, ...custom ].map(
										( palette ) => (
											<MenuItem
												key={ palette.id }
												onClick={ () => {
													leaveFor(
														draftOf( palette, true )
													);
													closeMenu();
												} }
											>
												{ palette.title }
											</MenuItem>
										)
									) }
								</MenuGroup>
							</>
						) }
					</DropdownMenu>
				</VStack>
				<VStack spacing={ 4 } className="colorplate-library__editor">
					{ ! draft && (
						<p>
							{ __(
								'Palettes you make here can be chosen for any page or post, next to the theme’s own.',
								'colorplate'
							) }
						</p>
					) }
					{ draft && (
						<>
							<TextControl
								label={
									/* translators: Label of the field for a palette's name. */
									__( 'Name', 'colorplate' )
								}
								value={ draft.name }
								maxLength={ 80 }
								onChange={ ( name ) =>
									setDraft( { ...draft, name } )
								}
								__next40pxDefaultSize
								__nextHasNoMarginBottom
							/>
							<ColorGroup
								colors={ slots.map( ( color ) => ( {
									name: color.name,
									slug: color.slug,
									color:
										draft.colors[ color.slug ] ??
										color.color,
									was: color.color,
								} ) ) }
								onChange={ ( slug, color ) =>
									setDraft( {
										...draft,
										colors: {
											...draft.colors,
											[ slug ]: color,
										},
									} )
								}
								changed={ slots.some(
									( color ) =>
										! same(
											draft.colors[ color.slug ],
											opened.colors[ color.slug ]
										)
								) }
								onReset={ () =>
									setDraft( {
										...draft,
										colors: { ...opened.colors },
									} )
								}
							/>
							<ContrastNotice
								values={ draft.colors }
								roles={ draft.roles }
								slots={ slots }
							/>
							<FixedNote fixed={ draft.from ? [] : fixed } />
							{ error && (
								<Notice status="error" isDismissible={ false }>
									{ error }
								</Notice>
							) }
							<HStack
								className="colorplate-library__footer"
								alignment="top"
							>
								<p className="colorplate-library__usage">
									{ !! draft.id &&
										sprintf(
											/* translators: %d: The number of pages and posts that use the palette. */
											_n(
												'Used on %d page.',
												'Used on %d pages.',
												used,
												'colorplate'
											),
											used
										) }{ ' ' }
									{ !! draft.id &&
										!! used &&
										__(
											'Saving changes them at once.',
											'colorplate'
										) }
								</p>
								<HStack expanded={ false } spacing={ 2 }>
									{ !! draft.id && (
										<>
											<Button
												variant="tertiary"
												isDestructive
												disabled={ busy }
												onClick={ askToDelete }
												__next40pxDefaultSize
											>
												{ __( 'Delete', 'colorplate' ) }
											</Button>
											<Button
												variant="tertiary"
												disabled={ busy }
												onClick={ () =>
													leaveFor(
														draftOf(
															find( draft.id ),
															true
														)
													)
												}
												__next40pxDefaultSize
											>
												{
													/* translators: Button that makes a copy of a palette, to edit. */
													__(
														'Duplicate',
														'colorplate'
													)
												}
											</Button>
										</>
									) }
									<Button
										variant="primary"
										isBusy={ busy }
										disabled={ busy || ! changed }
										accessibleWhenDisabled
										onClick={ save }
										__next40pxDefaultSize
									>
										{ __( 'Save', 'colorplate' ) }
									</Button>
								</HStack>
							</HStack>
						</>
					) }
				</VStack>
			</div>
			{ asking && (
				<ConfirmDialog
					isOpen
					confirmButtonText={ asking.confirm }
					onConfirm={ () => {
						const { then } = asking;
						setAsking( null );
						then();
					} }
					onCancel={ () => setAsking( null ) }
				>
					{ asking.message }
				</ConfirmDialog>
			) }
		</Modal>
	);
}
