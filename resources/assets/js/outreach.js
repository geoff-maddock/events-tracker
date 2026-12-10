/**
 * The outreach send helper. An element with data-outreach-copy="text" copies
 * the text and says so. When it is a link (Instagram's direct message page,
 * target="_blank"), the browser opens it as usual: the copy starts inside the
 * click, before the new tab takes focus, and the toast follows. A select with
 * data-outreach-autosubmit reloads its form when it changes.
 *
 * The log's status form (data-outreach-status, the message's current status)
 * asks before a message becomes "declined": a decline hides the page and opts
 * an email address out, which can't be undone from the site. It sets the form's
 * data-confirm, from data-outreach-decline-confirm, just before the submit
 * reaches the one data-confirm handler (bootstrap.js), so that handler asks.
 */
document.addEventListener('click', (event) => {
    const el = event.target.closest('[data-outreach-copy]');
    if (!el) return;
    const isLink = el.hasAttribute('href');
    if (!isLink) event.preventDefault();

    let copying;
    try {
        // no await before this: the clipboard needs the click and the page's focus
        copying = navigator.clipboard.writeText(el.dataset.outreachCopy);
    } catch (error) {
        copying = Promise.reject(error);
    }

    copying.then(
        () => window.notify({
            title: 'Message copied',
            message: isLink ? 'Paste it into the conversation that opened.' : 'Paste it into your message.',
            level: 'success',
        }),
        // no clipboard access (an http page, a denied permission)
        () => window.notify({
            title: 'Could not copy',
            message: 'Copy the message from the box on this page by hand.',
            level: 'error',
        }),
    );
});

document.addEventListener('change', (event) => {
    const select = event.target.closest('select[data-outreach-autosubmit]');
    if (select && select.form) select.form.requestSubmit();
});

// on window in the capture phase: before bootstrap.js's handler on document
window.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-outreach-status')) return;
    const select = form.elements.namedItem('status');
    const declining = select instanceof HTMLSelectElement
        && select.value === 'declined'
        && form.dataset.outreachStatus !== 'declined';
    if (declining) {
        form.setAttribute('data-confirm', form.dataset.outreachDeclineConfirm || '');
    } else {
        form.removeAttribute('data-confirm');
    }
}, true);
