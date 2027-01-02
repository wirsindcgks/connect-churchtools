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

const statusLine = (page) => page.locator('.ctp-events__status').first();

test('Popup traegt den Titel als Namen', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.locator('.ctp-events__card-trigger').first().click();
	await expect(page.getByRole('dialog', { name: 'Gottesdienst 1' })).toBeVisible();
	await page.keyboard.press('Escape');

	await page.goto('/bt-gruppen/');
	await page.locator('.ctp-events__card-trigger').first().click();
	await expect(page.getByRole('dialog', { name: 'Hauskreis Nord' })).toBeVisible();
});

test('Tastatur: Nachladen setzt den Fokus auf den ersten neuen Termin', async ({ page }) => {
	await page.goto('/bt-liste/');

	// Auch der letzte Schritt, nach dem der Knopf verschwindet.
	for (const [before, after] of [[4, 12], [12, 20], [20, 24]]) {
		await loadMore(page).focus();
		await page.keyboard.press('Enter');
		await expect(items(page)).toHaveCount(after);
		await expect(items(page).nth(before).locator('.ctp-events__card-trigger')).toBeFocused();
	}

	await expect(loadMore(page)).toBeHidden();
});

test('Ohne Klickverhalten bekommt die Zeile selbst den Fokus', async ({ page }) => {
	await page.goto('/bt-ohne-klick/');
	await loadMore(page).focus();
	await page.keyboard.press('Enter');

	await expect(items(page)).toHaveCount(12);
	await expect(items(page).nth(4)).toBeFocused();
});

test('Wer inzwischen woanders ist, behaelt seinen Fokus', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.route('**/admin-ajax.php*', async (route) => {
		await new Promise((resolve) => setTimeout(resolve, 500));
		await route.continue();
	});

	await loadMore(page).focus();
	await page.keyboard.press('Enter');
	await page.locator('.ctp-events__search-input').focus();

	await expect(items(page)).toHaveCount(12);
	await expect(page.locator('.ctp-events__search-input')).toBeFocused();
});

test('Alle neuen Eintraege gefiltert: Fokus auf den letzten sichtbaren', async ({ page }) => {
	await page.goto('/bt-liste/');
	// Der Filter bekommt keine Antwort (Browser filtert allein), das Nachladen
	// nur Termine des anderen Kalenders und kein Weiter.
	await page.route('**/admin-ajax.php*', (route) => {
		if (!new URL(route.request().url()).searchParams.has('page')) {
			return route.fulfill({ status: 500, body: 'error' });
		}

		return route.fulfill({
			json: {
				success: true,
				data: { html: '<div class="ctp-events__item" data-ctp-calendar="1">neu</div>', next_page: null },
			},
		});
	});
	await page.locator('[data-ctp-finder-calendar="2"]').click();
	await expect(items(page)).toHaveCount(2);

	await loadMore(page).focus();
	await page.keyboard.press('Enter');

	await expect(loadMore(page)).toBeHidden();
	await expect(items(page).last().locator('.ctp-events__card-trigger')).toBeFocused();
});

test('Fehler beim Nachladen laesst den Fokus auf dem Knopf', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.route('**/admin-ajax.php*', (route) => route.fulfill({ status: 500, body: 'error' }));

	await loadMore(page).focus();
	await page.keyboard.press('Enter');

	await expect(page.locator('.ctp-events__more-error')).toBeVisible();
	await expect(loadMore(page)).toBeFocused();
	await expect(loadMore(page)).toBeEnabled();
});

test('Doppelter Ausloeser laedt nur einmal', async ({ page }) => {
	await page.goto('/bt-liste/');
	let requests = 0;
	await page.route('**/admin-ajax.php*', async (route) => {
		requests += 1;
		await new Promise((resolve) => setTimeout(resolve, 500));
		await route.continue();
	});

	await loadMore(page).evaluate((button) => {
		button.click();
		button.click();
	});

	await expect(items(page)).toHaveCount(12);
	expect(requests).toBe(1);
});

