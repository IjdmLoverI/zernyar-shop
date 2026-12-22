import { expect, test } from '@playwright/test';
import { addCoffee } from './helpers.mjs';

// Every width the store is checked at, and two window heights: a normal one and a short one.
const WIDTHS = [ 320, 390, 600, 768, 900, 962, 1024, 1100, 1366, 1920 ];
const SIZES = [
	...WIDTHS.map( ( width ) => ( { width, height: 700 } ) ),
	{ width: 390, height: 900 },
	{ width: 1366, height: 900 },
];

// Both languages, and a long word that cannot wrap.
const LONG = 'x'.repeat( 90 );
const PAGES = [
	[ 'home', '/' ],
	[ 'catalog', '/shop/' ],
	[ 'product', '/product/ethiopia-yirgacheffe/' ],
	[ 'delivery', '/delivery/' ],
	[ 'empty cart', '/cart/' ],
	[ 'not found', '/no-such-page/' ],
	[ 'search with a long word', `/?s=${ LONG }&post_type=product` ],
	[ 'English home', '/en/' ],
	[ 'English catalog', '/en/shop/' ],
];

/**
 * Finds layout faults in the page as it is now. Returns a list of short descriptions.
 * Hidden, off-screen drawers and screen-reader-only text are not counted.
 */
function findFaults() {
	const faults = [];
	const vw = document.documentElement.clientWidth;
	const describe = ( el ) =>
		el.tagName.toLowerCase() +
		( el.id ? `#${ el.id }` : '' ) +
		( typeof el.className === 'string' && el.className
			? '.' + el.className.trim().split( /\s+/ ).slice( 0, 2 ).join( '.' )
			: '' );
	const visible = ( el ) => {
		const s = getComputedStyle( el );
		if (
			s.display === 'none' ||
			s.visibility === 'hidden' ||
			Number( s.opacity ) === 0
		) {
			return false;
		}
		const r = el.getBoundingClientRect();
		return r.width > 1 && r.height > 1;
	};
	// An element inside a closed drawer, an aria-hidden panel or a clipped screen-reader block.
	const closedFilters = ( el ) => {
		const overlay = el.closest( '.wc-block-product-filters__overlay' );
		return (
			overlay &&
			document.querySelector( '.wc-block-product-filters__open-overlay' ) &&
			visible( document.querySelector( '.wc-block-product-filters__open-overlay' ) ) &&
			! overlay.closest( '.is-overlay-opened' )
		);
	};
	const hiddenAncestor = ( el ) =>
		closedFilters( el ) ||
		el.closest(
			'[aria-hidden="true"], .screen-reader-text, [hidden], .wc-block-mini-cart__drawer:not(.is-open)'
		);

	if ( document.documentElement.scrollWidth > vw ) {
		faults.push(
			`page scrolls sideways: ${ document.documentElement.scrollWidth } > ${ vw }, widest: ${ [ ...document.body.querySelectorAll( '*' ) ].filter( ( e ) => e.getBoundingClientRect().right > vw + 0.5 && visible( e ) ).slice( 0, 4 ).map( describe ).join( ' ' ) }`
		);
	}

	for ( const el of document.body.querySelectorAll( '*' ) ) {
		if ( [ 'SCRIPT', 'STYLE', 'SVG', 'PATH' ].includes( el.tagName ) ) {
			continue;
		}
		if ( ! visible( el ) || hiddenAncestor( el ) ) {
			continue;
		}
		const s = getComputedStyle( el );
		const r = el.getBoundingClientRect();
		const fixedOrAbsolute = [ 'fixed', 'absolute' ].includes( s.position );

		// Visible content cut off at the right or left edge of the window.
		if (
			! fixedOrAbsolute &&
			( r.right > vw + 1 || r.left < -1 ) &&
			el.children.length === 0 &&
			el.textContent.trim() !== ''
		) {
			faults.push(
				`text outside the window: ${ describe( el ) } ${ Math.round(
					r.left
				) }..${ Math.round( r.right ) } of ${ vw }`
			);
		}

		// A box that scrolls on its own: text squeezed into a small scrolling area.
		const scrollsY =
			[ 'auto', 'scroll' ].includes( s.overflowY ) &&
			el.scrollHeight > el.clientHeight + 1;
		const scrollsX =
			[ 'auto', 'scroll' ].includes( s.overflowX ) &&
			el.scrollWidth > el.clientWidth + 1;
		if (
			( scrollsY || scrollsX ) &&
			! el.closest( '[role=dialog], .has-modal-open' ) &&
			el !== document.body &&
			el !== document.documentElement
		) {
			faults.push( `scrolls inside itself: ${ describe( el ) }` );
		}

		// Text cut off by its own box.
		const clips = [ 'hidden', 'clip' ].includes( s.overflowX );
		if (
			clips &&
			el.children.length === 0 &&
			el.textContent.trim() !== '' &&
			el.scrollWidth > el.clientWidth + 1 &&
			s.textOverflow !== 'ellipsis'
		) {
			faults.push( `text cut off: ${ describe( el ) }` );
		}
	}

	// Buttons and links that sit on top of each other inside the header.
	const items = [
		...document.querySelectorAll(
			'.site-header a, .site-header button, .site-header input, .site-header select'
		),
	].filter(
		( el ) =>
			! document.querySelector( '.has-modal-open' ) &&
			visible( el ) &&
			! hiddenAncestor( el )
	);
	for ( let i = 0; i < items.length; i++ ) {
		for ( let j = i + 1; j < items.length; j++ ) {
			if ( items[ i ].contains( items[ j ] ) || items[ j ].contains( items[ i ] ) ) {
				continue;
			}
			const a = items[ i ].getBoundingClientRect();
			const b = items[ j ].getBoundingClientRect();
			const w = Math.min( a.right, b.right ) - Math.max( a.left, b.left );
			const h = Math.min( a.bottom, b.bottom ) - Math.max( a.top, b.top );
			if ( w > 4 && h > 4 ) {
				faults.push(
					`header items overlap: ${ describe( items[ i ] ) } and ${ describe( items[ j ] ) }`
				);
			}
		}
	}
	return [ ...new Set( faults ) ];
}

