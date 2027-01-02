/**
 * Das Backend des Plugins: jeder Reiter bei vier Breiten ohne waagerechten
 * Ueberlauf, Textkontrast mit axe, dazu Schalter und Speicherleiste.
 */

const { execFileSync } = require('child_process');
const path = require('path');
const { test, expect } = require('@playwright/test');

const AXE = require.resolve('axe-core/axe.min.js');
const WIDTHS = [1920, 1440, 1024, 782, 390];
const AREAS = ['', '-events', '-groups', '-posts', '-settings'].map((area) => `churchtools-plugin${area}`);

const admin = (page, query = '') => `/wp-admin/admin.php?page=${page}${query}`;

test.use({ viewport: { width: 1440, height: 900 }, contextOptions: { reducedMotion: 'reduce' } });

let cookies;

test.beforeAll(({ baseURL }) => {
	const output = execFileSync('php', [
		path.join(__dirname, 'admin-cookie.php'),
		path.resolve(process.env.CTP_WP_DIR),
		baseURL,
	], { encoding: 'utf8' });

	cookies = JSON.parse(output).map(([name, value]) => ({ name, value, url: baseURL }));
});

test.beforeEach(async ({ context }) => {
	await context.addCookies(cookies);
});

// Die Reiter stehen in der Leiste ihres Bereichs; ein Bereich mit nur einem
// Reiter hat keine.
async function tabs(page) {
	const found = [];

	for (const area of AREAS) {
		await page.goto(admin(area));
		await expect(page.locator('.ctp-admin h1'), area).toBeVisible();

		const links = await page.locator('.ctp-tabs a').evaluateAll((elements) => elements.map((element) => element.href));
		found.push(...(links.length ? links : [page.url()]));
	}

	expect(found).toHaveLength(20);

	return found;
}

const label = (url) => new URL(url).search.replace('?page=churchtools-plugin', 'ctp');

// Die aeussersten Elemente, die ueber den Rand ragen.
function overflow(page) {
	return page.locator('.ctp-admin').evaluate((root) => {
		const edge = Math.min(root.getBoundingClientRect().right, document.documentElement.clientWidth);
		const wide = [...root.querySelectorAll('*')].filter((element) => {
			if (element.getBoundingClientRect().right <= edge + 1) {
				return false;
			}

			// Was ein Vorfahr beschneidet oder scrollt, ragt nicht heraus.
			for (let parent = element.parentElement; parent !== root; parent = parent.parentElement) {
				if (getComputedStyle(parent).overflowX !== 'visible') {
					return false;
				}
			}

			return true;
		});
		const names = wide
			.filter((element) => !wide.includes(element.parentElement))
			.map((element) => `${element.tagName.toLowerCase()}.${[...element.classList].join('.')}`);

		return root.scrollWidth > root.clientWidth + 1 || names.length
			? `${root.scrollWidth - root.clientWidth}px ${[...new Set(names)].join(', ')}`
			: '';
	});
}

test('Backend: kein Reiter laeuft waagerecht ueber', async ({ page }) => {
	test.setTimeout(180000);
	const found = [];
	const urls = await tabs(page);

	await page.goto(admin('churchtools-plugin-settings', '&tab=design'));
	const sections = await page.locator('a.ctp-subtab:not(.ctp-subtab--active)')
		.evaluateAll((elements) => elements.map((element) => element.href));
	expect(sections).toHaveLength(3);

	for (const url of [...urls, ...sections]) {
		await page.setViewportSize({ width: WIDTHS[0], height: 900 });
		await page.goto(url);

		for (const width of WIDTHS) {
			await page.setViewportSize({ width, height: 900 });
			const wide = await overflow(page);

			if (wide) {
				found.push(`${label(url)} | ${width} | ${wide}`);
			}
		}
	}

	expect(found).toEqual([]);
});

// WCAG 2.2 A und AA: Kontrast, Beschriftungen, Rollen.
test('Backend: axe', async ({ page }) => {
	test.setTimeout(180000);
	const found = [];

	for (const url of await tabs(page)) {
		await page.goto(url);
		await page.addScriptTag({ path: AXE });

		found.push(...await page.evaluate(async (view) => {
			const result = await window.axe.run(
				{ include: [['.ctp-admin']] },
				{ runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }, resultTypes: ['violations'] }
			);

			return result.violations.flatMap((violation) => violation.nodes.map((node) => (
				`${view} | ${violation.id} | ${node.target.join(' ')} | ${node.any.map((check) => check.message).join(' ')}`
			)));
		}, label(url)));
	}

	expect(found).toEqual([]);
});

// Ohne Registrierung antwortet admin-ajax.php mit 400 statt mit der
// abgelehnten Nonce.
test('Backend: alle Aktionen sind angemeldet und verlangen die Nonce', async ({ page }) => {
	for (const action of ['check_instance', 'test_connection', 'fetch_calendars', 'fetch_resources', 'fetch_tags', 'run_sync', 'check_updates']) {
		const response = await page.request.post('/wp-admin/admin-ajax.php', { form: { action: `ctp_${action}` } });
		expect.soft(response.status(), action).toBe(403);
	}
});

