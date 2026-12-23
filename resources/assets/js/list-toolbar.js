/**
 * The order select of <x-list-toolbar> (#2513). Each option is a sort field
 * and a direction ("events.start_at|asc"); choosing one fills the form's sort
 * and direction inputs, which is what the list pages read, and submits.
 */
document.addEventListener('change', (event) => {
    const select = event.target.closest('[data-list-order]');
    if (!select) return;

    const form = select.closest('form');
    const [sort, direction] = select.value.split('|');
    form.elements.sort.value = sort;
    form.elements.direction.value = direction;
    // not submit(), which goes past the page changes without a reload (#2607)
    form.requestSubmit();
});
