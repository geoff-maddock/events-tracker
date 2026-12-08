/**
 * Cards (#2512).
 *
 * A card photo that fails to load ([data-card-image]) gives way to the card's
 * icon, instead of the browser's broken-image mark over a box, and its link
 * goes to the page instead of a lightbox with nothing in it.
 *
 * [data-card-view-set="list|grid|posters"] buttons (the list toolbar) switch
 * every card on the site between compact rows, the grid and posters (#2533).
 * The choice is kept in this browser; until one is made, phones get rows and
 * wider screens the grid (the layout's head script sets html[data-card-view]
 * before the page draws). Only event cards have a posters view, so a switch
 * without that button shows the grid as chosen.
 */
function showFallback(image) {
    const frame = image.closest('.card-media-tw');
    if (!frame || frame.classList.contains('is-missing')) return;
    frame.classList.add('is-missing');

    const link = image.closest('a');
    if (link?.dataset.fallbackHref) {
        link.href = link.dataset.fallbackHref;
        link.removeAttribute('data-lightbox');
        link.removeAttribute('data-title');
    }
}

// error events don't bubble, so listen on the way down
document.addEventListener('error', (event) => {
    if (event.target instanceof HTMLImageElement && event.target.matches('[data-card-image]')) {
        showFallback(event.target);
    }
}, true);

function syncButtons() {
    const view = document.documentElement.dataset.cardView;
    document.querySelectorAll('.card-view-switch-tw').forEach((group) => {
        const offered = group.querySelector(`[data-card-view-set="${view}"]`) ? view : 'grid';
        group.querySelectorAll('[data-card-view-set]').forEach((button) => {
            button.setAttribute('aria-pressed', button.dataset.cardViewSet === offered ? 'true' : 'false');
        });
    });
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-card-view-set]');
    if (!button) return;

    const view = button.dataset.cardViewSet;
    document.documentElement.dataset.cardView = view;
    try {
        localStorage.setItem('card-view', view);
    } catch {
        // private browsing: the choice lasts for this page
    }
    syncButtons();
    // the grid shows each card's player, which the rows never asked for (custom.js)
    if (view === 'grid') window.App?.loadEmbeds?.();
});

document.addEventListener('DOMContentLoaded', () => {
    // images that failed before this script was listening
    document.querySelectorAll('img[data-card-image]').forEach((image) => {
        if (image.complete && image.naturalWidth === 0) showFallback(image);
    });
    syncButtons();
});
