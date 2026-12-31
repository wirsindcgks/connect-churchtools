/**
 * Die Einzelansicht unter einer Elternseite (Frontend\HostedPage), einmal durch
 * das echte WordPress: Inhaltstausch, Titel, Canonical, Weiterleitung und 404
 * haengen an Hooks, die der Nachbau der Unit-Tests nicht ausfuehrt.
 */

const { test, expect } = require('@playwright/test');

test('Terminseite ersetzt den Inhalt ihrer Elternseite', async ({ page }) => {
	await page.goto('/bt-liste/');
	const address = await page.locator('.ctp-events__card-trigger').first().getAttribute('href');

	const response = await page.goto(address);
	expect(response.status()).toBe(200);
	// Keine Weiterleitung zurueck auf die Elternseite (redirect_canonical).
	expect(new URL(page.url()).pathname).toBe(new URL(address).pathname);
	expect(response.headers()['x-robots-tag']).toBeUndefined();

	// Das Testtheme gibt sein <h1> auch leer aus; der Titel der Elternseite
	// darf darin nicht mehr stehen.
	const headings = page.locator('h1').filter({ hasText: /\S/ });
	await expect(headings).toHaveCount(1);
	await expect(headings).toContainText('Gottesdienst 1');
	await expect(page.locator('.ctp-events__list')).toHaveCount(0);
	await expect(page).toHaveTitle(/^Gottesdienst 1 /);
	await expect(page.locator('link[rel="canonical"]')).toHaveCount(1);
	await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', address);
});

test('Erfundene Terminadresse ist nicht gefunden', async ({ page }) => {
	for (const slug of ['gibtsnicht-01-01-2031', 'gibtsnicht']) {
		const response = await page.goto(`/bt-liste/${slug}/`);
		expect(response.status()).toBe(404);
	}
});
