/**
 * The outreach send helper. <button data-outreach-copy="text"> copies the text
 * and says so; with data-outreach-open="https://…" it then opens that address
 * in a new tab (Instagram's direct message page). A select with
 * data-outreach-autosubmit reloads its form when it changes.
 */
document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-outreach-copy]');
    if (!button) return;
    event.preventDefault();

    const url = button.dataset.outreachOpen;

    try {
        // copy before opening: the clipboard needs this page to have focus
        await navigator.clipboard.writeText(button.dataset.outreachCopy);
    } catch {
        // no clipboard access (an http page, a denied permission): stay here so it can be copied by hand
        window.notify({
            title: 'Could not copy',
            message: 'Copy the message from the box by hand.',
            level: 'error',
        });
        return;
    }

    window.notify({
        title: 'Message copied',
        message: url ? 'Paste it into the conversation that opens.' : 'Paste it into your message.',
        level: 'success',
    });
    if (url) window.open(url, '_blank', 'noopener');
});

document.addEventListener('change', (event) => {
    const select = event.target.closest('select[data-outreach-autosubmit]');
    if (select && select.form) select.form.requestSubmit();
});