test('Backend: Schalter per Tastatur mit sichtbarem Fokus', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-events', '&tab=calendars'));

	const search = page.locator('#ctp-calendar-search');
	const toggle = page.locator('.ctp-calendar-enabled').first();

	// Ueber die beiden Sammelknoepfe hinweg zum ersten Kalender.
	await search.focus();
	for (let step = 0; step < 3; step++) {
		await page.keyboard.press('Tab');
	}

	await expect(toggle).toBeFocused();
	expect.soft(await toggle.evaluate((element) => element.matches(':focus-visible'))).toBe(true);
	await expect.soft(toggle).not.toHaveCSS('box-shadow', 'none');
	await expect.soft(toggle).toHaveCSS('width', '32px');

	const before = await toggle.isChecked();
	await page.keyboard.press('Space');
	await expect(toggle).toBeChecked({ checked: !before });
});

test('Backend: Speicherleiste faerbt sich bei einer Aenderung', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-events', '&tab=sync'));

	const bar = page.locator('.ctp-save-bar');

	const resting = await bar.evaluate((element) => getComputedStyle(element).backgroundColor);
	await page.locator('.ctp-settings-form input[type="number"]').first().fill('300');
	// Die Box ist immer da, also muss die Farbe den Hinweis tragen.
	await expect.soft(bar).not.toHaveCSS('background-color', resting);
	await expect.soft(page.locator('.ctp-save-bar__dirty')).toBeVisible();
	await expect.soft(page.locator('.ctp-save-bar__saved')).toBeHidden();
	await page.addScriptTag({ path: AXE });
	expect.soft(await page.evaluate(async () => (
		await window.axe.run({ include: [['.ctp-save-bar']] }, { runOnly: ['color-contrast'] })
	).violations.length), 'Kontrast').toBe(0);
});

test('Backend: Speicherleiste steht immer am unteren Fensterrand', async ({ page }) => {
	for (const [area, tab] of [['events', 'rooms'], ['events', 'calendars'], ['events', 'sync'], ['settings', 'design'], ['settings', 'updates']]) {
		await page.goto(admin(`churchtools-plugin-${area}`, `&tab=${tab}`));
		for (const [width, height] of [[1920, 1300], [1440, 700], [1024, 700], [390, 800]]) {
			await page.setViewportSize({ width, height });
			for (const end of [0, 1]) {
				await page.evaluate((down) => window.scrollTo(0, down ? document.body.scrollHeight : 0), end);
				// Nach unten so weit weg wie links vom WordPress-Menue.
				const [bottom, left] = await page.locator('.ctp-save-bar').evaluate((bar) => {
					const box = bar.getBoundingClientRect();

					return [window.innerHeight - box.bottom, box.left - document.querySelector('#wpcontent').getBoundingClientRect().left];
				});
				expect.soft(Math.abs(bottom - left), `${tab} ${width}x${height} ${end ? 'unten' : 'oben'}: ${bottom}/${left}`).toBeLessThanOrEqual(1);
			}
		}
	}
});

const calendars = () => admin('churchtools-plugin-events', '&tab=calendars');

// Abstand zwischen Schalter und Name, je Zeile.
test('Backend: der Name steht direkt neben seinem Schalter', async ({ page }) => {
	for (const tab of ['rooms', 'tags']) {
		for (const width of [1440, 1920]) {
			await page.setViewportSize({ width, height: 900 });
			await page.goto(admin('churchtools-plugin-events', `&tab=${tab}`));

			const gaps = await page.locator('.ctp-panel input[type="checkbox"]').evaluateAll((boxes) => boxes.map((box) => {
				const text = document.createRange();
				const caption = document.querySelector(`label[for="${box.id}"]`);
				// Bei den Raeumen umschliesst das Label das Kaestchen mit.
				text.selectNodeContents(caption.querySelector('.ctp-tile__name') || caption);

				// Das erste sichtbare Stueck: der Farbpunkt oder der Name.
				const first = [...text.getClientRects()].filter((rect) => rect.width > 0).sort((a, b) => a.left - b.left)[0];

				return Math.round(first.left - box.getBoundingClientRect().right);
			}));

			expect(gaps.length, `${tab} ${width}`).toBeGreaterThan(0);
			expect.soft(Math.max(...gaps), `${tab} ${width}`).toBeLessThanOrEqual(24);
		}
	}
});

test('Backend: drei Kalenderkacheln fuellen die Reihe', async ({ page }) => {
	await page.goto(calendars());

	const grid = await page.locator('#ctp-calendar-grid').boundingBox();
	const cards = await Promise.all((await page.locator('.ctp-calendar-card').all()).map((card) => card.boundingBox()));

	expect(cards).toHaveLength(3);
	expect(new Set(cards.map((card) => card.y)).size).toBe(1);
	expect(Math.abs(cards[2].x + cards[2].width - (grid.x + grid.width))).toBeLessThanOrEqual(1);
});

