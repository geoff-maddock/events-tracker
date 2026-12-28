/**
 * Counts views of artist and venue pages, and clicks on ticket links (#2584).
 * The page sends them, rather than the server counting each request for an
 * address: most crawlers look like an ordinary browser but don't run this. The
 * CSRF token ties the message to the session that loaded the page.
 */
const send = (url) => {
    // a browser driven by a script says so
    if (navigator.webdriver) return;

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            // on a page left open until its session ended, a plain refusal: without this
            // the visitor's next page would tell them that their session expired
            Accept: 'application/json',
        },
        // delivered even when the page is being left, as it is on a ticket click
        keepalive: true,
    }).catch(() => {}); // nothing the visitor asked for has failed
};

window.everyPage((signal) => {
    const url = document.querySelector('[data-count-view]')?.dataset.countView;
    if (!url) return;

    // a page opened in a background tab, or loaded ahead of time, isn't seen yet
    if (document.visibilityState === 'visible') {
        send(url);
        return;
    }
    const whenSeen = () => {
        if (document.visibilityState !== 'visible') return;
        document.removeEventListener('visibilitychange', whenSeen);
        send(url);
    };
    document.addEventListener('visibilitychange', whenSeen, { signal });
});

const TICKET_LINK = /^\/go\/(evt|ser)-\d+$/;

const countTicketClick = (event) => {
    // auxclick is any other button; the middle one opens the link in a new tab
    if (!event.isTrusted || event.button > 1) return;

    const link = event.target.closest?.('a[href]');
    if (link && link.origin === window.location.origin && TICKET_LINK.test(link.pathname)) {
        send(link.href);
    }
};

// on the way down, so a card that stops its clicks can't hide one
document.addEventListener('click', countTicketClick, true);
document.addEventListener('auxclick', countTicketClick, true);
