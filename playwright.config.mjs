import { defineConfig, devices } from '@playwright/test';

/**
 * Browser tests (#2623): the site in a real browser, against a database seeded by
 * Tests\Support\BrowserSeeder. `npm run test:browser` starts the app itself; see CLAUDE.md.
 */
const port = 8123;
const baseURL = `http://127.0.0.1:${port}`;
// nothing listens there, so a request the app makes to another site fails instead of leaving
const nowhere = 'http://127.0.0.1:9';

export default defineConfig({
    testDir: 'tests/browser',
    outputDir: 'storage/browser-tests/results',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    // each try signs in as somebody new (fixtures.mjs), so a second one starts clean
    retries: process.env.CI ? 1 : 0,
    workers: 2,
    timeout: 30_000,
    expect: { timeout: 10_000 },
    reporter: process.env.CI ? [['github'], ['list']] : 'list',
    use: {
        ...devices['Desktop Chrome'],
        baseURL,
        actionTimeout: 10_000,
        timezoneId: 'America/New_York',
        screenshot: 'only-on-failure',
        trace: 'on-first-retry',
    },
    webServer: {
        command: 'sh tests/browser/serve.sh',
        url: `${baseURL}/up`,
        timeout: 120_000,
        reuseExistingServer: false,
        env: {
            APP_ENV: 'testing',
            APP_URL: baseURL,
            BROWSER_TEST_PORT: String(port),
            CACHE_DRIVER: 'file',
            SESSION_DRIVER: 'file',
            QUEUE_DRIVER: 'sync',
            MAIL_MAILER: 'array',
            BCRYPT_ROUNDS: '4',
            // both are on in production
            PLAYER_BAR_ENABLED: 'true',
            PAGE_VISITS_ENABLED: 'true',
            GOOGLE_ANALYTICS: '',
            GOOGLE_TAGS: '',
            SENTRY_DSN: '',
            SENTRY_LARAVEL_DSN: '',
            // the photo disk needs a full set to be built at all
            DIGITALOCEAN_SPACES_KEY: 'none',
            DIGITALOCEAN_SPACES_SECRET: 'none',
            DIGITALOCEAN_SPACES_REGION: 'none',
            DIGITALOCEAN_SPACES_BUCKET: 'none',
            DIGITALOCEAN_SPACES_ENDPOINT: 'https://spaces.invalid',
            DIGITALOCEAN_SPACES_URL: '',
            HTTP_PROXY: nowhere,
            HTTPS_PROXY: nowhere,
            http_proxy: nowhere,
            https_proxy: nowhere,
            NO_PROXY: '127.0.0.1,localhost',
            no_proxy: '127.0.0.1,localhost',
        },
    },
});