test('Backend: Farbzeile bleibt einzeilig, Zuruecksetzen nur bei eigener Farbe', async ({ page }) => {
	const card = (id) => page.locator(`.ctp-calendar-card[data-id="${id}"]`);
	const reset = card(1).locator('.ctp-color-reset');
	const hex = card(1).locator('.ctp-color-hex');

	for (const width of [1440, 1024, 782, 390]) {
		await page.setViewportSize({ width, height: 900 });
		await page.goto(calendars());
		await expect(reset).toBeVisible();

		const middles = await card(1).locator('.ctp-color-field .ctp-calendar-card__controls > *')
			.evaluateAll((elements) => elements.map((element) => {
				const box = element.getBoundingClientRect();

				return box.top + box.height / 2;
			}));

		expect(middles).toHaveLength(3);
		expect.soft(Math.max(...middles) - Math.min(...middles), `${width}`).toBeLessThanOrEqual(2);
	}

	// Der Farbname aus ChurchTools erscheint als Wert des Waehlers.
	await expect(card(3).locator('.ctp-color-hex')).toHaveValue('#000000');
	await expect(card(3).locator('.ctp-color-reset')).toBeHidden();
	await expect(card(2).locator('.ctp-color-reset')).toBeHidden();

	await reset.focus();
	await page.keyboard.press('Enter');
	await expect(reset).toBeHidden();
	await expect(hex).toHaveValue('#336699');
	await expect(hex).toBeFocused();

	await hex.fill('#123456');
	await expect(reset).toBeVisible();
	await hex.fill('#336699');
	await expect(reset).toBeHidden();
});

const DIRTY = /ctp-settings-form--dirty/;

test('Backend: Hinweis verschwindet, wenn alles wieder wie gespeichert steht', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-events', '&tab=rooms'));
	const form = page.locator('form.ctp-settings-form');
	const rooms = page.locator('.ctp-tile-grid input[type="checkbox"]');
	const modes = page.locator('.ctp-settings-form input[type="radio"]');
	const mode = await modes.evaluateAll((list) => list.findIndex((radio) => radio.checked));

	await rooms.nth(0).click();
	await rooms.nth(1).click();
	await expect.soft(form).toHaveClass(DIRTY);
	await rooms.nth(0).click();
	await expect.soft(form, 'eine Aenderung bleibt offen').toHaveClass(DIRTY);
	await rooms.nth(1).click();
	await expect.soft(form, 'Schalter zurueck').not.toHaveClass(DIRTY);
	await expect.soft(page.locator('.ctp-save-bar__dirty')).toBeHidden();

	await modes.nth(mode === 0 ? 1 : 0).check({ force: true });
	await expect.soft(form).toHaveClass(DIRTY);
	await modes.nth(mode).check({ force: true });
	await expect.soft(form, 'Auswahl zurueck').not.toHaveClass(DIRTY);

	await page.goto(admin('churchtools-plugin-events', '&tab=sync'));
	const number = page.locator('.ctp-settings-form input[type="number"]').first();
	const before = await number.inputValue();
	await number.fill('301');
	await expect.soft(form).toHaveClass(DIRTY);
	await number.fill(before);
	await expect.soft(form, 'Zahl zurueck').not.toHaveClass(DIRTY);
});

test('Backend: Kalender - Filtern ist keine Aenderung, Skript-Aenderungen sind eine', async ({ page }) => {
	await page.goto(calendars());
	const form = page.locator('form.ctp-settings-form');

	await page.locator('#ctp-calendar-search').fill('jug');
	await page.locator('#ctp-calendar-search').fill('');
	await page.locator('#ctp-calendar-search').blur();
	await expect.soft(form).not.toHaveClass(DIRTY);

	await page.locator('.ctp-calendar-bulk[data-enable="1"]').click();
	await expect.soft(form, 'Alle aktivieren').toHaveClass(DIRTY);
	await expect.soft(page.locator('.ctp-calendar-card.is-disabled')).toHaveCount(0);

	await page.reload();
	const hex = page.locator('.ctp-calendar-card[data-id="1"] .ctp-color-hex');
	const color = await hex.inputValue();
	await hex.fill('#123456');
	await expect.soft(form, 'Hex-Eingabe').toHaveClass(DIRTY);
	await hex.fill(color);
	await expect.soft(form, 'Hex-Eingabe zurueck').not.toHaveClass(DIRTY);

	// Ohne Mediendialog: das Feld fuellen, wie es ein gewaehltes Bild tut.
	const remove = page.locator('.ctp-image-remove').first();
	await remove.evaluate((button) => {
		const input = button.closest('.ctp-image-field').querySelector('.ctp-image-id');
		input.value = '5';
		input.dispatchEvent(new Event('change', { bubbles: true }));
		button.hidden = false;
	});
	await expect.soft(form, 'Bild gewaehlt').toHaveClass(DIRTY);
	await remove.click();
	await expect.soft(form, 'Bild wieder entfernt').not.toHaveClass(DIRTY);
});

