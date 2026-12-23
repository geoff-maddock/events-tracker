/**
 * SoundCloud, played by its own widget and driven from the bar through the
 * Widget API. One widget serves every track: a phone may refuse to start sound
 * in a frame that nobody has tapped, and allows it in one already playing.
 *
 * `on` hears: ready(sound), progress(position, duration), playing(boolean),
 * ended(), refused() when the browser wouldn't start it unasked, failed().
 */
const API_URL = 'https://w.soundcloud.com/player/api.js';
const READY_TIMEOUT = 30000;
// ready, told to play, and still silent: the browser wants a press in the widget itself
const START_TIMEOUT = 5000;

let api = null;
function loadApi() {
    api ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = API_URL;
        script.onload = () => resolve(window.SC);
        script.onerror = () => {
            api = null;
            script.remove();
            reject(new Error('SoundCloud could not be reached'));
        };
        document.head.append(script);
    });
    return api;
}

export function createSoundcloud(slot, on) {
    let widget = null;
    // each load has a number, so what is said about the last track isn't taken for this one
    let load = 0;
    let live = false;
    // the frame has loaded once, and can be told what to do
    let framed = false;
    let wanted = false;
    let startAt = 0;
    let duration = 0;
    let volume = 100;
    let timer = null;

    const waitFor = (ms, then) => {
        window.clearTimeout(timer);
        timer = window.setTimeout(then, ms);
    };

    function expectSound() {
        waitFor(START_TIMEOUT, () => { if (live && wanted) on.refused(); });
    }

    function describe(token) {
        widget.getDuration((value) => { if (token === load) duration = value; });
        widget.getCurrentSound((sound) => { if (token === load && sound) on.ready(sound); });
    }

    function ready(token) {
        if (token !== load) return;
        live = true;
        widget.setVolume(volume);
        describe(token);
        if (wanted) {
            expectSound();
            widget.play();
        } else {
            // paused before it was ready, and it would start by itself
            window.clearTimeout(timer);
            widget.pause();
        }
    }

    function listen(SC) {
        const own = widget;
        const { READY, PLAY, PAUSE, PLAY_PROGRESS, FINISH, ERROR } = SC.Widget.Events;
        widget.bind(READY, () => {
            if (own !== widget) return;
            framed = true;
            ready(load);
        });
        widget.bind(PLAY, () => {
            if (live) {
                on.playing(true);
                // SoundCloud's own player can move on within a profile or a set
                describe(load);
            } else if (!wanted) {
                // stopped while it was still loading
                widget.pause();
            }
        });
        widget.bind(PAUSE, () => { if (live) on.playing(false); });
        widget.bind(PLAY_PROGRESS, (event) => {
            if (!live) return;
            window.clearTimeout(timer);
            if (startAt) {
                widget.seekTo(startAt);
                startAt = 0;
                return;
            }
            on.progress(event.currentPosition, duration);
        });
        widget.bind(FINISH, () => {
            if (!live) return;
            live = false;
            // a profile's widget would go on to that artist's next track by itself
            widget.pause();
            on.ended();
        });
        widget.bind(ERROR, () => {
            if (own !== widget) return;
            window.clearTimeout(timer);
            live = false;
            on.failed();
        });
    }

    return {
        controls: true,

        async load(source, { play, position = 0 }) {
            const token = ++load;
            live = false;
            wanted = play;
            startAt = position;
            duration = 0;
            waitFor(READY_TIMEOUT, () => { if (token === load) on.failed(); });

            const src = new URL(source.src);
            if (widget && framed) {
                widget.load(src.searchParams.get('url'), { auto_play: play, visual: false, callback: () => ready(token) });
                return;
            }

            let SC;
            try {
                SC = await loadApi();
            } catch {
                if (token === load) on.failed();
                return;
            }
            // moved on to something else while the script loaded
            if (token !== load) return;

            const options = { auto_play: play, visual: false, show_comments: false, hide_related: true, show_teaser: false };
            Object.entries(options).forEach(([name, value]) => src.searchParams.set(name, String(value)));
            const frame = document.createElement('iframe');
            frame.title = 'SoundCloud player';
            frame.allow = 'autoplay; encrypted-media';
            frame.src = src.toString();
            slot.replaceChildren(frame);
            framed = false;
            widget = SC.Widget(frame);
            listen(SC);
        },
        play() {
            wanted = true;
            if (!live) return;
            expectSound();
            widget.play();
        },
        pause() {
            wanted = false;
            window.clearTimeout(timer);
            widget?.pause();
        },
        seek(position) {
            widget?.seekTo(position);
        },
        setVolume(value) {
            volume = value;
            widget?.setVolume(value);
        },
        // the frame stays for the next SoundCloud track
        stop() {
            load += 1;
            live = false;
            wanted = false;
            window.clearTimeout(timer);
            widget?.pause();
        },
    };
}
