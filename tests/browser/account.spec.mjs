import { expect, member, signIn, submitLogin, test } from './fixtures.mjs';

test('sign in and out', async ({ page }, testInfo) => {
    const who = member('session', testInfo);
    await signIn(page, who);

    await page.locator('aside').getByRole('button', { name: who.name }).click();
    await page.locator('aside').getByRole('button', { name: 'Log out' }).click();
    await expect(page.locator('aside').getByRole('button', { name: who.name })).toHaveCount(0);

    await page.goto('/events/create');
    await expect(page).toHaveURL(/\/login$/);
});

test('a wrong password is refused', async ({ page }, testInfo) => {
    await page.goto('/login');
    await submitLogin(page, { ...member('session', testInfo), password: 'not the password' });
    await expect(page.locator('#main-content')).toContainText('These credentials do not match our records');
});

test('say you are going, and take it back', async ({ page }, testInfo) => {
    await signIn(page, member('attend', testInfo));
    await page.goto('/events/show-02');
    await page.getByRole('link', { name: "I'm going" }).click();
    await expect(page.getByRole('link', { name: "You're going" })).toBeVisible();

    await page.reload();
    await page.getByRole('link', { name: "You're going" }).click();
    await expect(page.getByRole('link', { name: "I'm going" })).toBeVisible();
});

test('follow a venue, and stop', async ({ page }, testInfo) => {
    await signIn(page, member('follow', testInfo));
    await page.goto('/entities/browser-hall');
    const header = page.locator('[data-entity-actions]');
    await header.getByRole('link', { name: 'Follow', exact: true }).click();
    await expect(header.getByRole('link', { name: 'Following', exact: true })).toBeVisible();

    await page.reload();
    await header.getByRole('link', { name: 'Following', exact: true }).click();
    await expect(header.getByRole('link', { name: 'Follow', exact: true })).toBeVisible();
});

test('signed out, "I\'m going" counts once signed in', async ({ page }, testInfo) => {
    await page.goto('/events/show-03');
    await page.getByRole('link', { name: "I'm going" }).click();
    await submitLogin(page, member('guest-attend', testInfo));
    await expect(page).toHaveURL(/\/events\/show-03/);
    await expect(page.getByRole('link', { name: "You're going" })).toBeVisible();
});

test('signed out, Follow counts once signed in', async ({ page }, testInfo) => {
    await page.goto('/entities/browser-presents');
    await page.locator('[data-entity-actions]').getByRole('link', { name: 'Follow', exact: true }).click();
    await submitLogin(page, member('guest-follow', testInfo));
    await expect(page).toHaveURL(/\/entities\/browser-presents/);
    await expect(page.locator('[data-entity-actions]').getByRole('link', { name: 'Following', exact: true })).toBeVisible();
});