test('Ansagen nach Filter, Suche, Zuruecksetzen und Nachladen', async ({ page }) => {
	await page.goto('/bt-liste/');
	await expect(statusLine(page)).toHaveText('');

	// Der erste Buchstabe allein bringt keine Antwort und damit keine Ansage.
	await page.locator('.ctp-events__search-input').fill('z');
	await page.waitForTimeout(700);
	await expect(statusLine(page)).toHaveText('');
	await page.locator('.ctp-events__search-input').fill('');

	await page.locator('[data-ctp-finder-calendar="2"]').click();
	await expect(statusLine(page)).toHaveText('2 Termine');

	await page.locator('.ctp-events__search-input').fill('Jugendabend 23');
	await expect(statusLine(page)).toHaveText('1 Termin');

	await page.locator('.ctp-events__search-input').fill('gibt es nicht');
	await expect(statusLine(page)).toHaveText('Keine Termine gefunden');

	await page.locator('.ctp-events__search-input').fill('');
	await page.locator('[data-ctp-finder-calendar=""]').click();
	await expect(statusLine(page)).toHaveText('4 Termine');

	await loadMore(page).click();
	await expect(statusLine(page)).toHaveText('8 weitere Termine geladen');
});

test('Ansage nennt den Ausblick statt der Zahl', async ({ page }) => {
	// Die Termine beginnen erst im naechsten Monat: „Diese Woche" geht leer aus.
	await page.goto('/bt-liste/');
	await page.locator('[data-ctp-finder-timeframe="week"]').click();

	await expect(statusLine(page)).toHaveText('In dieser Woche stehen keine Termine mehr an. Die nächsten Termine:');
});

test('Ohne Endpunkt sagt der Durchgang im Browser an', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.locator('[data-ctp-toolbar-config]').evaluate((bar) => bar.removeAttribute('data-ctp-toolbar-config'));
	await page.locator('[data-ctp-finder-calendar="2"]').click();

	await expect(statusLine(page)).toHaveText('2 Termine');
});

test('Ansagen im Gruppenfinder', async ({ page }) => {
	await page.goto('/bt-gruppen/');
	await page.locator('[data-ctp-group-filter="weekday"][data-ctp-group-value="Donnerstag"]').click();
	await expect(statusLine(page)).toHaveText('2 Gruppen');

	await page.locator('[data-ctp-group-filter="category"][data-ctp-group-value="Gebet"]').click();
	await expect(statusLine(page)).toHaveText('1 Gruppe');

	await page.locator('.ctp-events__search-input').fill('wander');
	await expect(statusLine(page)).toHaveText('Keine Gruppen gefunden');
});

test('Ansage nach dem Filtern im Monat, nicht beim Blaettern', async ({ page }) => {
	await page.goto('/bt-monat-filter/');
	await page.locator('.ctp-events__month-next').click();
	await expect(page.locator('.ctp-events__month-title')).toBeFocused();
	await page.waitForTimeout(300);
	await expect(statusLine(page)).toHaveText('');

	await page.locator('.ctp-events__filter').selectOption('2');
	await expect(statusLine(page)).toHaveText('2 Termine');
	await page.locator('.ctp-events__filter').selectOption('');
	await expect(statusLine(page)).toHaveText('4 Termine');
});

for (const status of [200, 500]) {
	test(`Filter waehrend des Nachladens: verspaetete Antwort (${status}) aendert nichts`, async ({ page }) => {
		await page.goto('/bt-liste/');
		let release;
		const held = new Promise((resolve) => {
			release = resolve;
		});
		let first = true;
		await page.route('**/admin-ajax.php*', async (route) => {
			if (first && new URL(route.request().url()).searchParams.has('page')) {
				first = false;
				await held;

				return status === 200 ? route.continue() : route.fulfill({ status, body: 'error' });
			}

			return route.continue();
		});

		await loadMore(page).click();
		await page.locator('[data-ctp-finder-calendar="2"]').click();
		await expect(statusLine(page)).toHaveText('2 Termine');

		const late = page.waitForResponse((response) => new URL(response.url()).searchParams.has('page'));
		release();
		await late;
		await page.waitForTimeout(400);

		await expect(items(page)).toHaveCount(2);
		await expect(statusLine(page)).toHaveText('2 Termine');
		await expect(page.locator('.ctp-events__more-error')).toBeHidden();

		// Der Knopf gehoert zur gefilterten Liste und laedt nur deren Termine.
		await loadMore(page).click();
		await expect(statusLine(page)).toContainText('weitere Termine geladen');
		await expect(items(page).filter({ hasText: 'Gottesdienst' })).toHaveCount(0);
	});
}

