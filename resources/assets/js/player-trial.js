/**
 * Trial of a player that keeps playing across page changes (#2607, phase 0).
 *
 * Turbo Drive replaces <body> on a page change and leaves the rest of the
 * document alone, so the bar is attached to <html>, after <body>. An iframe
 * that is moved in the document reloads, which is why it isn't inside <body>
 * with data-turbo-permanent.
 *
 * The bar records what happens (how often each embed loaded, whether the next
 * track started by itself, what SoundCloud says about a track), so the answer
 * from a phone is a paste rather than a description.
 */
import '@hotwired/turbo';

const TRACKS_WANTED = 3;
// queue items looked up at most in each list, so one with nothing playable doesn't fetch them all
const LOOKUP_LIMIT = 12;
// upcoming shows first, then any artist: a copy of the site can have few upcoming shows
const QUEUES = ['source=upcoming', 'source=entities&sort=popularity_score&direction=desc'];
const START_TIMEOUT_MS = 6000;
// Bandcamp took 30 seconds in Safari once, so a slow load isn't a failed one
const EMBED_TIMEOUT_MS = 45000;
// an album known to work, in Bandcamp's plainest embed address
const SET_ALBUM = 'https://bandcamp.com/EmbeddedPlayer/album=1450821438/size=large/tracklist=false/artwork=small/';
const API_URL = 'https://w.soundcloud.com/player/api.js';

const state = {
    soundcloud: [],
    bandcamp: [],
    index: 0,
    provider: null,
    widget: null,
    duration: 0,
    position: 0,
    playing: false,
    start: null,
    pages: 0,
    loads: { soundcloud: 0, bandcamp: 0 },
    log: [],
};

let bar;
const part = (name) => bar.querySelector(`[data-part="${name}"]`);

function note(message) {
    const time = new Date().toTimeString().slice(0, 8);
    // what the visitor can't see for themselves: was the page hidden or locked at the time
    state.log.push(`${time}${document.hidden ? ' (hidden)' : ''} ${message}`);
    part('log').textContent = state.log.slice(-60).join('\n');
    part('log').scrollTop = part('log').scrollHeight;
}

function status() {
    part('status').textContent = `Page changes: ${state.pages}. Embed loads: SoundCloud ${state.loads.soundcloud}, Bandcamp ${state.loads.bandcamp}.`;
}

function clock(ms) {
    const seconds = Math.floor(ms / 1000);
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
}

async function getJson(url) {
    const response = await fetch(url, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }
    return response.json();
}

// real tracks from the site's own lists, through the player's endpoints (#2366)
async function findTracks({ queueUrl, bandcampUrl }) {
    // Bandcamp comes first and separately: it refuses our server the artist pages most links go to
    try {
        const { links, readable, sources } = await getJson(bandcampUrl);
        state.bandcamp = sources;
        note(`Bandcamp album and track links: ${links} found, ${readable} used${readable ? '' : ', using a set album'}`);
    } catch (error) {
        note(`Bandcamp lookup failed: ${error.message}`);
    }
    part('bandcamp').disabled = !state.bandcamp.length;
    const seen = new Set();
    for (const query of QUEUES) {
        const { items } = await getJson(`${queueUrl}?${query}`);
        note(`${query.split('&')[0]}: ${items.length} artists`);
        await lookUp(items, seen);
    }
    note(`Found ${state.soundcloud.length} SoundCloud and ${state.bandcamp.length} Bandcamp.`);
    ['play', 'next', 'next-new', 'end'].forEach((name) => { part(name).disabled = !state.soundcloud.length; });
}

async function lookUp(items, seen) {
    let lookups = 0;
    for (const item of items) {
        if (!item.providers.includes('soundcloud') || state.soundcloud.length >= TRACKS_WANTED || seen.has(item.sources_url) || lookups >= LOOKUP_LIMIT) {
            continue;
        }
        seen.add(item.sources_url);
        lookups++;
        try {
            const { sources } = await getJson(item.sources_url);
            const source = sources.find((candidate) => candidate.provider === 'soundcloud');
            if (source) {
                state.soundcloud.push({ ...source, artist: item.entity.name });
            } else {
                note(`No SoundCloud track from ${item.entity.name}'s link`);
            }
        } catch (error) {
            note(`Lookup failed for ${item.entity.name}: ${error.message}`);
        }
    }
}

let api = null;
function loadApi() {
    api ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = API_URL;
        script.onload = () => resolve(window.SC);
        script.onerror = () => {
            api = null;
            script.remove();
            reject(new Error('the SoundCloud script did not load'));
        };
        document.head.append(script);
    });
    return api;
}

