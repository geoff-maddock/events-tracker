/**
 * Bandcamp's own player: a 42px strip with a play button, or 120px with a position
 * bar and its tracks. The size is part of its address, so changing it starts the
 * player again. It has no API: only its own button starts
 * it, and nothing says when a track ends. A press inside it is all that shows
 * from here, as this window losing focus to the frame.
 *
 * `on` hears: loaded(), pressed().
 */
export function createBandcamp(slot, on) {
    let frame = null;

    window.addEventListener('blur', () => {
        // the frame gets focus after this event
        window.setTimeout(() => { if (frame && document.activeElement === frame) on.pressed(); });
    });

    /** The same release at the bar's size and colours, whatever size the address was for. */
    function sized(src, large) {
        const release = src.match(/(album|track)=\d+/g) ?? [];
        if (!release.length) return src;
        const dark = document.documentElement.classList.contains('dark');
        const colours = dark ? 'bgcol=000000/linkcol=ffffff' : 'bgcol=ffffff/linkcol=18181b';
        return `https://bandcamp.com/EmbeddedPlayer/${release.join('/')}/size=${large ? 'large/tracklist=false' : 'small'}/${colours}/artwork=none/transparent=true/`;
    }

    return {
        controls: false,

        load(source, { large }) {
            frame = document.createElement('iframe');
            frame.title = 'Bandcamp player';
            frame.allow = 'autoplay; encrypted-media';
            frame.addEventListener('load', () => on.loaded());
            frame.src = sized(source.src, large);
            slot.replaceChildren(frame);
        },
        stop() {
            frame = null;
            slot.replaceChildren();
        },
    };
}
