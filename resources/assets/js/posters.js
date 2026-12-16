/**
 * Event posters: save the poster on the page as a 1080 × 1350 PNG, or share
 * it. The poster is an inline <svg>; to make a picture of it, the photos are
 * inlined as data URLs (an SVG drawn as an image can't load anything), the
 * motion style is taken out so it's the poster at rest, and the result is
 * drawn on a canvas. The photos come from the site (posters.photo), so the
 * canvas can be exported.
 */
const WIDTH = 1080;
const HEIGHT = 1350;

function notifyError(message) {
    window.notify({ title: "Couldn't make the picture", message, level: 'error' });
}

function asDataUrl(blob) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(reader.error);
        reader.readAsDataURL(blob);
    });
}

async function inlinePhotos(svg) {
    const images = [...svg.querySelectorAll('image')];
    await Promise.all(
        images.map(async (image) => {
            const href = image.getAttribute('href');
            if (!href || href.startsWith('data:')) return;
            const response = await fetch(href, { credentials: 'same-origin' });
            if (!response.ok) {
                // a missing photo leaves its frame empty rather than spoiling the picture
                image.remove();
                return;
            }
            image.setAttribute('href', await asDataUrl(await response.blob()));
        }),
    );
}

function loadImage(url) {
    return new Promise((resolve, reject) => {
        const image = new Image();
        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error('The poster could not be drawn.'));
        image.src = url;
    });
}

async function posterBlob(svg) {
    const copy = svg.cloneNode(true);
    copy.querySelectorAll('[data-poster-motion]').forEach((style) => style.remove());
    copy.setAttribute('width', String(WIDTH));
    copy.setAttribute('height', String(HEIGHT));
    copy.removeAttribute('class');
    await inlinePhotos(copy);

    const markup = new XMLSerializer().serializeToString(copy);
    const url = URL.createObjectURL(new Blob([markup], { type: 'image/svg+xml' }));
    try {
        const image = await loadImage(url);
        const canvas = document.createElement('canvas');
        canvas.width = WIDTH;
        canvas.height = HEIGHT;
        canvas.getContext('2d').drawImage(image, 0, 0, WIDTH, HEIGHT);

        return await new Promise((resolve, reject) => {
            canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The picture could not be saved.'))), 'image/png');
        });
    } finally {
        URL.revokeObjectURL(url);
    }
}

function download(blob, filename) {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function copyLink(url) {
    try {
        await navigator.clipboard.writeText(url);
        window.notify({ title: 'Link copied', message: url, level: 'success' });
    } catch {
        window.notify({ title: 'Copy this link', message: url, level: 'info', persistent: true });
    }
}

async function withBusy(button, work) {
    if (button.disabled) return;
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
        await work();
    } finally {
        button.disabled = false;
        button.removeAttribute('aria-busy');
    }
}

function setUp(frame) {
    const svg = frame.querySelector('svg');
    const filename = frame.dataset.filename || 'arcane-city-poster.png';
    const title = frame.dataset.shareTitle || document.title;
    const url = frame.dataset.shareUrl || window.location.href;
    const save = document.querySelector('[data-poster-save]');
    const share = document.querySelector('[data-poster-share]');

    save?.addEventListener('click', () =>
        withBusy(save, async () => {
            try {
                download(await posterBlob(svg), filename);
            } catch (error) {
                notifyError(error.message);
            }
        }),
    );

    share?.addEventListener('click', () =>
        withBusy(share, async () => {
            try {
                const file = new File([await posterBlob(svg)], filename, { type: 'image/png' });
                if (navigator.canShare?.({ files: [file] })) {
                    await navigator.share({ files: [file], title, url });
                    return;
                }
                if (navigator.share) {
                    await navigator.share({ title, url });
                    return;
                }
                await copyLink(url);
            } catch (error) {
                // closing the share sheet is not a failure
                if (error.name === 'AbortError') return;
                if (error.name === 'NotAllowedError') {
                    await copyLink(url);
                    return;
                }
                notifyError(error.message);
            }
        }),
    );
}

/** A photo that won't load leaves its frame empty, not a broken-image icon. */
function dropBrokenPhotos(svg) {
    svg.querySelectorAll('image').forEach((image) => {
        const probe = new Image();
        probe.onerror = () => image.remove();
        probe.src = image.getAttribute('href');
    });
}

const frame = document.querySelector('[data-poster]');
if (frame && frame.querySelector('svg')) {
    dropBrokenPhotos(frame.querySelector('svg'));
    setUp(frame);
}
