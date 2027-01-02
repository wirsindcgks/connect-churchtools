/**
 * Das Backend des Plugins: jeder Reiter bei vier Breiten ohne waagerechten
 * Ueberlauf, Textkontrast mit axe, dazu Schalter und Speicherleiste.
 */

const { execFileSync } = require('child_process');
const path = require('path');
const { test, expect } = require('@playwright/test');

const AXE = require.resolve('axe-core/axe.min.js');
const WIDTHS = [1440, 1024, 782, 390];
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

test('Backend: axe Textkontrast', async ({ page }) => {
	test.setTimeout(180000);
	const found = [];

	for (const url of await tabs(page)) {
		await page.goto(url);
		await page.addScriptTag({ path: AXE });

		found.push(...await page.evaluate(async (view) => {
			const result = await window.axe.run(
				{ include: [['.ctp-admin']] },
				{ runOnly: { type: 'rule', values: ['color-contrast'] }, resultTypes: ['violations'] }
			);

			return result.violations.flatMap((violation) => violation.nodes.map((node) => (
				`${view} | ${node.target.join(' ')} | ${node.any.map((check) => check.message).join(' ')}`
			)));
		}, label(url)));
	}

	expect(found).toEqual([]);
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

test('Backend: Speicherleiste schwebt erst nach einer Aenderung', async ({ page }) => {
	await page.goto(admin('churchtools-plugin-events', '&tab=sync'));

	const bar = page.locator('.ctp-save-bar');

	await expect.soft(bar).toHaveCSS('position', 'static');
	await page.locator('.ctp-settings-form input[type="number"]').first().fill('300');
	await expect.soft(bar).toHaveCSS('position', 'sticky');
	await expect.soft(bar).toBeInViewport();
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
				text.selectNodeContents(document.querySelector(`label[for="${box.id}"]`));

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

// Nimmt die Markierung zurueck, damit der naechste Schritt fuer sich zaehlt.
const settle = (form) => form.evaluate((element) => element.classList.remove('ctp-settings-form--dirty'));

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

	// Schon alle aktiv: nichts geaendert.
	await settle(form);
	await page.locator('.ctp-calendar-bulk[data-enable="1"]').click();
	await expect.soft(form).not.toHaveClass(DIRTY);

	await page.locator('.ctp-calendar-card[data-id="1"] .ctp-color-hex').fill('#123456');
	await expect.soft(form, 'Hex-Eingabe').toHaveClass(DIRTY);

	// Ohne Mediendialog: den Knopf zeigen, den ein gewaehltes Bild zeigt.
	await settle(form);
	const remove = page.locator('.ctp-image-remove').first();
	await remove.evaluate((button) => {
		button.closest('.ctp-image-field').querySelector('.ctp-image-id').value = '5';
		button.hidden = false;
	});
	await remove.click();
	await expect.soft(form, 'Bild entfernen').toHaveClass(DIRTY);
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

	await settle(form);
	await page.locator('#ctp-design-order .ctp-order-item__remove').click();
	await expect.soft(form, 'Abstand entfernen').toHaveClass(DIRTY);

	await page.locator('#ctp-design-order').evaluate((list) => list.appendChild(list.firstElementChild));
	await settle(form);
	await reset.click();
	await expect.soft(form, 'Reihenfolge zuruecksetzen').toHaveClass(DIRTY);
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
