/**
 * Lists that load their next page as the end scrolls near (#2592), for a list
 * followed by <x-list-more>. The next page is the ordinary page its link leads
 * to: the rows are taken out of [data-list-items] and added here, so a list needs
 * no address of its own for this, and the page links work without it.
 *
 * "Load more" is always there while there is more. Scrolling presses it, up to
 * AUTO_LOADS times in a row; then it waits for a tap, so the footer can be reached.
 *
 * Coming back from an event, most browsers show the page as it was left. One that
 * builds it anew gets the same pages loaded again and the row that was on top.
 *
 * The page links after the list go while this runs. Those above it stay on a wide
 * screen, to jump far into a long list, and go on a phone (tailwind.css).
 */

// where the layout gets its sidebar, and <main> scrolls in place of the window
const WIDE = window.matchMedia('(min-width: 1024px)');
const AUTO_LOADS = 5;
const TIMEOUT = 20000;
// don't rebuild an endless list row by row for someone who presses Back
const MAX_RESTORED_PAGES = 20;

const FAILED = 'Couldn’t load more.';
const CHANGED = 'This list was changed in another tab.';

class ListChanged extends Error {}

function rowsOf(items) {
    // a table's head is its own on every page
    return [...items.children].filter((row) => row.tagName !== 'THEAD');
}

/** The box that scrolls: the window on a phone, <main> beside the sidebar. */
function scrollBox() {
    const main = document.getElementById('main-content');
    return main && main.scrollHeight > main.clientHeight + 1 ? main : null;
}

