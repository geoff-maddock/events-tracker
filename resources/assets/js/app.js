/**
 * The site's JavaScript entry point (built by Vite). bootstrap.js sets up
 * axios, SweetAlert and the confirm modal; filter-panel.js is the list pages'
 * "Show Filters" toggle; dialog-focus.js keeps keyboard focus inside an open modal;
 * form-errors.js takes focus to the error summary of a failed form; toast.js is
 * window.notify(), the corner messages that flash() and failed requests use;
 * share.js is the Share button of the event, series and entity pages; card-media.js
 * is the cards' missing-photo fallback and the list/grid switch; list-toolbar.js is
 * the order select of the bar above a list; infinite-list.js loads a list's next page on
 * scroll; outreach.js is the admin send helper's copy-and-open buttons;
 * count.js counts page views and ticket clicks;
 * page-visits.js changes pages without a full reload, where the layout allows it.
 */

import './bootstrap';
import './filter-panel';
import './dialog-focus';
import './form-errors';
import './toast';
import './share';
import './card-media';
import './list-toolbar';
import './infinite-list';
import './outreach';
import './count';

// Note: Alpine.js is loaded via CDN in the layout file
// SweetAlert2 (window.Swal) is loaded on demand by bootstrap.js (#2302)

/**
 * Heavy libraries are split into their own chunks and loaded only on the pages
 * that use them (#2175). window.loadLibrary(name) resolves with the library and
 * also sets it as the window global the inline page scripts expect.
 */
const libraries = {
    // chart.js: activity/event graphs and entity stats
    Chart: () => import('chart.js/auto').then((m) => m.default),
    // dropzone: photo upload forms; each page creates its own instance
    Dropzone: () => import('dropzone').then((m) => {
        m.Dropzone.autoDiscover = false;
        return m.Dropzone;
    }),
};
const loading = {};

window.loadLibrary = (name) => {
    loading[name] ??= libraries[name]().then((lib) => (window[name] = lib));
    return loading[name];
};

// start fetching Dropzone as soon as a page has an upload form
window.everyPage(() => {
    if (document.querySelector('form.dropzone')) {
        window.loadLibrary('Dropzone');
    }
});

// the player docked to the bottom of the page (#2607)
if (document.querySelector('meta[name="player"]')) {
    import('./player');
}

// page changes without a full reload, on the pages that allow it (#2607)
if (document.querySelector('meta[name="page-visits"]')) {
    import('./page-visits');
}