test('Backend: Design - die Reihenfolge-Knoepfe sind eine Aenderung', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-settings', '&tab=design&section=tile'));
	const form = page.locator('form.ctp-settings-form');
	const reset = page.locator('.ctp-order-reset[data-target="ctp-design-order"]');

	// Schon die Vorgabe: nichts geaendert.
	await reset.click();
	await expect.soft(form).not.toHaveClass(DIRTY);

	await page.locator('#ctp-design-add-spacer').click();
	await expect.soft(form, 'Abstand einfuegen').toHaveClass(DIRTY);

	await page.locator('#ctp-design-order .ctp-order-item__remove').click();
	await expect.soft(form, 'Abstand wieder entfernt').not.toHaveClass(DIRTY);

	await page.locator('#ctp-design-add-spacer').click();
	await expect.soft(form).toHaveClass(DIRTY);
	await reset.click();
	await expect.soft(form, 'Reihenfolge zurueckgesetzt').not.toHaveClass(DIRTY);
});

for (const [section, id] of [['tile', 'ctp-design-order'], ['detail', 'ctp-design-detail-order']]) {
	test(`Backend: Design - neben der Liste losgelassen ist eine Aenderung (${section})`, async ({ page }) => {
		await page.goto(admin('churchtools-plugin-settings', `&tab=design&section=${section}`));
		const form = page.locator('form.ctp-settings-form');
		// Ohne „drop": So endet ein Zug neben der Liste oder mit Esc.
		const drag = (move) => page.locator(`#${id}`).evaluate((list, moves) => {
			const item = list.firstElementChild;
			const target = list.lastElementChild;
			const fire = (element, type, y = 0) => element.dispatchEvent(new DragEvent(type, {
				bubbles: true, cancelable: true, clientY: y, dataTransfer: new DataTransfer(),
			}));

			fire(item, 'dragstart');
			if (moves) {
				fire(target, 'dragover', target.getBoundingClientRect().bottom - 1);
			}
			fire(item, 'dragend');
		}, move);

		await drag(false);
		await expect.soft(form, 'nichts bewegt').not.toHaveClass(DIRTY);
		await drag(true);
		await expect.soft(form, 'bewegt').toHaveClass(DIRTY);
	});
}

test('Backend: erzwungene Farben - Fokus am offenen Reiter ist zu sehen', async ({ page }) => {
	await page.emulateMedia({ forcedColors: 'active' });
	await page.goto(calendars());

	const active = page.locator('.ctp-tabs a[aria-current="page"]');
	const outline = () => active.evaluate((element) => {
		const style = getComputedStyle(element);

		return `${style.outlineStyle} ${style.outlineWidth} ${style.outlineColor} ${style.outlineOffset}`;
	});
	const resting = await outline();

	await page.locator('.ctp-tabs a').first().focus();
	await page.keyboard.press('Tab');
	await expect(active).toBeFocused();

	expect(await outline()).not.toBe(resting);
});

const rooms = () => admin('churchtools-plugin-events', '&tab=rooms');

test('Backend: Laden fragt nur bei offenen Aenderungen nach', async ({ page }) => {
	let requests = 0;
	const dialogs = [];
	let accept = false;

	// Kein echter Abruf: Die Antwort ist ein Fehler, damit die Seite stehen bleibt.
	await page.route('**/admin-ajax.php', (route) => {
		if (!(route.request().postData() || '').includes('ctp_fetch_resources')) {
			return route.continue();
		}
		requests++;

		return route.fulfill({ json: { success: false, data: { message: 'abgefangen' } } });
	});
	page.on('dialog', (dialog) => {
		dialogs.push(dialog.message());

		return accept ? dialog.accept() : dialog.dismiss();
	});

	await page.goto(rooms());
	const load = page.locator('#ctp-fetch-resources');
	const result = page.locator('#ctp-fetch-resources-result');

	await load.click();
	await expect(result).toHaveText('abgefangen');
	expect(dialogs).toEqual([]);
	expect(requests).toBe(1);

	await page.locator('.ctp-tile-grid input[type="checkbox"]').first().click();
	await load.click();
	expect(dialogs).toEqual(['Die Seite lädt danach neu, ungespeicherte Änderungen gehen verloren. Trotzdem fortfahren?']);
	await expect(load).toBeEnabled();
	expect(requests).toBe(1);

	accept = true;
	await load.click();
	await expect.poll(() => requests).toBe(2);
});

