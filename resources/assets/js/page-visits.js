/**
 * Page changes without a full reload (#2607), on pages that carry the
 * page-visits meta tag (config/page_visits.php). Turbo Drive fetches the next page
 * and replaces <body>, so what sits outside it carries on. onPage(), everyPage()
 * and visitPage() come from partials/page-visits.blade.php.
 *
 * Anything this can't do is left to the browser: a page that isn't covered, an
 * error page, a download, and every form without data-turbo="true".
 */
import * as Turbo from '@hotwired/turbo';

const COVERED = new RegExp(document.querySelector('meta[name="page-visits"]').content);

// a form's reply is often a redirect to a page that has to load in full, or a page of its own
Turbo.config.forms.mode = 'optin';

const isCovered = (url) => url.origin === window.location.origin && COVERED.test(url.pathname);

document.addEventListener('turbo:click', (event) => {
    if (!isCovered(new URL(event.detail.url))) event.preventDefault();
});

window.visitPage = (address) => {
    const url = new URL(address, window.location.href);
    if (isCovered(url)) Turbo.visit(url.href);
    else window.location.href = url.href;
};

document.addEventListener('turbo:before-fetch-request', (event) => {
    event.detail.fetchOptions.headers['X-Page-Visit'] = '1';
});

document.addEventListener('turbo:before-fetch-response', (event) => {
    const { response } = event.detail.fetchResponse;
    if (response.status < 400) return;

    event.preventDefault();
    if (event.target instanceof HTMLFormElement) {
        const message = response.status === 419
            ? 'Your session has expired. Reload the page and try again.'
            : 'That didn’t work. Please try again.';
        window.notify({ title: 'Something went wrong', message, level: 'error' });
    } else if (response.url === window.location.href) {
        window.location.reload();
    } else {
        window.location.href = response.url;
    }
});

/**
 * The list filters post to an address that answers GET the same way. As a GET
 * they are a page change like any other, and Back returns to the filtered list.
 */
window.everyPage(() => {
    document.querySelectorAll('form[name="filters"][data-turbo="true"][method="post" i]').forEach((form) => {
        form.method = 'get';
        form.querySelector('input[name="_token"]')?.remove();
    });
});

// how the page now shown was reached, and where <main> was left on each one: from
// 1024px it scrolls in place of the window, which is all Turbo looks after
let action = null;
let shown = null;
const scrolled = new Map();
const main = () => document.getElementById('main-content');
const historyEntry = () => window.history.state?.turbo?.restorationIdentifier;

document.addEventListener('turbo:visit', (event) => {
    action = event.detail.action;
});

const cameBackByLoad = window.cameBack;
window.cameBack = () => (action === null ? cameBackByLoad() : action === 'restore');

document.addEventListener('turbo:before-render', () => {
    if (shown && main()) scrolled.set(shown, main().scrollTop);
    // Turbo keeps every script it has seen in the head, structured data included
    document.head.querySelectorAll('script[type="application/ld+json"]').forEach((data) => data.remove());
});

document.addEventListener('turbo:load', () => {
    shown = historyEntry();
    if (action === null) return;

    if (action === 'restore' && main()) main().scrollTop = scrolled.get(shown) ?? 0;

    // a full load starts a screen reader at the top of the page and reads its title
    if (document.activeElement === document.body) main()?.focus({ preventScroll: true });
    const announcer = document.createElement('div');
    announcer.className = 'sr-only';
    announcer.setAttribute('aria-live', 'polite');
    document.body.append(announcer);
    setTimeout(() => { announcer.textContent = document.title; }, 100);

    // Analytics counts the first page itself (partials/analytics)
    window.gtag?.('event', 'page_view', { page_title: document.title, page_location: window.location.href });
});
