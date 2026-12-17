/**
 * Event posters: save the poster on the page as a 1080 × 1350 PNG or as a
 * video of its animation, or share it. The poster is an inline <svg>; to make a picture of it, the photos are
 * inlined as data URLs (an SVG drawn as an image can't load anything), the
 * motion style is taken out so it's the poster at rest, and the result is
 * drawn on a canvas. The photos come from the site (posters.photo), so the
 * canvas can be exported.
 */
const WIDTH = 1080;
const HEIGHT = 1350;
const FPS = 30;
/** The video: the poster coming in and holding, before the loop sends it out again. */
const VIDEO_SECONDS = 9;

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

/** A copy of the poster that can be drawn as an image: still, full size, its photos inlined. */
async function drawableCopy(svg) {
    const copy = svg.cloneNode(true);
    copy.querySelectorAll('[data-poster-motion]').forEach((style) => style.remove());
    copy.setAttribute('width', String(WIDTH));
    copy.setAttribute('height', String(HEIGHT));
    copy.removeAttribute('class');
    await inlinePhotos(copy);

    return copy;
}

async function drawSvg(ctx, svg) {
    const markup = new XMLSerializer().serializeToString(svg);
    const url = URL.createObjectURL(new Blob([markup], { type: 'image/svg+xml' }));
    try {
        const image = await loadImage(url);
        ctx.clearRect(0, 0, WIDTH, HEIGHT);
        ctx.drawImage(image, 0, 0, WIDTH, HEIGHT);
    } finally {
        URL.revokeObjectURL(url);
    }
}

async function posterBlob(svg) {
    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = HEIGHT;
    await drawSvg(canvas.getContext('2d'), await drawableCopy(svg));

    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The picture could not be saved.'))), 'image/png');
    });
}

// ------------------------------------------------------------------ video

/** The best container this browser can record: MP4 where it can, since Instagram takes nothing else. */
function videoType() {
    if (typeof MediaRecorder === 'undefined') return null;
    const types = [
        ['video/mp4;codecs=avc1.640028', 'mp4'],
        ['video/mp4;codecs=avc1.4d0028', 'mp4'],
        ['video/mp4', 'mp4'],
        ['video/webm;codecs=vp9', 'webm'],
        ['video/webm;codecs=vp8', 'webm'],
        ['video/webm', 'webm'],
    ];
    const found = types.find(([mime]) => MediaRecorder.isTypeSupported(mime));
    return found ? { mime: found[0], ext: found[1] } : null;
}

const canRecordVideo = () => typeof HTMLCanvasElement !== 'undefined' && 'captureStream' in HTMLCanvasElement.prototype && videoType() !== null;

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

/**
 * Record the poster's animation as a video. A frame of an SVG takes longer to
 * draw than a frame lasts, so it isn't recorded live: the animations are
 * paused and stepped through, and the recorder runs only while each finished
 * frame is on the canvas, for one frame's time. The video plays at the right
 * speed however slow the drawing was.
 *
 * Each frame, every moving part of a still copy gets the transform and
 * opacity its animation has at that moment.
 *
 * @param {SVGSVGElement} svg the poster on the page
 * @param {HTMLElement} frame where the canvas goes while recording: a canvas off the page isn't repainted
 * @param {(done: number) => void} onProgress 0 to 1
 * @returns {Promise<{blob: Blob, ext: string}>}
 */
async function posterVideo(svg, frame, onProgress) {
    const type = videoType();
    const animations = document.getAnimations().filter((animation) => svg.contains(animation.effect?.target ?? null));
    if (animations.length === 0) {
        throw new Error('This browser is set to reduce motion, so the poster has no animation to record. Save the image instead.');
    }
    const moving = [...new Set(animations.map((animation) => animation.effect.target))];
    moving.forEach((element, i) => element.setAttribute('data-poster-part', String(i)));
    const copy = await drawableCopy(svg);
    const parts = moving.map((_, i) => copy.querySelector(`[data-poster-part="${i}"]`));

    const canvas = document.createElement('canvas');
    canvas.width = WIDTH;
    canvas.height = HEIGHT;
    canvas.className = 'absolute inset-0 h-full w-full';
    canvas.setAttribute('aria-hidden', 'true');
    frame.append(canvas);
    const ctx = canvas.getContext('2d');
    const stream = canvas.captureStream(0);
    const [track] = stream.getVideoTracks();
    const recorder = new MediaRecorder(stream, { mimeType: type.mime, videoBitsPerSecond: 8_000_000 });
    const chunks = [];
    recorder.ondataavailable = (event) => {
        if (event.data.size) chunks.push(event.data);
    };
    const stopped = new Promise((resolve, reject) => {
        recorder.onstop = resolve;
        recorder.onerror = (event) => reject(event.error ?? new Error('The recorder failed.'));
    });

    animations.forEach((animation) => animation.pause());
    const total = VIDEO_SECONDS * 1000;
    // how much video has been recorded: each frame shows the animation at that
    // moment, so the video keeps the animation's speed even when a timer runs late
    let recorded = 0;
    try {
        while (recorded < total) {
            animations.forEach((animation) => {
                animation.currentTime = recorded;
            });
            moving.forEach((element, i) => {
                const style = getComputedStyle(element);
                parts[i]?.setAttribute(
                    'style',
                    `transform-box: fill-box; transform-origin: ${style.transformOrigin}; transform: ${style.transform}; opacity: ${style.opacity}; stroke-dashoffset: ${style.strokeDashoffset}`,
                );
            });
            await drawSvg(ctx, copy);

            if (recorder.state === 'inactive') recorder.start();
            else recorder.resume();
            const resumed = performance.now();
            track.requestFrame?.();
            await sleep(1000 / FPS);
            recorder.pause();
            recorded += performance.now() - resumed;
            onProgress(Math.min(1, recorded / total));
        }
        recorder.resume();
        await sleep(100);
        recorder.stop();
        await stopped;

        return { blob: new Blob(chunks, { type: type.mime.split(';')[0] }), ext: type.ext };
    } finally {
        if (recorder.state !== 'inactive') recorder.stop();
        track.stop();
        canvas.remove();
        moving.forEach((element) => element.removeAttribute('data-poster-part'));
        animations.forEach((animation) => animation.play());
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
    const video = document.querySelector('[data-poster-video]');
    const videoLabel = video?.querySelector('[data-poster-video-label]');

    if (video && canRecordVideo()) {
        video.hidden = false;
        video.addEventListener('click', () =>
            withBusy(video, async () => {
                try {
                    const { blob, ext } = await posterVideo(svg, frame, (done) => {
                        if (videoLabel) videoLabel.textContent = `Making video ${Math.round(done * 100)}%`;
                    });
                    download(blob, filename.replace(/\.png$/, `.${ext}`));
                    if (ext !== 'mp4') {
                        window.notify({ title: 'Saved as WebM', message: 'This browser can only record WebM. Instagram needs MP4: Chrome, Edge and Safari save MP4.', level: 'warning' });
                    }
                } catch (error) {
                    notifyError(error.message);
                } finally {
                    if (videoLabel) videoLabel.textContent = 'Save video';
                }
            }),
        );
    }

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