for (const [page_, tab, button] of [
	['churchtools-plugin-events', 'sync', 'ctp-run-sync'],
	['churchtools-plugin-groups', 'group_sync', 'ctp-run-group-sync'],
	['churchtools-plugin-posts', 'post_sync', 'ctp-run-post-sync'],
]) {
	test(`Backend: Synchronisieren fragt bei offenen Aenderungen nach (${tab})`, async ({ page }) => {
		let requests = 0;
		const dialogs = [];

		await page.route('**/admin-ajax.php', (route) => {
			if (!/ctp_run_/.test(route.request().postData() || '')) {
				return route.continue();
			}
			requests++;

			return route.fulfill({ json: { success: false, data: { message: 'abgefangen' } } });
		});
		page.on('dialog', (dialog) => {
			dialogs.push(dialog.message());

			return dialog.dismiss();
		});

		await page.goto(admin(page_, `&tab=${tab}`));
		await page.locator('.ctp-settings-form select').first().evaluate((select) => {
			select.selectedIndex = select.selectedIndex === 0 ? 1 : 0;
			select.dispatchEvent(new Event('change', { bubbles: true }));
		});
		await page.locator(`#${button}`).click();
		expect(dialogs).toHaveLength(1);
		expect(requests).toBe(0);
	});
}

test('Backend: Update-Pruefung fragt bei offenen Aenderungen nach', async ({ page }) => {
	const dialogs = [];
	page.on('dialog', (dialog) => {
		dialogs.push(dialog.message());

		return dialog.dismiss();
	});

	await page.goto(admin('churchtools-plugin-settings', '&tab=updates'));
	await page.locator('.ctp-settings-form input[type="checkbox"]').first().click();
	await page.locator('#ctp-check-updates').click();
	expect(dialogs).toHaveLength(1);
	await expect(page.locator('#ctp-check-updates')).toBeEnabled();
});

test('Backend: Design - ohne Klickverhalten bleibt keine leere Vorschauspalte', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-settings', '&tab=design&section=detail'));
	await page.locator('.ctp-design-click-input[value="none"]').check({ force: true });
	await expect(page.locator('.ctp-split__aside')).toBeHidden();
	const [frame, main] = await page.evaluate(() => ['.ctp-frame', '.ctp-split__main'].map((selector) => document.querySelector(selector).getBoundingClientRect().right));
	expect(Math.abs(frame - main)).toBeLessThanOrEqual(2);
});

test('Backend: Raeume - die Speicherleiste endet auf den Kanten des Rahmens', async ({ page }) => {
	await page.goto(rooms());

	const edges = (selector) => page.locator(selector).first().evaluate((element) => {
		const { left, right } = element.getBoundingClientRect();

		return [left, right];
	});

	expect(await edges('.ctp-save-bar')).toEqual(await edges('.ctp-frame'));
});

test('Backend: Raeume - ein Hauptknopf, kein Ueberlauf', async ({ page }) => {
	await page.goto(rooms());

	await expect(page.locator('.ctp-admin .button-primary:not(.ctp-tabs a), .ctp-admin input[type="submit"]')).toHaveCount(1);

	for (const width of WIDTHS) {
		await page.setViewportSize({ width, height: 900 });
		expect.soft(await overflow(page), `${width}`).toBe('');
	}
});

// Kein Abgleich nach dem Speichern: Die Testinstallation hat kein ChurchTools.
const withoutSync = (page) => page.route('**/admin-ajax.php', (route) => (
	(route.request().postData() || '').includes('ctp_run_sync')
		? route.fulfill({ json: { success: false, data: { message: 'abgefangen' } } })
		: route.continue()
));

test('Backend: Raeume - die Vorschau folgt Schalter, Auswahl und Umschalter', async ({ page }) => {
	await page.goto(rooms());
	const form = page.locator('form.ctp-settings-form');
	const place = page.locator('#ctp-room-preview-place');
	const chip = (id) => page.locator(`.ctp-chip[data-room="${id}"]`);
	const tile = (id) => page.locator(`label[for="ctp-resource-${id}"]`);
	const mode = (value) => page.locator(`label[for="ctp-rooms-mode-${value}"]`);

	// Saal (ein) und Foyer (aus) sind gebucht.
	await expect(place).toHaveText('Saal');
	await expect(chip(1)).toHaveAttribute('aria-pressed', 'true');

	await chip(1).click();
	await expect(place).toHaveText('Kein Ort');
	await chip(1).focus();
	await page.keyboard.press('Space');
	await expect(place).toHaveText('Saal');
	await expect.soft(form, 'Umschalter speichern nichts').not.toHaveClass(DIRTY);

	// Die freie Kachelflaeche neben dem Namen schaltet um.
	const box = await tile(2).boundingBox();
	await tile(2).click({ position: { x: box.width - 70, y: box.height / 2 } });
	await expect(page.locator('#ctp-resource-2')).toBeChecked();
	await expect(form).toHaveClass(DIRTY);
	await expect(place).toHaveText('Kein Ort');

	await mode('all').click();
	await expect(place).toHaveText('Saal, Foyer');
	await mode('exclusive').click();
	await expect(place).toHaveText('Kein Ort');
	await chip(2).click();
	await expect(place).toHaveText('Saal');
});

test('Backend: Raeume - Regel in admin.js wie in PHP', async ({ page }) => {
	const data = require('../tests/Admin/room-location-cases.json');
	await page.goto(rooms());

	for (const entry of data.cases) {
		for (const mode of ['all', 'single', 'exclusive']) {
			const list = data.rooms.map((room) => ({ ...room, booked: entry.booked.includes(room.id) }));

			expect.soft(
				await page.evaluate(([rooms_, mode_]) => window.ctpRoomLocation(rooms_, mode_), [list, mode]),
				`${mode} ${entry.booked}`
			).toBe(entry[mode]);
		}
	}
});

