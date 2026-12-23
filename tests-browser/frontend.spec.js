/**
 * Ablaeufe von assets/js/frontend.js gegen die Daten aus seed.php: vier
 * Termine je Monat ab dem naechsten Monat ueber sechs Monate. Ein Fenster sind
 * zwei Kalendermonate ab dem laufenden - die Liste zeigt deshalb zuerst 4, nach
 * jedem Klick 12, 20 und 24.
 */

const base = require('@playwright/test');

const expect = base.expect;

// Jeder Test scheitert bei einem Skriptfehler auf der Seite.
const test = base.test.extend({
	scriptErrors: [async ({ context }, use) => {
		const errors = [];
		context.on('weberror', (webError) => errors.push(webError.error().message));

		await use(errors);

		expect(errors, 'Skriptfehler auf der Seite').toEqual([]);
	}, { auto: true }],
});

const items = (scope) => scope.locator('.ctp-events__item:visible');
const loadMore = (scope) => scope.locator('.ctp-events__load-more');
const openModal = (page) => page.locator('dialog.ctp-events__modal[open]');

async function expectLoadingSteps(scope, steps) {
	for (const count of steps) {
		await loadMore(scope).click();
		await expect(items(scope)).toHaveCount(count);
	}

	await expect(loadMore(scope)).toBeHidden();
}

test('Nachladen bis zum Ende, ohne Doppelte', async ({ page }) => {
	await page.goto('/bt-liste/');
	await expect(items(page)).toHaveCount(4);

	await expectLoadingSteps(page, [12, 20, 24]);

	const links = await page.locator('.ctp-events__card-trigger').evaluateAll((all) => all.map((link) => link.href));
	expect(links).toHaveLength(24);
	expect(new Set(links).size).toBe(24);
});

test('Kalenderfilter, danach nachladen', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.locator('[data-ctp-finder-calendar="2"]').click();

	// Erst auf die Antwort warten - vorher traegt der Knopf noch den alten Stand.
	await expect(page.locator('.ctp-events')).toHaveClass(/ctp-events--searching/);
	await expect(items(page)).toHaveCount(2);

	await expectLoadingSteps(page, [6, 10, 12]);

	await expect(page.locator('.ctp-events__item')).toHaveCount(12);
	await expect(page.locator('.ctp-events__item', { hasText: 'Gottesdienst' })).toHaveCount(0);
});

test('Suche und zurueck zur Ausgangsliste', async ({ page }) => {
	await page.goto('/bt-liste/');
	await loadMore(page).click();
	await expect(items(page)).toHaveCount(12);

	// Ein Termin aus dem sechsten Monat: Den kennt nur der Server.
	await page.locator('.ctp-events__search-input').fill('Jugendabend 23');
	await expect(items(page)).toHaveCount(1);
	await expect(items(page)).toContainText('Jugendabend 23');
	await expect(loadMore(page)).toBeHidden();

	await page.locator('.ctp-events__search-input').fill('');
	await expect(items(page)).toHaveCount(12);

	// Auch der Stand des Knopfs ist der von vorher.
	await expectLoadingSteps(page, [20, 24]);
});

test('Popup: Escape, Schliessen-Knopf und Strg-Klick', async ({ page }) => {
	await page.goto('/bt-liste/');
	const trigger = page.locator('.ctp-events__card-trigger').first();

	await trigger.click();
	await expect(openModal(page)).toContainText('Gottesdienst 1');
	await page.keyboard.press('Escape');
	await expect(openModal(page)).toHaveCount(0);

	await trigger.click();
	await expect(openModal(page)).toContainText('Gottesdienst 1');
	await page.locator('.ctp-events__modal-close').click();
	await expect(openModal(page)).toHaveCount(0);

	// Strg-Klick gehoert dem Browser („in neuem Tab"). Geprueft wird, dass das
	// Skript ihn nicht abfaengt - auf den Tab selbst zu warten, war wackelig
	// (der Browser oeffnete in etwa jedem zehnten Lauf keinen).
	await page.evaluate(() => {
		window.addEventListener('click', (event) => {
			window.ctpClickTaken = event.defaultPrevented;
			event.preventDefault();
		}, { once: true });
	});
	// ControlOrMeta: auf dem Mac ist Strg-Klick das Kontextmenue.
	await trigger.click({ modifiers: ['ControlOrMeta'] });
	expect(await page.evaluate(() => window.ctpClickTaken)).toBe(false);
	await expect(openModal(page)).toHaveCount(0);
});