function makeFrame(provider, src, height) {
    const frame = document.createElement('iframe');
    frame.title = `${provider} player`;
    frame.allow = 'autoplay; encrypted-media';
    frame.height = height;
    frame.src = src;
    const from = performance.now();
    frame.addEventListener('load', () => {
        state.loads[provider]++;
        note(`${provider} embed loaded (${state.loads[provider]}) in ${((performance.now() - from) / 1000).toFixed(1)} s`);
        status();
    });
    part('frame').replaceChildren(frame);
    state.provider = provider;
    // nothing out here can start Bandcamp, so don't offer a Play that would swap it for SoundCloud
    const bandcamp = provider === 'bandcamp';
    part('hint').hidden = !bandcamp;
    part('play').textContent = bandcamp ? 'Back to SoundCloud' : 'Play / pause';
    ['next', 'next-new', 'end'].forEach((name) => { part(name).disabled = bandcamp || !state.soundcloud.length; });
    return frame;
}

// one embed on trial: how long it took to load, or that it didn't
function tryEmbed(name, src, parent, plain) {
    return new Promise((resolve) => {
        const frame = document.createElement('iframe');
        const from = performance.now();
        const finish = (result) => {
            window.clearTimeout(timer);
            note(`Check: ${name}: ${result}`);
            frame.remove();
            resolve();
        };
        const timer = window.setTimeout(() => finish('did NOT load'), EMBED_TIMEOUT_MS);
        frame.title = `Bandcamp check: ${name}`;
        frame.height = '120';
        frame.style.width = '100%';
        if (!plain) {
            frame.allow = 'autoplay; encrypted-media';
        }
        frame.addEventListener('load', () => finish(`loaded in ${Math.round(performance.now() - from)} ms`));
        frame.src = src;
        parent.append(frame);
    });
}

// did it start by itself? A phone may refuse a start that no tap asked for
function expectStart(how) {
    window.clearTimeout(state.start?.timer);
    const start = { how, ready: false, from: null };
    start.timer = window.setTimeout(() => {
        state.start = null;
        note(`NOT started: ${how}. Press play inside SoundCloud's own player`);
    }, START_TIMEOUT_MS);
    state.start = start;
}

// SoundCloud can say "play" for the old track while the new one loads, so a start
// only counts once the new track is ready and its position moves
function checkStarted(position) {
    const start = state.start;
    if (!start?.ready) {
        return;
    }
    if (start.from === null || position < start.from) {
        start.from = position;
    } else if (position > start.from) {
        window.clearTimeout(start.timer);
        state.start = null;
        note(`Playing: ${start.how}`);
    }
}

function trackReady(widget) {
    if (state.start) {
        state.start.ready = true;
    }
    describeSound(widget);
}

function describeSound(widget) {
    widget.getCurrentSound((sound) => {
        if (!sound) {
            note('SoundCloud gave no current sound');
            return;
        }
        part('title').textContent = `${sound.title} (${state.soundcloud[state.index].artist})`;
        const fields = ['title', 'artwork_url', 'permalink_url', 'purchase_url', 'purchase_title', 'duration'];
        note(`Track fields: ${fields.map((field) => `${field}=${sound[field] ? 'yes' : field in sound ? 'empty' : 'missing'}`).join(', ')}`);
    });
}

async function mountSoundcloud(how) {
    const SC = await loadApi();
    const src = new URL(state.soundcloud[state.index].src);
    src.searchParams.set('auto_play', 'true');
    src.searchParams.set('visual', 'false');
    expectStart(how);
    const widget = SC.Widget(makeFrame('soundcloud', src.toString(), '116'));
    const events = SC.Widget.Events;
    const current = (fn) => (data) => { if (state.widget === widget) { fn(data); } };

    state.widget = widget;
    widget.bind(events.READY, current(() => trackReady(widget)));
    widget.bind(events.PLAY, current(() => {
        state.playing = true;
        widget.getDuration((duration) => { state.duration = duration; });
    }));
    widget.bind(events.PAUSE, current(() => { state.playing = false; }));
    widget.bind(events.PLAY_PROGRESS, current((data) => {
        state.position = data.currentPosition;
        checkStarted(state.position);
        part('time').textContent = `${clock(state.position)} / ${clock(state.duration)}`;
        if (state.duration && document.activeElement !== part('seek')) {
            part('seek').value = String(Math.round((state.position / state.duration) * 1000));
        }
    }));
    widget.bind(events.FINISH, current(() => {
        note('Track ended');
        next('next track by itself, same embed');
    }));
    widget.bind(events.ERROR, current(() => note('SoundCloud reported an error')));
}

// the next track in the embed that is already playing
function next(how) {
    state.index = (state.index + 1) % state.soundcloud.length;
    const widget = state.widget;
    expectStart(how);
    widget.load(new URL(state.soundcloud[state.index].src).searchParams.get('url'), {
        auto_play: true,
        callback: () => trackReady(widget),
    });
}

function report() {
    return [
        `Player trial, ${navigator.userAgent}`,
        `Page changes ${state.pages}; loads: SoundCloud ${state.loads.soundcloud}, Bandcamp ${state.loads.bandcamp}`,
        ...state.log,
    ].join('\n');
}

