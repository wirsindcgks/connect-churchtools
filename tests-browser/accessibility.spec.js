/**
 * axe-core ueber alles, was das Plugin ausgibt (`.ctp-events`, Popup
 * eingeschlossen), gegen WCAG 2.2 A und AA. Theme und Seite drumherum bleiben
 * aussen vor. Automatische Pruefungen finden nur einen Teil der Huerden.
 */

const { test, expect } = require('@playwright/test');

const AXE = require.resolve('axe-core/axe.min.js');
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

const TRIGGER = '.ctp-events__card-trigger:visible';
const MONTH = '.ctp-events__month-entry:visible, button.ctp-events__month-day:visible';

const VIEWS = {
	'Liste mit Finder': '/bt-liste/',
	Kacheln: '/bt-raster/',
	'Naechster Termin': '/bt-naechster/',
	Monat: '/bt-monat-filter/',
	Gruppen: '/bt-gruppen/',
	'Gruppen gross': '/bt-gruppen-gross/',
	Beitraege: '/bt-beitraege/',
	'Beitraege gross': '/bt-beitraege-gross/',
};

test.use({ viewport: { width: 1280, height: 900 }, contextOptions: { reducedMotion: 'reduce' } });

async function open(page, name, url) {
	await page.goto(url);

	if (name === 'Monat') {
		// Die Termine beginnen erst im naechsten Monat.
		const title = page.locator('.ctp-events__month-title');
		const current = await title.textContent();
		await page.locator('.ctp-events__month-next').click();
		await expect(title).not.toHaveText(current);
	}

	// Eine leere Ansicht waere auch ohne Verstoesse.
	await expect(page.locator(name === 'Monat' ? MONTH : TRIGGER).first(), name).toBeVisible();
}

// Eine lesbare Zeile je Fundstelle.
async function violations(page, view) {
	if (!(await page.evaluate(() => !!window.axe))) {
		await page.addScriptTag({ path: AXE });
	}

	return page.evaluate(async ([label, values]) => {
		const result = await window.axe.run(
			{ include: [['.ctp-events']] },
			{ runOnly: { type: 'tag', values }, resultTypes: ['violations'] }
		);

		return result.violations.flatMap((violation) => violation.nodes.map((node) => {
			const message = [...node.any, ...node.all, ...node.none].map((check) => check.message).join(' ');

			return `${label} | ${violation.id} | ${node.target.join(' ')} | ${message}`;
		}));
	}, [view, TAGS]);
}

// Je Popup, was drinstehen muss - sonst pruefte axe eine leere Huelle.
const POPUPS = {
	Termin: ['/bt-liste/', ['img', '.ctp-events__tag', '.ctp-events__signup', '.ctp-events__import-summary']],
	Gruppe: ['/bt-gruppen/', ['img', '.ctp-groups__posts-title']],
	Beitrag: ['/bt-beitraege/', ['img', '.ctp-events__detail-title']],
};

async function popupViolations(page, label, query) {
	const dialog = page.locator('.ctp-events dialog.ctp-events__modal[open]');
	const found = [];

	for (const [name, [url, parts]] of Object.entries(POPUPS)) {
		await page.goto(url + query);
		await page.locator(TRIGGER).first().click();
		await expect(dialog, name).toBeVisible();

		for (const part of parts) {
			await expect(dialog.locator(part).first(), `${name}: ${part}`).toBeVisible();
		}

		if (name === 'Termin') {
			await dialog.locator('.ctp-events__import-summary').click();
			await expect(dialog.locator('.ctp-events__import')).toHaveAttribute('open', '');
		}

		found.push(...await violations(page, `Popup ${name} ${label}`));
	}

	return found;
}

for (const width of [1280, 390]) {
	test(`axe: alle Ansichten bei ${width} px`, async ({ page }) => {
		test.setTimeout(60000);
		await page.setViewportSize({ width, height: 900 });
		const found = [];

		for (const [name, url] of Object.entries(VIEWS)) {
			await open(page, name, url);

			// Ohne sie pruefte der Lauf weder Tags noch Anmeldung oder Plaetze.
			if (name === 'Liste mit Finder') {
				await expect(page.locator('.ctp-events__tag').first()).toBeVisible();
				await expect(page.locator('.ctp-events__signup').first()).toBeVisible();
			}

			if (name === 'Gruppen') {
				await expect(page.locator('.ctp-events__badge').first()).toBeVisible();
			}

			found.push(...await violations(page, `${name} ${width}`));
		}

		expect(found).toEqual([]);
	});

	test(`axe: Popups bei ${width} px`, async ({ page }) => {
		await page.setViewportSize({ width, height: 900 });

		expect(await popupViolations(page, String(width), '')).toEqual([]);
	});
}

test('axe: gewaehlter gelber Kalenderknopf', async ({ page }) => {
	await page.goto('/bt-raster/');
	await page.locator('[data-ctp-finder-calendar="2"]').click();
	await expect(page.locator('.ctp-events')).toHaveClass(/ctp-events--searching/);
	await expect(page.locator(TRIGGER)).toHaveCount(2);

	expect(await violations(page, 'Kacheln, Kalender gelb gewaehlt')).toEqual([]);
});

test('axe: dunkler Grund', async ({ page }) => {
	test.setTimeout(60000);
	const found = [];

	for (const [name, url] of Object.entries(VIEWS)) {
		await open(page, name, `${url}?ctp_dunkel=1`);
		// Sonst waere der Grund gar nicht beim Plugin angekommen.
		await expect(page.locator('.ctp-events').first()).toHaveAttribute('style', /--ctp-button-ground:#111111/);

		found.push(...await violations(page, `${name} dunkel`));
	}

	found.push(...await popupViolations(page, 'dunkel', '?ctp_dunkel=1'));

	expect(found).toEqual([]);
});

test('axe: Gruppenseite', async ({ page }) => {
	await page.goto('/bt-gruppenseiten/hauskreis-nord-11/');
	await expect(page.getByRole('heading', { level: 1, name: 'Hauskreis Nord' })).toBeVisible();
	await expect(page.locator('.ctp-groups__posts-title')).toBeVisible();

	expect(await violations(page, 'Gruppenseite')).toEqual([]);
});

test('axe: Beitragsseite', async ({ page }) => {
	await page.goto('/bt-beitraege/rueckblick-auf-den-ausflug-21/');
	await expect(page.getByRole('heading', { level: 1, name: 'Rueckblick auf den Ausflug' })).toBeVisible();

	expect(await violations(page, 'Beitragsseite')).toEqual([]);
});

test('axe: Terminseite', async ({ page }) => {
	await page.goto('/bt-liste/');
	await page.goto(await page.locator(TRIGGER).first().getAttribute('href'));
	await expect(page.getByRole('heading', { name: 'Gottesdienst 1' }).first()).toBeVisible();
	await page.locator('.ctp-events__import-summary').click();
	await expect(page.locator('.ctp-events__import')).toHaveAttribute('open', '');

	expect(await violations(page, 'Terminseite')).toEqual([]);
});
