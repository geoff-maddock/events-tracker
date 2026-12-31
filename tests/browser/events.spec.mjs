import { expect, member, pick, signIn, test } from './fixtures.mjs';

test('add an event with a venue and a tag', async ({ page }, testInfo) => {
    await signIn(page, member('add-event', testInfo));
    await page.goto('/events/create');

    const name = `Added in a browser ${testInfo.retry}`;
    // the slug is made from the name as it is typed
    await page.locator('#name').pressSequentially(name);
    await expect(page.locator('#slug')).not.toBeEmpty();
    await page.locator('#description').fill('Made by a browser test.');
    await pick(page, '#event_type_id', 'Concert');
    await pick(page, '#venue_id', 'Browser Hall');
    await pick(page, '#tag_list', 'Browsercore');
    const nextYear = new Date().getFullYear() + 1;
    await page.locator('#start_at').fill(`${nextYear}-06-15T20:00`);
    await page.locator('#event-create-form').getByRole('button', { name: 'Add Event' }).click();

    await expect(page.getByRole('heading', { level: 1 })).toContainText(name);
    const main = page.locator('#main-content');
    await expect(main.getByRole('link', { name: 'Browser Hall' }).first()).toBeVisible();
    await expect(main.getByRole('link', { name: 'Browsercore' }).first()).toBeVisible();
    await expect(main).toContainText('June 15th');
});

test('filter the events by a venue from the dropdown', async ({ page }) => {
    await page.goto('/events');
    await page.getByRole('button', { name: 'Show Filters' }).click();
    // the list isn't in the page: it is fetched when the dropdown opens
    await expect(page.locator('select[name="filters[venue]"] option', { hasText: 'Browser Hall' })).toHaveCount(0);
    await pick(page, 'select[name="filters[venue]"]', 'Browser Hall');
    await page.locator('#filter-panel').getByRole('button', { name: 'Apply' }).click();
    await expect(page.locator('#active-filters-badges')).toContainText('Venue: Browser Hall');
    await expect(page.locator('[data-list-items] [data-card="event"]').first()).toBeVisible();
});

test('the event list loads its next page', async ({ page }) => {
    await page.goto('/events');
    const cards = page.locator('[data-list-items] [data-card="event"]');
    const first = await cards.count();
    expect(first).toBeGreaterThan(0);

    await cards.last().scrollIntoViewIfNeeded();
    await expect.poll(() => cards.count()).toBeGreaterThan(first);
    const names = await cards.evaluateAll((all) => all.map((card) => card.id));
    expect(new Set(names).size).toBe(names.length);
});