test('Backend: Raeume - Speichern behaelt Schalter und Auswahl', async ({ page }) => {
	await withoutSync(page);
	await page.goto(rooms());
	const save = async () => {
		await page.locator('.ctp-save-bar input[type="submit"]').click();
		await page.waitForURL(/settings-updated/);
	};

	await page.locator('label[for="ctp-resource-3"]').click();
	await page.locator('label[for="ctp-rooms-mode-all"]').click();
	await save();
	await page.goto(rooms());
	await expect(page.locator('#ctp-resource-3')).toBeChecked();
	await expect(page.locator('#ctp-rooms-mode-all')).toBeChecked();

	// Zurueck auf den Stand der Testdaten.
	await page.locator('label[for="ctp-resource-3"]').click();
	await page.locator('label[for="ctp-rooms-mode-single"]').click();
	await save();
	await expect(page.locator('#ctp-resource-3')).not.toBeChecked();
});

test('Backend: Raeume - kein Ueberlauf, Vorschau daneben oder darunter, axe', async ({ page }) => {
	await page.goto(rooms());

	for (const width of WIDTHS) {
		await page.setViewportSize({ width, height: 900 });
		expect.soft(await overflow(page), `${width}`).toBe('');

		const main = await page.locator('.ctp-split__main > .ctp-panel').last().boundingBox();
		const aside = await page.locator('.ctp-split__aside').boundingBox();
		expect.soft(aside.x > main.x + main.width - 1, `daneben bei ${width}`).toBe(width >= 1280);
	}

	await page.setViewportSize({ width: 1440, height: 900 });
	await page.addScriptTag({ path: AXE });
	const found = await page.evaluate(async () => {
		const result = await window.axe.run(
			{ include: [['.ctp-split'], ['.ctp-save-bar']] },
			{ runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa'] }, resultTypes: ['violations'] }
		);

		return result.violations.flatMap((violation) => violation.nodes.map((node) => `${violation.id} | ${node.target.join(' ')}`));
	});

	expect(found).toEqual([]);
});

test('Backend: Rahmen und Speicherleiste stehen auf jedem Reiter auf denselben Kanten', async ({ page }) => {
	test.setTimeout(240000);
	const urls = await tabs(page);

	await page.goto(admin('churchtools-plugin-settings', '&tab=design'));
	urls.push(...await page.locator('a.ctp-subtab:not(.ctp-subtab--active)')
		.evaluateAll((elements) => elements.map((element) => element.href)));

	const found = [];
	const reference = {};
	for (const url of urls) {
		await page.goto(url);
		for (const width of [1920, 1440, 1024, 390]) {
			await page.setViewportSize({ width, height: 900 });
			const edges = await page.evaluate(() => ['.ctp-frame', '.ctp-save-bar'].map((selector) => (
				[...document.querySelectorAll(selector)].map((element) => {
					const { left, right } = element.getBoundingClientRect();

					return `${Math.round(left)}-${Math.round(right)}`;
				})
			)));
			const [frames, bars] = edges;

			reference[width] = reference[width] || frames[0];
			if (frames.length !== 1 || [...frames, ...bars].some((edge) => edge !== reference[width])) {
				found.push(`${label(url)} | ${width} | Rahmen ${frames} | Leiste ${bars} | erwartet ${reference[width]}`);
			}
		}
	}

	expect(found).toEqual([]);
});

// Wie viele Spalten: verschiedene linke Kanten.
const columns = (page, selector) => page.locator(selector)
	.evaluateAll((elements) => new Set(elements.map((element) => Math.round(element.getBoundingClientRect().left))).size);

for (const [name, area, tab, selector] of [
	['Synchronisation', 'events', 'sync', '.ctp-panel--columns .form-table tr'],
	['Verbindung', 'settings', 'connection', '.ctp-panel--pair > h2'],
]) {
	test(`Backend: ${name} - zwei Spalten breit, eine schmal`, async ({ page }) => {
		await page.goto(admin(`churchtools-plugin-${area}`, `&tab=${tab}`));

		await page.setViewportSize({ width: 1920, height: 900 });
		expect(await columns(page, selector)).toBe(2);
		await page.setViewportSize({ width: 390, height: 900 });
		expect(await columns(page, selector)).toBe(1);
	});
}

test('Backend: Tags - die Vorschau folgt den Schaltern', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-events', '&tab=tags'));
	const form = page.locator('form.ctp-settings-form');
	const boxes = page.locator('.ctp-tile-grid input[type="checkbox"]');
	const shown = page.locator('.ctp-tag-preview .ctp-events__tag:visible');
	const all = await boxes.count();

	await expect(shown).toHaveCount(all);
	await boxes.first().click();
	await expect(shown).toHaveCount(all - 1);
	await expect(form).toHaveClass(DIRTY);
	await expect(page.locator('#ctp-tag-preview-none')).toBeHidden();
	await boxes.first().click();
	await expect(shown).toHaveCount(all);
	await expect(form).not.toHaveClass(DIRTY);

	for (let index = 0; index < all; index++) {
		await boxes.nth(index).click();
	}
	await expect(shown).toHaveCount(0);
	await expect(page.locator('#ctp-tag-preview-none')).toBeVisible();

	for (const width of WIDTHS) {
		await page.setViewportSize({ width, height: 900 });
		const main = await page.locator('.ctp-split__main').boundingBox();
		const aside = await page.locator('.ctp-split__aside').boundingBox();
		expect.soft(aside.x > main.x + main.width - 2, `daneben bei ${width}`).toBe(width >= 1280);
	}
});