const postCells = (scope) => scope.locator('.ctp-events__cell:visible');
const morePosts = (scope) => scope.locator('.ctp-posts__load-more');
const postGroup = (page, value) => page.locator(`[data-ctp-group-filter="id"][data-ctp-group-value="${value}"]`);

test('Beitraege: Finder und Suche filtern', async ({ page }) => {
	await page.goto('/bt-beitraege-finder/');
	await expect(postCells(page)).toHaveCount(2);

	await postGroup(page, '13').click();
	await expect(postCells(page)).toHaveCount(2);
	await expect(postCells(page).first()).toContainText('Tour in die Berge');
	await expect(statusLine(page)).toHaveText('2 Beiträge');

	await page.locator('.ctp-events__search-input').fill('gipfel');
	await expect(postCells(page)).toHaveCount(1);
	await expect(morePosts(page)).toBeHidden();
	await expect(statusLine(page)).toHaveText('1 Beitrag');

	await page.locator('.ctp-events__search-input').fill('gibt es nicht');
	await expect(postCells(page)).toHaveCount(0);
	await expect(page.locator('.ctp-events__toolbar-empty')).toBeVisible();
});

test('Beitraege: Nachladen bis zum Ende, Fokus auf die neue Kachel', async ({ page }) => {
	await page.goto('/bt-beitraege-finder/');

	await morePosts(page).focus();
	await page.keyboard.press('Enter');
	await expect(postCells(page)).toHaveCount(4);
	await expect(morePosts(page)).toBeFocused();
	await expect(statusLine(page)).toHaveText('2 weitere Beiträge angezeigt');

	await page.keyboard.press('Enter');
	await expect(postCells(page)).toHaveCount(5);
	await expect(morePosts(page)).toBeHidden();
	await expect(postCells(page).nth(4).locator('.ctp-events__card-trigger')).toBeFocused();
	await expect(statusLine(page)).toHaveText('1 weiterer Beitrag angezeigt');
});

test('Beitraege: Filtern und Nachladen zaehlen die Treffer', async ({ page }) => {
	await page.goto('/bt-beitraege-finder/');

	await postGroup(page, '13').click();
	await morePosts(page).click();
	await expect(postCells(page)).toHaveCount(3);
	await expect(morePosts(page)).toBeHidden();

	// Ein Filterwechsel beginnt wieder bei den ersten Treffern.
	await postGroup(page, '').click();
	await expect(postCells(page)).toHaveCount(2);
	await expect(morePosts(page)).toBeVisible();
});

test('Gruppenseite: eigene Adresse, nicht fuer Suchmaschinen', async ({ page }) => {
	const response = await page.goto('/bt-gruppenseiten/hauskreis-nord-11/');

	expect(response.status()).toBe(200);
	expect(response.headers()['x-robots-tag']).toContain('noindex');
	await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);
	await expect(page.getByRole('heading', { level: 1, name: 'Hauskreis Nord' })).toBeVisible();
});

test('Gruppenseite: alter Name leitet weiter, echte Unterseite bleibt, unbekannte Nummer 404', async ({ page }) => {
	await page.goto('/bt-gruppenseiten/alter-name-11/');
	await expect(page).toHaveURL(/\/bt-gruppenseiten\/hauskreis-nord-11\/$/);

	await page.goto('/bt-gruppenseiten/hauskreis-sued-12/');
	await expect(page.getByText('Nur eine Unterseite.')).toBeVisible();

	const missing = await page.goto('/bt-gruppenseiten/gibt-es-nicht-999/');
	expect(missing.status()).toBe(404);
});

