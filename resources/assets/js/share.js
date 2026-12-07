/**
 * Share buttons (#2510): <button data-share="Title" data-share-url="https://…">
 * opens the device's share sheet where there is one (phones, mostly), and
 * otherwise copies the link and says so. Without data-share-url it shares the
 * page's own address.
 */
async function copyLink(url) {
    try {
        await navigator.clipboard.writeText(url);
        window.notify({ title: 'Link copied', message: url, level: 'success' });
    } catch {
        // no clipboard access (an http page, a denied permission): show the link to copy by hand
        window.notify({ title: 'Copy this link', message: url, level: 'info', persistent: true });
    }
}

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-share]');
    if (!button) return;
    event.preventDefault();

    const url = button.dataset.shareUrl || window.location.href;
    const title = button.dataset.share || document.title;

    if (navigator.share) {
        try {
            await navigator.share({ title, url });
        } catch (error) {
            // closing the share sheet is not a failure
            if (error.name !== 'AbortError') await copyLink(url);
        }
        return;
    }
    await copyLink(url);
});
