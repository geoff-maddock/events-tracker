import { expect, test } from './fixtures.mjs';

test.use({ viewport: { width: 390, height: 844 }, hasTouch: true });

const PAGES = ['/', '/events', '/events/show-01', '/entities', '/entities/browser-hall', '/series', '/calendar', '/search?keyword=show', '/login'];

for (const address of PAGES) {
    test(`${address} fits a phone's width`, async ({ page }) => {
        await page.goto(address);
        // <main> hides what runs over its edge, so the window alone wouldn't show it
        const wide = await page.evaluate(() => [document.documentElement, document.body, document.getElementById('main-content')]
            .filter((box) => box.scrollWidth > box.clientWidth)
            .map((box) => `${box.id || box.tagName}: ${box.scrollWidth}px in ${box.clientWidth}px`));
        expect(wide).toEqual([]);
    });
}