test('Monat vor und zurueck', async ({ page }) => {
	await page.goto('/bt-monat/');
	const title = page.locator('.ctp-events__month-title');
	const entries = page.locator('td:not(.ctp-events__month-cell--outside) li.ctp-events__month-entry');

	const current = await title.textContent();
	await expect(entries).toHaveCount(0);

	await page.locator('.ctp-events__month-next').click();
	await expect(title).not.toHaveText(current);
	await expect(entries).toHaveCount(4);
	await expect(entries.filter({ hasText: 'Jugendabend 3' })).toHaveCount(1);
	await expect(page).toHaveURL(/ctp_month=\d{4}-\d{2}/);

	await page.locator('.ctp-events__month-prev').click();
	await expect(title).toHaveText(current);
	await expect(entries).toHaveCount(0);
});

test('Zwei Listen auf einer Seite laden getrennt nach', async ({ page }) => {
	await page.goto('/bt-zwei/');
	// Optimierungs-Plugins liefern das Skript mitunter doppelt aus; die Termine
	// duerfen trotzdem nur einmal angehaengt werden (Fehler aus 2.7.1).
	const script = await page.locator('script[src*="assets/js/frontend.js"]').first().getAttribute('src');
	await page.addScriptTag({ url: script });

	const [services, youth] = [page.locator('.ctp-events').nth(0), page.locator('.ctp-events').nth(1)];
	await expect(items(services)).toHaveCount(2);
	await expect(items(youth)).toHaveCount(2);

	await loadMore(youth).click();
	await expect(loadMore(youth)).toBeEnabled();
	await expect(items(youth)).toHaveCount(6);
	await expect(items(services)).toHaveCount(2);
	await expect(youth.locator('.ctp-events__item', { hasText: 'Gottesdienst' })).toHaveCount(0);

	await loadMore(services).click();
	await expect(loadMore(services)).toBeEnabled();
	await expect(items(services)).toHaveCount(6);
	await expect(items(youth)).toHaveCount(6);
	await expect(services.locator('.ctp-events__item', { hasText: 'Jugendabend' })).toHaveCount(0);
});

test('Endpunkt antwortet mit 500: Die Liste bleibt bedienbar', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.route('**/admin-ajax.php*', (route) => route.fulfill({ status: 500, body: 'error' }));

	await loadMore(page).click();
	await expect(page.locator('.ctp-events__more-error')).toBeVisible();
	await expect(loadMore(page)).toBeEnabled();
	await expect(items(page)).toHaveCount(4);

	// Der Filter antwortet weiter aus dem, was in der Seite steht.
	await page.locator('[data-ctp-finder-calendar="2"]').click();
	await expect(items(page)).toHaveCount(2);
	await page.locator('[data-ctp-finder-calendar=""]').click();
	await expect(items(page)).toHaveCount(4);

	await page.unroute('**/admin-ajax.php*');
	await loadMore(page).click();
	await expect(items(page)).toHaveCount(12);
	await expect(page.locator('.ctp-events__more-error')).toBeHidden();
});

test('Gruppenfinder filtert nach Kategorie, Wochentag und Suche', async ({ page }) => {
	await page.goto('/bt-gruppen/');
	const groups = page.locator('.ctp-events__cell:visible');
	const button = (key, value) => page.locator(`[data-ctp-group-filter="${key}"][data-ctp-group-value="${value}"]`);
	await expect(groups).toHaveCount(3);

	await button('weekday', 'Donnerstag').click();
	await expect(groups).toHaveCount(2);

	await button('category', 'Gebet').click();
	await expect(groups).toHaveCount(1);
	await expect(groups).toContainText('Hauskreis Sued');

	await page.locator('.ctp-events__search-input').fill('wander');
	await expect(groups).toHaveCount(0);
	await expect(page.locator('.ctp-events__toolbar-empty')).toBeVisible();

	await button('category', '').click();
	await expect(groups).toHaveCount(1);
	await expect(groups).toContainText('Wandergruppe');
});