const actions = {
    async play() {
        if (state.provider === 'soundcloud') {
            state.widget.toggle();
            return;
        }
        await mountSoundcloud('first track, after a tap');
    },
    async next() {
        if (state.provider === 'soundcloud') {
            next('next track after a tap, same embed');
        } else {
            await mountSoundcloud('first track, after a tap');
        }
    },
    async 'next-new'() {
        state.index = (state.index + 1) % state.soundcloud.length;
        await mountSoundcloud('next track after a tap, new embed');
    },
    end() {
        if (state.provider === 'soundcloud' && state.duration) {
            note('Jumping to 8 seconds before the end');
            state.widget.seekTo(Math.max(0, state.duration - 8000));
        }
    },
    bandcamp() {
        state.widget = null;
        state.playing = false;
        window.clearTimeout(state.start?.timer);
        state.start = null;
        const source = state.bandcamp[0];
        part('title').textContent = `${source.title ?? 'Bandcamp'} (${source.artist})`;
        note(`Bandcamp pressed: ${source.url}`);
        const loads = state.loads.bandcamp;
        makeFrame('bandcamp', source.src, '120');
        window.setTimeout(() => {
            if (state.loads.bandcamp === loads) {
                note('bandcamp embed did NOT load');
            }
        }, EMBED_TIMEOUT_MS);
    },
    // the bar, the address and the browser each ruled in or out, one at a time
    async check() {
        const page = document.getElementById('trial-page');
        const src = state.bandcamp[0]?.src ?? SET_ALBUM;
        part('check').disabled = true;
        note('Checking Bandcamp: seconds if it is quick, up to four minutes if it is slow');
        try {
            await fetch(SET_ALBUM, { mode: 'no-cors', signal: AbortSignal.timeout(EMBED_TIMEOUT_MS) });
            note('Check: bandcamp.com can be reached');
        } catch (error) {
            note(`Check: bandcamp.com can NOT be reached (${error.name})`);
        }
        await tryEmbed("this site's address, in the bar", src, bar, false);
        await tryEmbed("this site's address, in the page", src, page, true);
        await tryEmbed('plain address, in the bar', SET_ALBUM, bar, false);
        await tryEmbed('plain address, in the page', SET_ALBUM, page, true);
        note('Check finished');
        part('check').disabled = false;
    },
    async copy() {
        part('report').value = report();
        part('report').hidden = false;
        try {
            await navigator.clipboard.writeText(report());
            part('copy').textContent = 'Copied';
        } catch {
            // no clipboard (plain http): the text is on screen, selected
            part('report').select();
        }
    },
};

function build() {
    bar = document.createElement('section');
    bar.id = 'trial-bar';
    bar.setAttribute('aria-label', 'Player');
    bar.innerHTML = `
        <strong data-part="title">Finding tracks…</strong>
        <div data-part="hint" hidden>Press the play button inside Bandcamp's player below.</div>
        <div data-part="frame"></div>
        <div class="row">
            <button type="button" data-part="play" disabled>Play / pause</button>
            <button type="button" data-part="next" disabled>Next</button>
            <button type="button" data-part="next-new" disabled>Next, new embed</button>
            <button type="button" data-part="end" disabled>Jump to the end</button>
            <button type="button" data-part="bandcamp" disabled>Bandcamp</button>
            <button type="button" data-part="check">Check Bandcamp</button>
            <button type="button" data-part="copy">Copy results</button>
        </div>
        <div class="row">
            <input type="range" data-part="seek" min="0" max="1000" value="0" aria-label="Position">
            <span data-part="time">0:00 / 0:00</span>
        </div>
        <div data-part="status" role="status"></div>
        <textarea data-part="report" rows="4" style="width:100%" readonly hidden aria-label="Results"></textarea>
        <details><summary>Log</summary><pre data-part="log"></pre></details>`;
    document.documentElement.append(bar);

    Object.entries(actions).forEach(([name, run]) => {
        part(name).addEventListener('click', async () => {
            try {
                await run();
            } catch (error) {
                note(`${name} failed: ${error.message}`);
            }
        });
    });
    part('seek').addEventListener('change', () => {
        if (state.widget && state.duration) {
            state.widget.seekTo((Number(part('seek').value) / 1000) * state.duration);
        }
        part('seek').blur();
    });
}

build();
status();
document.addEventListener('visibilitychange', () => note(document.hidden ? 'Page hidden or locked' : 'Page back'));

// fires on the first page too, which isn't a change
let first = true;
document.addEventListener('turbo:load', () => {
    if (first) {
        first = false;
        return;
    }
    state.pages++;
    note(`Now on page ${document.getElementById('trial-page')?.dataset.page ?? '?'}${state.playing ? `, SoundCloud at ${clock(state.position)}` : ''}`);
    status();
});

findTracks(document.getElementById('trial-page').dataset)
    .then(() => { part('title').textContent = 'Ready'; })
    .catch((error) => {
        part('title').textContent = 'No tracks could be loaded';
        note(`Queue failed: ${error.message}`);
    });
