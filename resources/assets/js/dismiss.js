/**
 * A block the visitor can close for good in this browser (#2511):
 *
 *     <div data-dismissible="home-pitch"> … <button data-dismiss="home-pitch">×</button></div>
 *
 * The block's own inline script hides it again on the next visit, before the
 * first paint; this only handles the click.
 */
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-dismiss]');
    if (!button) return;

    const key = button.dataset.dismiss;
    const block = document.querySelector(`[data-dismissible="${CSS.escape(key)}"]`);
    if (block) block.hidden = true;

    try {
        localStorage.setItem(`dismissed:${key}`, '1');
    } catch {
        // storage blocked: it stays closed for this page only
    }
});