test('Gruppen-Sitemap: ohne Weiterleitung als XML, ohne Freigabe leer', async ({ request }) => {
	const response = await request.get('/churchtools-gruppen-sitemap.xml', { maxRedirects: 0 });

	expect(response.status()).toBe(200);
	expect(response.headers()['content-type']).toContain('application/xml');
	const xml = await response.text();
	expect(xml).toContain('<urlset');
	expect(xml).not.toContain('<loc>');
});

test('Beitragsseite: eigene Adresse, nicht fuer Suchmaschinen', async ({ page }) => {
	const response = await page.goto('/bt-beitraege/rueckblick-auf-den-ausflug-21/');

	expect(response.status()).toBe(200);
	expect(response.headers()['x-robots-tag']).toContain('noindex');
	await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);
	await expect(page.getByRole('heading', { level: 1, name: 'Rueckblick auf den Ausflug' })).toBeVisible();

	// Die Galerie laeuft ueber die volle Breite.
	const detail = await page.locator('.ctp-posts__detail').boundingBox();
	const gallery = await page.locator('.ctp-posts__gallery').boundingBox();
	expect(Math.abs(gallery.width - detail.width)).toBeLessThan(2);

	await page.goto('/bt-beitraege/alter-titel-21/');
	await expect(page).toHaveURL(/\/bt-beitraege\/rueckblick-auf-den-ausflug-21\/$/);

	const missing = await page.goto('/bt-beitraege/gibt-es-nicht-999/');
	expect(missing.status()).toBe(404);
});

test('Beitraege ohne Klickziel: Nachladen haelt den Fokus', async ({ page }) => {
	await page.goto('/bt-beitraege-ohne-klick/');
	await expect(page.locator('.ctp-events__card-trigger')).toHaveCount(0);

	for (let i = 0; i < 2 && (await morePosts(page).isVisible()); i += 1) {
		await morePosts(page).focus();
		await page.keyboard.press('Enter');
	}

	await expect(morePosts(page)).toBeHidden();
	expect(await page.evaluate(() => document.activeElement.classList.contains('ctp-events__cell'))).toBe(true);
});

test('Beitrags-Sitemap: ohne Weiterleitung als XML, ohne Freigabe leer', async ({ request }) => {
	const response = await request.get('/churchtools-beitraege-sitemap.xml', { maxRedirects: 0 });

	expect(response.status()).toBe(200);
	expect(response.headers()['content-type']).toContain('application/xml');
	const xml = await response.text();
	expect(xml).toContain('<urlset');
	expect(xml).not.toContain('<loc>');
});

test('Gruppenseiten: Die Kachel oeffnet weiter das Popup', async ({ page }) => {
	await page.goto('/bt-gruppenseiten/');
	const trigger = page.locator('.ctp-events__card-trigger').first();

	await expect(trigger).toHaveAttribute('href', /\/bt-gruppenseiten\/hauskreis-nord-11\/$/);
	await trigger.click();
	await expect(openModal(page)).toContainText('Hauskreis Nord');
});

test('Kalendername bleibt auch nach Nachladen und Suche ausgeblendet', async ({ page }) => {
	const cards = page.locator('.ctp-events__item');
	const names = page.locator('.ctp-events__item .ctp-events__eyebrow');

	await page.goto('/bt-liste/');
	await expect(names.first()).toBeVisible();

	await page.goto('/bt-ohne-kalender/');
	await expect(cards).toHaveCount(3);
	await expect(names).toHaveCount(0);

	await loadMore(page).click();
	await expect(cards).not.toHaveCount(3);
	await expect(names).toHaveCount(0);

	const answer = page.waitForResponse((response) => response.url().includes('search=Jugend'));
	await page.locator('.ctp-events__search-input').fill('Jugend');
	await answer;
	await expect(cards.filter({ visible: true }).first()).toContainText('Jugend');
	await expect(names).toHaveCount(0);
});
