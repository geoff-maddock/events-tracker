import { expect, test } from './fixtures.mjs';

const seconds = (clock) => clock.split(':').reduce((total, part) => total * 60 + Number(part), 0);

/** Go to other pages by their links, the way that must not stop the music. */
async function lookAround(page, check) {
    await page.evaluate(() => { window.sameDocument = true; });
    for (const [name, url] of [['Calendar', /\/calendar$/], ['Events', /\/events$/]]) {
        await page.locator('aside nav').getByRole('link', { name, exact: true }).click();
        await expect(page).toHaveURL(url);
        await check();
    }
    expect(await page.evaluate(() => window.sameDocument), 'a link loaded the whole page').toBe(true);
}

test('SoundCloud keeps playing from page to page', async ({ page, players }) => {
    await page.goto('/events?filters[name]=SoundCloud+Act');
    expect(players).toEqual([]);
    await page.locator('[data-card="event"] [data-player-launch]:visible').click();

    const player = page.getByRole('region', { name: 'Audio player' });
    const position = async () => seconds(await player.locator('[data-part="position"]').innerText());
    await expect(player).toContainText('SoundCloud Act');
    await expect.poll(position).toBeGreaterThan(2);

    let heard = await position();
    await lookAround(page, async () => {
        await expect.poll(position).toBeGreaterThan(heard);
        heard = await position();
    });
    expect(players).toHaveLength(1);

    await player.getByRole('button', { name: 'Pause' }).click();
    await expect(player.getByRole('button', { name: 'Play', exact: true })).toBeVisible();
});

test('Bandcamp keeps playing from page to page', async ({ page, players }) => {
    await page.goto('/events?filters[name]=Bandcamp+Act');
    expect(players).toEqual([]);
    await page.locator('[data-card="event"] [data-player-launch]:visible').click();

    const frame = page.frameLocator('iframe[title="Bandcamp player"]');
    await frame.getByRole('button', { name: 'Play' }).click();
    await lookAround(page, () => expect(frame.getByRole('button', { name: 'Playing' })).toBeVisible());
    expect(players).toHaveLength(1);
});
