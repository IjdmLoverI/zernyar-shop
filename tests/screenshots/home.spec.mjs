import { expect, test } from '@playwright/test';

test( 'the home page of the store, for the README', async ( { page } ) => {
	await page.goto( '/', { waitUntil: 'networkidle' } );
	await expect( page.getByRole( 'heading', { level: 1 } ) ).toBeVisible();
	await page.evaluate( () => document.fonts.ready );
	await page.screenshot( { path: 'docs/img/home.png' } );
} );