async function check( page, label ) {
	// Let the layout settle after a resize, and fonts and images load.
	await page.evaluate( () => document.fonts.ready );
	await page.waitForTimeout( 150 );
	const faults = await page.evaluate( findFaults );
	const { width, height } = page.viewportSize();
	expect( faults, `${ label } at ${ width }x${ height }` ).toEqual( [] );
}

for ( const [ name, path ] of PAGES ) {
	test( `no broken layout: ${ name }`, async ( { page } ) => {
		await page.goto( path, { waitUntil: 'load' } );
		for ( const size of SIZES ) {
			await page.setViewportSize( size );
			await check( page, name );
		}
	} );
}

test( 'no broken layout: cart and checkout with items', async ( { page } ) => {
	await addCoffee( page, 'kenya-nyeri' );
	for ( const path of [ '/cart/', '/checkout/' ] ) {
		await page.goto( path );
		await page
			.locator( '.wc-block-components-totals-footer-item' )
			.first()
			.waitFor();
		for ( const size of SIZES ) {
			await page.setViewportSize( size );
			await check( page, path );
		}
	}
} );

test( 'no broken layout: menu and mini-cart open on a narrow window', async ( {
	page,
} ) => {
	await addCoffee( page, 'kenya-nyeri' );
	for ( const size of [
		{ width: 320, height: 700 },
		{ width: 390, height: 700 },
		{ width: 600, height: 700 },
		{ width: 768, height: 700 },
	] ) {
		await page.setViewportSize( size );
		await page.goto( '/' );
		const open = page.locator(
			'.wp-block-navigation__responsive-container-open'
		);
		if ( await open.isVisible() ) {
			await open.click();
			await page
				.locator( '.wp-block-navigation__responsive-container.is-menu-open' )
				.waitFor();
			await check( page, 'menu open' );
			await page
				.locator( '.wp-block-navigation__responsive-container-close' )
				.click();
		}
		await page.locator( '.wc-block-mini-cart__button' ).first().click();
		await page.locator( '.wc-block-mini-cart__drawer' ).waitFor();
		await check( page, 'mini-cart open' );
	}
} );