for (const [section, id] of [['tile', 'ctp-design-order'], ['detail', 'ctp-design-detail-order']]) {
	test(`Backend: Design - Reihenfolge per Knopf und Tastatur (${section})`, async ({ page }) => {
		await page.goto(admin('churchtools-plugin-settings', `&tab=design&section=${section}`));
		const form = page.locator('form.ctp-settings-form');
		const items = page.locator(`#${id} li[data-key]`);
		const keys = () => items.evaluateAll((list) => list.map((item) => item.dataset.key));
		const input = page.locator(`#${id}-input`);
		const before = await keys();
		const count = before.length;

		await expect(items.first().locator('[data-move="up"]')).toBeDisabled();
		await expect(items.last().locator('[data-move="down"]')).toBeDisabled();

		const first = page.locator(`#${id} li[data-key="${before[0]}"]`);
		await first.locator('[data-move="down"]').focus();
		await page.keyboard.press('Enter');
		expect((await keys()).slice(0, 2)).toEqual([before[1], before[0]]);
		await expect(input).toHaveValue((await keys()).join(','));
		await expect(first.locator('[data-move="down"]')).toBeFocused();
		await expect(form).toHaveClass(DIRTY);
		await expect(page.locator('.ctp-save-bar__dirty')).toBeVisible();

		await first.locator('[data-move="up"]').click();
		expect(await keys()).toEqual(before);
		await expect(form).not.toHaveClass(DIRTY);
		// Am Rand ist der Knopf gesperrt, der Fokus steht auf dem anderen.
		await expect(first.locator('[data-move="down"]')).toBeFocused();

		for (let step = 1; step < count; step++) {
			await page.keyboard.press('Space');
		}
		expect((await keys())[count - 1]).toBe(before[0]);
		await expect(first.locator('[data-move="up"]')).toBeFocused();
		await expect(first.locator('[data-move="down"]')).toBeDisabled();

		const box = await first.locator('[data-move="up"]').boundingBox();
		expect(Math.min(box.width, box.height)).toBeGreaterThanOrEqual(24);
	});
}

test('Backend: Kalender - das Icon folgt der Farbe', async ({ page }) => {
	await page.goto(calendars());
	const card = page.locator('.ctp-calendar-card[data-id="1"]');
	const icon = card.locator('.ctp-tile__icon');

	await expect(icon).toHaveCSS('color', 'rgb(31, 95, 139)');
	await card.locator('.ctp-color-hex').fill('#123456');
	await expect(icon).toHaveCSS('color', 'rgb(18, 52, 86)');
	await card.locator('.ctp-color-input').fill('#654321');
	await expect(icon).toHaveCSS('color', 'rgb(101, 67, 33)');
	await card.locator('.ctp-color-reset').click();
	await expect(icon).toHaveCSS('color', 'rgb(51, 102, 153)');
});

test('Backend: Schalter- und Radio-Kacheln sehen aus wie die Kalender', async ({ page }) => {
	const look = (locator) =>
		locator.evaluate((element) => {
			const style = getComputedStyle(element);
			return [style.borderTopColor, style.backgroundColor, style.boxShadow, style.borderRadius];
		});

	await page.goto(calendars());
	const on = await look(page.locator('.ctp-calendar-card:not(.is-disabled)').first());
	const off = await look(page.locator('.ctp-calendar-card.is-disabled').first());

	for (const tab of ['rooms', 'tags']) {
		await page.goto(admin('churchtools-plugin-events', `&tab=${tab}`));
		const tile = page.locator('.ctp-tile:has(input[type="checkbox"])').first();
		const box = tile.locator('input');
		for (const [state, expected] of [[true, on], [false, off]]) {
			await box.setChecked(state);
			await page.mouse.move(0, 0);
			await expect.poll(() => look(tile), `${tab}: ${state ? 'ein' : 'aus'}`).toEqual(expected);
		}
	}

	const radios = [
		[admin('churchtools-plugin-events', '&tab=rooms'), '.ctp-tile:has(input[type="radio"])'],
		[admin('churchtools-plugin-settings', '&tab=design'), '.ctp-preset-option'],
	];
	for (const [url, selector] of radios) {
		await page.goto(url);
		const options = page.locator(selector);
		const face = (index) =>
			selector === '.ctp-preset-option' ? options.nth(index).locator('.ctp-preset-body') : options.nth(index);
		await options.nth(1).locator('input').check({ force: true });
		await page.mouse.move(0, 0);
		await expect.poll(() => look(face(1)), `${selector}: gewaehlt`).toEqual(on);
		await expect.poll(() => look(face(0)), `${selector}: nicht gewaehlt`).toEqual(off);
	}
});

