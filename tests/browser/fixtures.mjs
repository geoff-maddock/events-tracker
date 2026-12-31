import { createRequire } from 'node:module';
import { existsSync, readFileSync } from 'node:fs';
import path from 'node:path';
import { test as base, expect } from '@playwright/test';
import { SOUNDCLOUD_API, bandcampFrame, soundcloudFrame } from './stubs.mjs';

const require = createRequire(import.meta.url);
const modules = path.resolve(import.meta.dirname, '../../node_modules');
const TYPES = { '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.woff': 'font/woff', '.png': 'image/png', '.gif': 'image/gif' };

/**
 * A file the layout loads from a CDN, out of the same npm package. The package has to be the
 * version the page asks for: integrity hashes are checked here as they are on the site.
 */
function cdnFile(url) {
    let match = url.href.match(/^https:\/\/cdn\.jsdelivr\.net\/npm\/([^@/]+)@([^/]+)\/([^?]+)/);
    if (!match) {
        // cdnjs has the files of a package's dist folder
        match = url.href.match(/^https:\/\/cdnjs\.cloudflare\.com\/ajax\/libs\/([^/]+)\/([^/]+)\/([^?]+)/);
        if (match) match[3] = `dist/${match[3]}`;
    }
    if (!match) return null;

    const [, name, version, file] = match;
    const manifest = path.join(modules, name, 'package.json');
    const installed = existsSync(manifest) ? require(manifest).version : 'none';
    if (installed !== version) {
        throw new Error(`The page loads ${name} ${version} from a CDN and the tests have ${installed}: npm install --save-dev --save-exact ${name}@${version}`);
    }
    return path.join(modules, name, file);
}

export const test = base.extend({
    /** What the page asked of SoundCloud and Bandcamp: the addresses of their players. */
    players: async ({}, use) => use([]), // eslint-disable-line no-empty-pattern

    /** Nothing leaves this machine, and a test fails on a request that tries, on an uncaught
     *  error in the page and on a server error. */
    context: async ({ context, baseURL, players }, use) => {
        const problems = [];
        context.on('weberror', (error) => problems.push(`Uncaught error on ${error.page()?.url()}: ${error.error().stack}`));
        context.on('response', (response) => {
            if (response.status() >= 500) problems.push(`${response.status()} from ${response.url()}`);
        });

        await context.route((url) => url.origin !== baseURL && url.protocol.startsWith('http'), async (route) => {
            const url = new URL(route.request().url());
            try {
                const file = cdnFile(url);
                if (file) {
                    await route.fulfill({
                        body: readFileSync(file),
                        contentType: TYPES[path.extname(file)],
                        headers: { 'access-control-allow-origin': '*' },
                    });
                    return;
                }
            } catch (error) {
                problems.push(error.message);
                await route.abort();
                return;
            }

            if (url.href === 'https://w.soundcloud.com/player/api.js') {
                await route.fulfill({ body: SOUNDCLOUD_API, contentType: 'text/javascript' });
            } else if (url.host === 'w.soundcloud.com' || (url.host === 'bandcamp.com' && url.pathname.startsWith('/EmbeddedPlayer/'))) {
                players.push(url.href);
                await route.fulfill({ body: url.host === 'bandcamp.com' ? bandcampFrame : soundcloudFrame, contentType: 'text/html' });
            } else {
                problems.push(`Request to another site: ${url.href}`);
                await route.abort();
            }
        });

        await use(context);
        expect(problems).toEqual([]);
    },
});

export { expect };

/** The account Tests\Support\BrowserSeeder made for this test and this try. */
export const member = (name, testInfo) => ({
    name: `Member ${name} ${testInfo.retry}`,
    email: `${name}-${testInfo.retry}@example.org`,
    password: 'password',
});

/** Fill in the sign-in form that is open. */
export async function submitLogin(page, { email, password }) {
    await page.locator('#main-content input[name="email"]').fill(email);
    await page.locator('#main-content input[name="password"]').fill(password);
    await page.locator('#main-content').getByRole('button', { name: 'Sign In', exact: true }).click();
}

export async function signIn(page, who) {
    await page.goto('/login');
    await submitLogin(page, who);
    await expect(page.locator('aside').getByRole('button', { name: who.name })).toBeVisible();
}

/** Choose an option of a select2 field as a visitor does: open it, type, click. */
export async function pick(page, select, search) {
    const box = page.locator(`${select} + .select2-container`);
    await box.click();
    const list = page.locator('.select2-container--open');
    // a multi-select is typed into in place, a single one in the list it opens
    await list.locator('.select2-search__field').first().fill(search);
    await list.getByRole('option', { name: search, exact: true }).click();
    await expect(box).toContainText(search);
}
