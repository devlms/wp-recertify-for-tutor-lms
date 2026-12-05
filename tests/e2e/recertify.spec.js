// @ts-check
const { test, expect } = require( '@playwright/test' );
const { default: AxeBuilder } = require( '@axe-core/playwright' );
const { execSync } = require( 'child_process' );

const wp = ( cmd ) => execSync( `npx wp-env run cli wp ${ cmd }`, { encoding: 'utf8' } ).trim();

async function login( page ) {
	// wp-env's default local admin.
	await page.goto( '/wp-login.php' );
	await page.fill( '#user_login', 'admin' );
	await page.fill( '#user_pass', 'password' );
	await page.click( '#wp-submit' );
	await expect( page.locator( '#wpadminbar' ) ).toBeVisible();
}

async function axe( page ) {
	const results = await new AxeBuilder( { page } ).include( '.rftl' ).analyze();
	expect( results.violations.map( ( v ) => v.id ) ).toEqual( [] );
}

test( 'an admin turns on recertification and an expired learner is reset', async ( { page } ) => {
	wp( 'eval-file wp-content/plugins/wp-recertify-for-tutor-lms/tests/e2e/seed.php' );
	await login( page );

	await page.goto( '/wp-admin/admin.php?page=rftl' );
	const row = page.getByRole( 'row', { name: /Fire safety/ } );
	await expect( row ).toContainText( 'Off' );
	await axe( page );

	await row.getByRole( 'link', { name: /Set up/ } ).click();
	await expect( page.getByRole( 'heading', { name: /Fire safety/ } ) ).toBeVisible();

	// A reminder outside the validity is refused, inline.
	await page.getByLabel( 'Valid for (days)' ).fill( '365' );
	await page.getByLabel( 'Reminders (days before expiry)' ).fill( '400' );
	await page.getByRole( 'button', { name: 'Save' } ).click();
	await expect( page.locator( '.notice-error' ) ).toContainText( 'shorter than' );

	await page.getByLabel( 'Reminders (days before expiry)' ).fill( '30, 7' );
	await page.getByRole( 'button', { name: 'Save' } ).click();
	await expect( page.locator( '.notice-success' ) ).toBeVisible();

	const learners = page.getByRole( 'table', { name: 'Learners' } );
	await expect( learners.getByRole( 'row', { name: /Amina Haddad/ } ) ).toContainText( 'Valid' );
	await expect( learners.getByRole( 'row', { name: /Lucas Moreau/ } ) ).toContainText( 'Expiring soon' );
	await expect( learners.getByRole( 'row', { name: /Priya Nair/ } ) ).toContainText( 'Reset at next run' );
	await axe( page );

	wp( "eval 'RecertifyForTutorLMS\\Runner::run( time() );'" );
	await page.reload();
	await expect( learners.getByRole( 'row', { name: /Priya Nair/ } ) ).toContainText( 'Not completed' );
	await expect( page.locator( '.rftl' ) ).toContainText( '1 past certification' );

	await page.goto( '/wp-admin/admin.php?page=rftl' );
	await expect( page.getByRole( 'row', { name: /Fire safety/ } ) ).toContainText( '365 days' );
} );