test('Backend: wiederkehrende Knoepfe nennen ihren Bezug', async ({ page }) => {
	await page.goto(calendars());
	for (const name of ['Kopieren: Jugend', 'Zurücksetzen: Gottesdienst']) {
		await expect.soft(page.getByRole('button', { name, exact: true })).toHaveCount(1);
	}
	await expect.soft(page.getByLabel('Farbe als Hex-Code: Jugend', { exact: true })).toHaveCount(1);
});

test('Backend: Kopieren wird angesagt', async ({ page, context }) => {
	await context.grantPermissions(['clipboard-read', 'clipboard-write']);
	await page.goto(calendars());
	await page.getByRole('button', { name: 'Kopieren: Jugend', exact: true }).click();
	await expect(page.locator('#a11y-speak-polite')).toContainText('Kopiert!');
});

test('Backend: von rechts nach links', async ({ page }) => {
	const open = async (url) => {
		await page.goto(url);
		await page.evaluate(() => {
			document.documentElement.dir = 'rtl';
		});
	};

	await open(admin('churchtools-plugin-settings', '&tab=updates'));
	// Der Punkt steht rechts vor dem Text, nicht am linken Rand.
	expect.soft(await page.locator('.ctp-changelog-excerpt li').first()
		.evaluate((item) => getComputedStyle(item, '::before').right)).toBe('2px');

	await open(admin('churchtools-plugin-settings'));
	await expect.soft(page.locator('#ctp-instance')).toHaveCSS('direction', 'ltr');

	await open(calendars());
	await expect.soft(page.locator('.ctp-color-hex').first()).toHaveCSS('direction', 'ltr');
	const knob = (id) => page.locator(`.ctp-calendar-card[data-id="${id}"] .ctp-calendar-enabled`)
		.evaluate((box) => {
			const style = getComputedStyle(box, '::before');

			return parseFloat(style.left) + new DOMMatrix(style.transform).e;
		});
	expect.soft(await knob(1), 'an').toBe(2);
	expect.soft(await knob(3), 'aus').toBe(16);

	// Das Hex-Feld steht links vom Farbfeld und haelt Abstand.
	await open(admin('churchtools-plugin-settings', '&tab=design'));
	const [picker, hex] = await Promise.all(['.ctp-color-input', '.ctp-color-hex']
		.map((part) => page.locator(`p.ctp-color-field ${part}`).first().boundingBox()));
	expect.soft(picker.x - hex.x - hex.width).toBeGreaterThanOrEqual(6);
});

test('Backend: die Adresse wird beim Verlassen des Felds geprueft', async ({ page }) => {
	const sent = [];
	let release;

	await page.route('**/admin-ajax.php', async (route) => {
		const data = new URLSearchParams(route.request().postData() || '');

		if (data.get('action') !== 'ctp_check_instance') {
			return route.continue();
		}
		sent.push(Object.fromEntries(data));

		if (data.get('instance') === 'langsam.church.tools') {
			await new Promise((resolve) => {
				release = resolve;
			});
		}

		return route.fulfill({ json: { success: data.get('instance') !== 'falsch', data: { message: `Antwort ${data.get('instance')}` } } });
	});

	await page.goto(admin('churchtools-plugin-settings'));
	const field = page.locator('#ctp-instance');
	const result = page.locator('#ctp-instance-result');
	const leave = async (value) => {
		await field.fill(value);
		await field.blur();
	};

	await page.locator('#ctp-api-key').fill('geheim');
	await leave('muster.krz.tools');
	await expect(result).toHaveText('Antwort muster.krz.tools');
	await expect(result).toHaveClass(/is-success/);
	expect(Object.keys(sent[0]).sort()).toEqual(['action', 'instance', 'nonce']);

	await leave('falsch');
	await expect(result).toHaveClass(/is-error/);

	// Weitertippen nimmt das Ergebnis weg, ein leeres Feld fragt nicht.
	await field.fill('');
	await expect(result).toBeEmpty();
	await field.blur();
	expect(sent).toHaveLength(2);

	// Die spaete Antwort auf die aeltere Adresse zaehlt nicht mehr.
	await leave('langsam.church.tools');
	await expect.poll(() => typeof release).toBe('function');
	await leave('neu.church.tools');
	await expect(result).toHaveText('Antwort neu.church.tools');
	const late = page.waitForResponse((response) => (response.request().postData() || '').includes('langsam'));
	release();
	await (await late).finished();
	await expect(result).toHaveText('Antwort neu.church.tools');
});