function startList(items, more, signal) {
    const button = more.querySelector('[data-list-more-button]');
    const error = more.querySelector('[data-list-more-error]');
    const end = more.querySelector('[data-list-more-end]');
    const status = more.querySelector('[data-list-more-status]');
    const store = `list-pages:${location.pathname}${location.search}`;

    let next = more.dataset.next;
    let loaded = 0;
    let autoLeft = AUTO_LOADS;
    let loading = false;
    let stopped = false;
    let observer = null;

    /** A heading that only says what the last one already said. */
    function dropRepeatedHeading(rows) {
        const spoken = (heading) => heading.textContent.trim() !== '';
        const last = [...items.querySelectorAll('[data-list-heading]')].filter(spoken).pop();
        const first = rows
            .flatMap((row) => (row.matches('[data-list-heading]') ? [row] : [...row.querySelectorAll('[data-list-heading]')]))
            .find(spoken);
        if (!last || !first || last.textContent.trim() !== first.textContent.trim()) return rows;

        if (rows.includes(first)) return rows.filter((row) => row !== first);
        // the bar over a poster stays, empty, so the posters of a row line up
        first.textContent = '\u00a0';
        first.classList.remove('card-date-bar-weekend-tw');
        first.classList.add('card-date-bar-empty-tw');
        return rows;
    }

    function append(page) {
        const source = page.querySelector('[data-list-items]');
        const sourceMore = page.querySelector('[data-list-more]');
        // a sign-in or error page has no list: add nothing of it (#1038)
        if (!source || !sourceMore) throw new Error('No list in the response');
        if (source.dataset.listItems !== items.dataset.listItems) throw new ListChanged();

        // something added to the list meanwhile moves rows on to the next page
        const rows = dropRepeatedHeading(
            rowsOf(source).filter((row) => !row.id || !document.getElementById(row.id))
        );
        items.append(...rows.map((row) => document.importNode(row, true)));

        next = sourceMore.dataset.next;
        loaded += 1;

        const { to, total } = sourceMore.dataset;
        if (to) {
            document.querySelectorAll('[data-list-to]').forEach((count) => {
                count.textContent = to;
            });
        }
        status.textContent = to ? `More loaded, showing ${total ? `${to} of ${total}` : `the first ${to}`}.` : 'More loaded.';

        // the new cards' players (custom.js)
        window.App?.loadEmbeds?.();
    }

    function render() {
        const focused = document.activeElement === button;
        button.hidden = !next;
        end.hidden = Boolean(next);
        // the button is gone: keep a keyboard user's place
        if (focused && !next) end.focus({ preventScroll: true });
    }

    function fail(reason) {
        stopped = true;
        const changed = reason instanceof ListChanged;
        error.textContent = changed ? CHANGED : FAILED;
        error.hidden = false;
        button.textContent = changed ? 'Reload the list' : 'Try again';
        button.dataset.reload = changed ? 'true' : '';
        status.textContent = error.textContent;
    }

    async function load() {
        if (loading || !next) return false;
        loading = true;
        error.hidden = true;
        items.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
        button.textContent = 'Loading…';

        try {
            const response = await fetch(next, {
                headers: { Accept: 'text/html' },
                credentials: 'same-origin',
                signal: AbortSignal.timeout(TIMEOUT),
            });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            append(new DOMParser().parseFromString(await response.text(), 'text/html'));
            stopped = false;
            button.textContent = 'Load more';
            render();
            return true;
        } catch (reason) {
            fail(reason);
            return false;
        } finally {
            loading = false;
            items.removeAttribute('aria-busy');
            button.removeAttribute('aria-disabled');
        }
    }

    /** Look again: the end may still be in view after a short page. */
    function watch() {
        observer?.disconnect();
        observer = null;
        if (!next || stopped || autoLeft <= 0 || signal.aborted) return;

        observer = new IntersectionObserver(async (entries) => {
            if (loading || !entries.some((entry) => entry.isIntersecting)) return;
            autoLeft -= 1;
            await load();
            watch();
        }, { root: scrollBox(), rootMargin: '0px 0px 600px 0px' });
        observer.observe(more);
    }

    /** Mark which page links this makes redundant; the rules are in tailwind.css. */
    function markPageLinks() {
        const links = [...document.querySelectorAll('[data-list-pages]')];
        const above = links.filter((nav) => nav.compareDocumentPosition(items) & Node.DOCUMENT_POSITION_FOLLOWING);
        // a list opened on a later page keeps a set: they lead to what is before it
        const first = more.dataset.page === '1';
        links.forEach((nav) => {
            if (!above.includes(nav)) nav.hidden = first || above.length > 0;
            else if (first) nav.dataset.listPages = 'wide';
        });
    }

    /** The row at the top of the screen, and how far from it. */
    function place() {
        const rows = rowsOf(items);
        const index = rows.findIndex((row) => row.getBoundingClientRect().bottom > 0);
        if (index < 0) return null;
        return { id: rows[index].id, index, top: rows[index].getBoundingClientRect().top };
    }

    function remember() {
        try {
            if (loaded === 0) sessionStorage.removeItem(store);
            else sessionStorage.setItem(store, JSON.stringify({ state: items.dataset.listItems, loaded, place: place() }));
        } catch {
            // private browsing: Back starts at the first page
        }
    }

    async function restore() {
        if (!window.cameBack()) return;
        let saved;
        try {
            saved = JSON.parse(sessionStorage.getItem(store));
        } catch {
            return;
        }
        if (!saved || saved.state !== items.dataset.listItems) return;

        // someone who starts scrolling meanwhile is not moved
        let moved = false;
        const controller = new AbortController();
        ['wheel', 'touchstart', 'keydown'].forEach((type) => {
            window.addEventListener(type, () => { moved = true; }, { passive: true, signal: controller.signal });
        });

        const pages = Math.min(saved.loaded, MAX_RESTORED_PAGES);
        while (!moved && !signal.aborted && loaded < pages && (await load()));
        if (signal.aborted) return;

        const row = document.getElementById(saved.place?.id || '') ?? rowsOf(items)[saved.place?.index];
        if (!moved && row) {
            // cards off screen have a guessed height until drawn, so settle in a few steps
            for (let step = 0; step < 4; step += 1) {
                (scrollBox() ?? window).scrollBy({ top: row.getBoundingClientRect().top - saved.place.top, behavior: 'instant' });
                await new Promise((done) => requestAnimationFrame(done));
            }
        }
        controller.abort();
    }

    button.addEventListener('click', async () => {
        if (button.dataset.reload) {
            location.reload();
            return;
        }
        if (loading) return;
        autoLeft = AUTO_LOADS;
        await load();
        watch();
    });

    window.addEventListener('pagehide', remember, { signal });
    // the page is about to change without a reload (#2607): this list is still on screen
    signal.addEventListener('abort', () => {
        remember();
        observer?.disconnect();
    });
    // the other box scrolls now
    WIDE.addEventListener('change', watch, { signal });

    render();
    markPageLinks();
    more.hidden = false;
    restore().then(watch);
}

window.everyPage((signal) => {
    const items = document.querySelector('[data-list-items]');
    const more = document.querySelector('[data-list-more]');
    if (items && more) startList(items, more, signal);
});
