/**
 * Breite der Seite beim Oeffnen des Popups. Eigene Datei, weil es dafuer einen
 * Browser mit klassischen Rollbalken braucht und `launchOptions` je Worker
 * gelten; sonst blendet der kopflose Browser die Balken aus.
 */

const { test, expect } = require('@playwright/test');

test.use({
	launchOptions: {
		...(process.env.CTP_CHROMIUM ? { executablePath: process.env.CTP_CHROMIUM } : {}),
		ignoreDefaultArgs: ['--hide-scrollbars'],
		args: ['--disable-features=OverlayScrollbar,FluentOverlayScrollbar'],
	},
});

const barWidth = (page) => page.evaluate(() => window.innerWidth - document.documentElement.clientWidth);
const contentWidth = (page) => page.evaluate(() => document.body.getBoundingClientRect().width);

for (const length of ['lange', 'kurze']) {
	test(`Popup: Die Breite bleibt auf einer ${length}n Seite gleich`, async ({ page }) => {
		const short = length === 'kurze';
		await page.setViewportSize({ width: 1000, height: short ? 2000 : 500 });
		await page.goto('/bt-liste/');

		if (short) {
			await page.locator('.ctp-events__item').evaluateAll((all) => all.slice(1).forEach((item) => item.remove()));
			expect(await barWidth(page)).toBe(0);
		} else {
			expect(await barWidth(page)).toBeGreaterThan(0);
		}

		const before = await contentWidth(page);
		await page.locator('.ctp-events__card-trigger').first().click();
		await expect(page.locator('dialog.ctp-events__modal[open]')).toHaveCount(1);

		expect(await contentWidth(page)).toBe(before);
	});
}
