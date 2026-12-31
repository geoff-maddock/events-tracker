/**
 * Stand-ins for the two players the site embeds. Each keeps its state inside its own
 * frame, so a frame that is moved, removed or loaded again starts over, as the real ones do.
 */

/** Counts up by a second every tenth of a second while it plays. */
export const soundcloudFrame = `<!doctype html><title>SoundCloud</title><script>
    let position = 0;
    let timer = null;
    const say = (name, data) => parent.postMessage({ stub: true, name, data }, '*');
    addEventListener('message', ({ data }) => {
        if (data.call === 'play' && !timer) {
            timer = setInterval(() => { position += 1000; say('playProgress', { currentPosition: position }); }, 100);
            say('play');
        }
        if (data.call === 'pause') {
            clearInterval(timer);
            timer = null;
            say('pause');
        }
        if (data.call === 'seekTo') position = data.value;
    });
    addEventListener('load', () => say('ready'));
</script>`;

/** The part of SoundCloud's Widget API that resources/assets/js/player/soundcloud.js uses. */
export const SOUNDCLOUD_API = `(() => {
    const Events = { READY: 'ready', PLAY: 'play', PAUSE: 'pause', PLAY_PROGRESS: 'playProgress', FINISH: 'finish', ERROR: 'error' };
    const Widget = (frame) => {
        const heard = {};
        addEventListener('message', ({ data, source }) => {
            if (data?.stub && source === frame.contentWindow) heard[data.name]?.(data.data);
        });
        const send = (call) => (value) => frame.contentWindow.postMessage({ call, value }, '*');
        return {
            bind: (name, listener) => { heard[name] = listener; },
            play: send('play'), pause: send('pause'), seekTo: send('seekTo'), setVolume: send('setVolume'),
            getDuration: (then) => then(3600000),
            getCurrentSound: (then) => then({ title: 'First', permalink_url: 'https://soundcloud.com/browser-act/first', duration: 3600000, user: { username: 'SoundCloud Act' } }),
        };
    };
    Widget.Events = Events;
    window.SC = { Widget };
})();`;

/** Bandcamp's has its own button and tells the page nothing. */
export const bandcampFrame = `<!doctype html><title>Bandcamp</title>
<button onclick="this.textContent = 'Playing'">Play</button>`;
