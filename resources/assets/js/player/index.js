/**
 * The audio player (#2607): a bar at the bottom of every page, or a window of
 * its own (/player). It sits in <html>, after <body>, because a page change
 * without a reload replaces <body>, and a frame that is moved or removed stops.
 *
 * Settings come from the player meta tag (partials/player.blade.php), read again
 * each time since the next page may have another visitor signed in or none.
 * soundcloud.js and bandcamp.js do the playing, view.js the drawing, queue.js the
 * lists. Nothing is asked of either provider until something is played.
 *
 * Tabs and the window talk over a BroadcastChannel, so that one plays at a time.
 */
import { createBandcamp } from './bandcamp';
import { describeQuery, entry, getPage, getSources } from './queue';
import { createSoundcloud } from './soundcloud';
import { createView } from './view';

const STORE = 'arcane-player:bar';
const RESUME = 'arcane-player:resume';
const HANDOVER = 'arcane-player:handover';
const WINDOW_NAME = 'arcane-player';
const WINDOW_SHAPE = 'popup,width=460,height=760';
// a made-up list is built again after this long, so it can't go on playing shows that have passed
const LIST_AGE = 60 * 60 * 1000;
// music picks up again after a full page load, but not when the tab is opened again later
const RESUME_AGE = 20 * 1000;
// give up after this many artists in a row with nothing to play, rather than run through the whole list
const MAX_SKIPS = 10;
const NEXT_PAGE_WITHIN = 2;
const STATUS_FOR = 6000;
const RESTART_AFTER = 3000;

const config = () => JSON.parse(document.querySelector('meta[name="player"]').content);
const { mode } = config();
const me = Math.random().toString(36).slice(2);

const state = {
    open: mode === 'window',
    expanded: false,
    // the provider's own full player in the bar, with its position bar, instead of the small one
    large: false,
    // the player's own window is open, and has the music
    away: false,
    query: '',
    name: '',
    items: [],
    index: -1,
    nextOffset: null,
    canUndo: false,
    // which provider's player is loaded, null until something is played
    mounted: null,
    waiting: false,
    // the browser wouldn't start SoundCloud for us: its own player shows until it is pressed
    refused: false,
    playing: false,
    // asked for and not heard yet: being looked up or loading
    starting: false,
    position: 0,
    duration: 0,
    sound: null,
    volume: 100,
    status: '',
};

let undo = null;
let turn = 0;
let skips = 0;
// which way to look for something that plays: back after Previous
let heading = 1;
// did a press ask for this, or are we picking up where the last page left off?
let resuming = false;
let statusTimer = null;
let loadingMore = null;

const channel = 'BroadcastChannel' in window ? new BroadcastChannel(STORE) : null;
const tell = (type, more = {}) => channel?.postMessage({ type, from: me, ...more });

const view = createView(mode, (name, value) => actions[name](Number.isNaN(value) ? undefined : value));
const draw = () => view.render(state);

function say(message, stay = false) {
    window.clearTimeout(statusTimer);
    state.status = message;
    draw();
    if (message && !stay) statusTimer = window.setTimeout(() => say(''), STATUS_FOR);
}

// ---- kept in the browser ---------------------------------------------------

function read(storage, key) {
    try {
        return JSON.parse(storage().getItem(key));
    } catch {
        return null;
    }
}

function write(storage, key, value) {
    try {
        storage().setItem(key, JSON.stringify(value));
    } catch {
        // storage is blocked or full: the player works, it just won't remember
    }
}
const local = () => window.localStorage;
const session = () => window.sessionStorage;

let builtAt = Date.now();
function save() {
    const { open, large, query, index, nextOffset, volume } = state;
    write(local, STORE, {
        open, large, query, index, nextOffset, volume, builtAt,
        user: config().user,
        items: state.items.map(({ entity, event, providers, sources_url, source, added, all }) => ({ entity, event, providers, sources_url, source, added, all })),
    });
}

/** Take up the saved playlist. True when its list is too old and has to be built again. */
function load() {
    const saved = read(local, STORE);
    if (!saved || !Array.isArray(saved.items)) return false;

    const personal = /source=(radar|attending)/.test(saved.query);
    const theirs = personal && saved.user !== config().user;
    const old = Date.now() - saved.builtAt > LIST_AGE;
    const current = saved.items[saved.index];
    // what was playing stays in a list that is too old, or it would stop on the next page
    const kept = theirs || old ? saved.items.filter((item) => item.added || (item === current && !theirs)) : saved.items;
    if (saved.user !== config().user) kept.forEach((item) => { item.entity.followed = false; });

    state.open = mode === 'window' || saved.open;
    state.large = Boolean(saved.large);
    state.volume = saved.volume ?? 100;
    state.query = theirs ? '' : saved.query;
    state.name = state.query ? describeQuery(state.query) : 'Playlist';
    state.items = kept.map((item) => entry(item, { source: item.source, added: item.added, all: item.all }));
    state.index = kept.length ? Math.max(0, kept.indexOf(current)) : -1;
    state.nextOffset = theirs || old ? null : saved.nextOffset;
    if (!old) builtAt = saved.builtAt;
    return old && !theirs && saved.query !== '' && saved.items.some((item) => !item.added);
}

// ---- playing ---------------------------------------------------------------

const current = () => state.items[state.index];

const soundcloud = createSoundcloud(view.part('soundcloud'), {
    ready(sound) {
        state.sound = {
            title: sound.title,
            url: sound.permalink_url,
            uploader: sound.user?.username,
            artwork: sound.artwork_url || sound.user?.avatar_url || null,
            buy: sound.purchase_url || null,
        };
        state.duration = sound.duration ?? state.duration;
        describeToSystem();
        draw();
    },
    progress(position, duration) {
        state.position = position;
        state.duration = duration || state.duration;
        state.playing = true;
        skips = 0;
        state.starting = false;
        if (state.refused) {
            state.refused = false;
            say('');
        }
        draw();
    },
    playing(playing) {
        if (playing) tell('playing');
        state.playing = playing;
        state.starting = false;
        if ('mediaSession' in navigator) navigator.mediaSession.playbackState = playing ? 'playing' : 'paused';
        draw();
    },
    ended() {
        state.playing = false;
        goTo(state.index + 1);
    },
    refused() {
        state.playing = false;
        state.starting = false;
        if (resuming) {
            soundcloud.pause();
            say('Press play to carry on.', true);
            return;
        }
        state.refused = true;
        say('Your browser needs you to press play in SoundCloud’s player once.', true);
    },
    failed() {
        skip(`Couldn’t play ${current()?.entity.name ?? 'that'} from SoundCloud`);
    },
});

const bandcamp = createBandcamp(view.part('bandcamp'), {
    loaded() {
        state.waiting = false;
        draw();
    },
    pressed() {
        state.playing = true;
        tell('playing');
    },
});

function silence() {
    turn += 1;
    soundcloud.stop();
    bandcamp.stop();
    Object.assign(state, { mounted: null, waiting: false, refused: false, playing: false, starting: false, position: 0, duration: 0, sound: null });
}

function skip(why) {
    skips += 1;
    if (skips >= MAX_SKIPS) {
        silence();
        say(`${why}. Stopped after ${MAX_SKIPS} in a row that wouldn’t play.`, true);
        return;
    }
    const next = state.index + heading;
    if (next < 0 || (next >= state.items.length && state.nextOffset === null)) {
        // nothing to skip to: stay on it, with the reason and the link to its page
        silence();
        say(`${why}.`, true);
        return;
    }
    say(`${why}, skipping.`);
    goTo(state.index + heading, { step: heading });
}

/** An artist chosen on their own plays everything they have linked; in a list, their first. */
function setSources(item, sources) {
    item.state = sources.length ? 'ready' : 'unavailable';
    item.source = sources[0] ?? null;
    // a link from an event's description goes by who it credits, once that is known
    if (item.entity.kind === 'link' && item.source?.artist) item.entity.name = item.source.artist;
    const at = state.items.indexOf(item);
    if (!item.all || at < 0) return;
    item.all = false;
    const others = sources.slice(1).map((source) => entry(item, { source, added: item.added, state: 'ready' }));
    state.items.splice(at + 1, 0, ...others);
    if (at < state.index) state.index += others.length;
}

async function lookUp(item) {
    if (item.source) return true;
    item.state = 'loading';
    draw();
    item.lookup ??= getSources(item.sources_url);
    const found = await item.lookup;
    item.lookup = null;
    if (item.source) return true;
    if (found === null) {
        // not kept against the artist: it is tried again next time
        item.state = 'idle';
        return false;
    }
    item.page = found.page;
    setSources(item, found.sources);
    save();
    return found.sources.length > 0;
}

async function goTo(index, { step = 1, position = 0 } = {}) {
    // a page can hold only artists already in the playlist, so there may be more than one to fetch
    while (index >= state.items.length && state.nextOffset !== null) {
        const [mine, offset] = [turn, state.nextOffset];
        await loadMore();
        if (mine !== turn) return;
        if (state.nextOffset === offset) {
            // it didn't load, and the message says so
            silence();
            draw();
            return;
        }
    }
    if (index < 0 || index >= state.items.length) {
        silence();
        say(index < 0 ? 'Start of the playlist.' : 'End of the playlist.');
        return;
    }

    turn += 1;
    heading = step;
    const mine = turn;
    // SoundCloud's frame stays, and is told the next track once that is known
    soundcloud.stop();
    bandcamp.stop();
    const item = state.items[index];
    Object.assign(state, { index, mounted: null, waiting: false, refused: false, playing: false, starting: true, position, duration: 0, sound: null });
    draw();
    save();

    const found = await lookUp(item);
    if (mine !== turn) return;
    if (!found) {
        skip(item.state === 'unavailable' ? `${item.entity.name} can’t be played here` : `Couldn’t look up ${item.entity.name}`);
        return;
    }

    state.mounted = item.source.provider;
    if (state.mounted === 'soundcloud') {
        soundcloud.setVolume(state.volume);
        soundcloud.load(item.source, { play: true, position });
    } else {
        // its own button starts it; there is nothing to say whether it plays
        skips = 0;
        state.starting = false;
        state.waiting = true;
        bandcamp.load(item.source, { large: state.large });
        tell('playing');
        describeToSystem();
    }
    draw();

    // the item may have been moved while it was looked up
    if (state.index >= state.items.length - NEXT_PAGE_WITHIN) loadMore();
    const following = state.items[state.index + 1];
    if (following && !following.source && following.state !== 'unavailable') lookUp(following).then(draw);
}

function describeToSystem() {
    if (!('mediaSession' in navigator) || !window.MediaMetadata) return;
    const item = current();
    const artwork = state.sound?.artwork ?? item.source.artwork;
    navigator.mediaSession.metadata = new window.MediaMetadata({
        title: state.sound?.title ?? item.source.title ?? item.entity.name,
        artist: item.entity.name,
        album: item.event?.name ?? '',
        artwork: artwork ? [{ src: artwork }] : [],
    });
}

// ---- the playlist ----------------------------------------------------------

function explain(error) {
    if (error.status === 401) return 'Sign in to play that list.';
    return error.status === 404 ? 'That list could not be found.' : 'Couldn’t load the list. Try again in a moment.';
}

function keepForUndo() {
    if (!state.items.length) return;
    const { items, index, query, name, nextOffset } = state;
    undo = { list: { items: [...items], index, query, name, nextOffset }, builtAt };
    state.canUndo = true;
}

// only the last list asked for is played
let request = 0;
async function replace(query, { play = true, rebuild = false } = {}) {
    request += 1;
    const mine = request;
    say('Finding music…', true);
    let page;
    try {
        page = await getPage(config().queueUrl, query);
    } catch (error) {
        if (mine === request) say(explain(error));
        return;
    }
    if (mine !== request) return;
    if (!page.items.length) {
        say('Nothing in that list has music to play.');
        return;
    }

    const all = new URLSearchParams(query).get('source') === 'entity';
    const byHand = rebuild ? state.items : [];
    if (!rebuild) {
        keepForUndo();
        silence();
    }
    builtAt = Date.now();
    const fresh = page.items.filter((item) => !byHand.some((own) => own.entity.id === item.entity.id));
    Object.assign(state, { query, name: describeQuery(query), nextOffset: page.next, items: [...byHand, ...fresh.map((item) => entry(item, { all }))] });
    if (!rebuild || state.index < 0) state.index = 0;
    say('');
    save();
    if (play) goTo(0);
}

function loadMore() {
    if (state.nextOffset === null) return Promise.resolve();
    const { query } = state;
    loadingMore ??= getPage(config().queueUrl, query, state.nextOffset)
        .then((page) => {
            // another list took its place meanwhile
            if (query !== state.query) return;
            const known = new Set(state.items.map((item) => item.entity.id));
            state.items.push(...page.items.filter((item) => !known.has(item.entity.id)).map((item) => entry(item)));
            state.nextOffset = page.next;
            save();
        })
        .catch((error) => say(explain(error)))
        .finally(() => {
            loadingMore = null;
            draw();
        });
    return loadingMore;
}

/**
 * Play an event, a series or an artist now: all of it goes to the top of the
 * playlist, and what was there follows. What is already in the playlist moves up.
 */
async function playNow(query) {
    request += 1;
    const mine = request;
    const all = new URLSearchParams(query).get('source') === 'entity';
    const found = [];
    say('Finding music…', true);
    try {
        for (let offset = 0; offset !== null;) {
            const page = await getPage(config().queueUrl, query, offset);
            found.push(...page.items);
            offset = page.next;
        }
    } catch (error) {
        if (!found.length) {
            if (mine === request) say(explain(error));
            return;
        }
    }
    // something else was asked for meanwhile
    if (mine !== request) return;
    if (!found.length) {
        say('Nothing there has music to play.');
        return;
    }
    const wanted = new Set(found.map((item) => item.entity.id));
    state.items = [
        ...found.map((item) => entry(item, { added: true, all })),
        ...state.items.filter((item) => !wanted.has(item.entity.id)),
    ];
    if (!state.name) state.name = 'Playlist';
    say('');
    goTo(0);
}

function launch({ mode: how, query }) {
    if (state.away) {
        tell('launch', { how, query });
        say('Playing in the player’s window.');
        return;
    }
    resuming = false;
    skips = 0;
    state.open = true;
    if (how === 'play-now') playNow(query);
    else replace(query);
}

function move(id, by) {
    const from = state.items.findIndex((item) => item.id === id);
    const to = from + by;
    if (to < 0 || to >= state.items.length) return;
    const playing = current();
    const [item] = state.items.splice(from, 1);
    state.items.splice(to, 0, item);
    state.index = state.items.indexOf(playing);
}

// ---- between windows -------------------------------------------------------

let gone = null;
const popOutSource = () => ({ position: state.mounted === 'soundcloud' ? state.position : 0, playing: state.mounted === 'soundcloud' && state.playing, at: Date.now() });

function pickUp(from) {
    if (!from || state.index < 0 || Date.now() - from.at > RESUME_AGE) return;
    state.position = from.position;
    if (from.playing) {
        resuming = true;
        goTo(state.index, { position: from.position });
    }
}

channel?.addEventListener('message', ({ data }) => {
    const dock = mode === 'dock';
    if (data.type === 'playing' && state.starting) {
        silence();
        draw();
    } else if (data.type === 'playing' && state.mounted) {
        // one at a time. Bandcamp can't be paused from here, only taken away
        if (state.mounted === 'soundcloud') soundcloud.pause();
        else silence();
        draw();
    } else if (data.type === 'ping' && !dock) {
        tell('window-open');
    } else if (data.type === 'window-open' && dock) {
        silence();
        state.away = true;
        state.open = true;
        draw();
    } else if (data.type === 'launch' && !dock) {
        launch({ mode: data.how, query: data.query });
    } else if (data.type === 'bring-back' && !dock) {
        actions.return(data.from);
    } else if ((data.type === 'window-closed' || data.type === 'handover') && dock && state.away) {
        window.clearTimeout(gone);
        state.away = false;
        load();
        draw();
        if (data.type === 'handover' && data.to === me) pickUp(read(local, HANDOVER));
    }
});

// another tab changed the playlist: one that isn't playing follows, so that it can't put an old list back
window.addEventListener('storage', (event) => {
    if (event.key !== STORE || mode !== 'dock' || state.away || state.mounted || state.starting) return;
    load();
    undo = null;
    state.canUndo = false;
    draw();
});

// back to a page the browser had kept as it was: the music has been elsewhere since
window.addEventListener('pageshow', (event) => {
    if (!event.persisted || mode !== 'dock') return;
    silence();
    state.away = false;
    load();
    pickUp(read(session, RESUME));
    tell('ping');
    draw();
});

// ---- presses ---------------------------------------------------------------

const byId = (id) => state.items.findIndex((item) => item.id === id);

const actions = {
    toggle() {
        resuming = false;
        skips = 0;
        if (state.starting) {
            silence();
            say('');
        } else if (state.mounted === 'soundcloud') {
            if (state.playing) soundcloud.pause();
            else soundcloud.play();
            say('');
        } else {
            goTo(Math.max(0, state.index), { position: state.position });
        }
    },
    next() {
        resuming = false;
        skips = 0;
        // a keyboard's Next key at the end shouldn't stop the last track
        if (state.index < state.items.length - 1 || state.nextOffset !== null) goTo(state.index + 1);
    },
    previous() {
        resuming = false;
        skips = 0;
        // like any player: back to the start of the track first, then to the one before
        if (state.mounted === 'soundcloud' && (state.position > RESTART_AFTER || state.index === 0)) actions.seek(0);
        else if (state.index > 0) goTo(state.index - 1, { step: -1 });
    },
    pick(id) {
        resuming = false;
        skips = 0;
        goTo(byId(id));
    },
    seek(share) {
        state.position = share * state.duration;
        soundcloud.seek(state.position);
        draw();
    },
    volume(value) {
        state.volume = value;
        soundcloud.setVolume(value);
        save();
    },
    expand() {
        state.expanded = !state.expanded;
        draw();
    },
    size() {
        state.large = !state.large;
        if (state.mounted === 'bandcamp') {
            const { playing } = state;
            Object.assign(state, { waiting: true, playing: false });
            bandcamp.load(current().source, { large: state.large });
            if (playing) say('Press play to start again. Bandcamp’s player can’t change size while it plays.');
        }
        draw();
        save();
    },
    up(id) {
        move(id, -1);
        draw();
        save();
    },
    down(id) {
        move(id, 1);
        draw();
        save();
    },
    remove(id) {
        const index = byId(id);
        const playing = current();
        const wasPlaying = index === state.index && (state.mounted || state.starting);
        state.items.splice(index, 1);
        if (index === state.index) {
            silence();
            state.index = Math.min(index, state.items.length - 1);
            if (wasPlaying && state.items.length) goTo(state.index);
        } else {
            state.index = state.items.indexOf(playing);
        }
        draw();
        save();
    },
    clear() {
        keepForUndo();
        silence();
        Object.assign(state, { items: [], index: -1, nextOffset: null, query: '', name: 'Playlist' });
        draw();
        save();
    },
    shuffle() {
        const playing = current();
        const rest = state.items.filter((item) => item !== playing);
        for (let i = rest.length - 1; i > 0; i -= 1) {
            const j = Math.floor(Math.random() * (i + 1));
            [rest[i], rest[j]] = [rest[j], rest[i]];
        }
        state.items = playing ? [playing, ...rest] : rest;
        state.index = state.items.length ? 0 : -1;
        draw();
        save();
    },
    undo() {
        silence();
        Object.assign(state, undo.list, { canUndo: false });
        builtAt = undo.builtAt;
        undo = null;
        draw();
        save();
    },
    more() {
        loadMore();
    },
    close() {
        silence();
        state.open = false;
        state.expanded = false;
        draw();
        save();
    },
    popout() {
        save();
        write(local, HANDOVER, popOutSource());
        const opened = window.open(config().windowUrl, WINDOW_NAME, WINDOW_SHAPE);
        if (!opened) {
            say('Your browser blocked the window. Allow pop-ups for this site to use it.');
            return;
        }
        silence();
        state.away = true;
        state.expanded = false;
        draw();
    },
    'bring-back'() {
        // the window may have gone without a word (a crash, a killed tab)
        window.clearTimeout(gone);
        gone = window.setTimeout(() => {
            state.away = false;
            load();
            draw();
        }, 1500);
        tell('bring-back');
    },
    // in the window: hand the music to the page that asks for it
    return(to) {
        let opener = null;
        try {
            opener = window.opener.arcanePlayer.id;
        } catch {
            // no opener left: every page takes the playlist back, and none starts playing
        }
        save();
        write(local, HANDOVER, popOutSource());
        silence();
        handedOver = true;
        tell('handover', { to: to ?? opener });
        window.close();
        // opened from an address, not by the site: a script may not close it
        window.setTimeout(() => { window.location.href = '/'; }, 300);
    },
    async follow() {
        const item = current();
        const settings = config();
        if (!settings.user) {
            openPage(settings.loginUrl);
            return;
        }
        const url = (item.entity.followed ? settings.unfollowUrl : settings.followUrl).replace('__ID__', item.entity.id);
        try {
            const response = await fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    // the player's own window has no analytics: the site's next page sends the follow
                    ...(window.sendFunnelEvents && { 'X-Funnel-Events': '1' }),
                },
            });
            const funnelEvents = response.headers.get('X-Funnel-Events');
            if (funnelEvents) window.sendFunnelEvents(JSON.parse(funnelEvents));
            const { following } = await response.json();
            if (!response.ok || typeof following !== 'boolean') throw new Error(`HTTP ${response.status}`);
            state.items.filter((other) => other.entity.id === item.entity.id).forEach((other) => { other.entity.followed = following; });
            say(`${following ? 'Following' : 'Unfollowed'} ${item.entity.name}.`);
            save();
        } catch {
            say('Couldn’t change that. Reload the page and try again.');
        }
    },
};

/** A page of the site: here, or from the player's window in the page that opened it. */
function openPage(url) {
    if (mode === 'dock') {
        window.visitPage(url);
        return;
    }
    try {
        window.opener.visitPage(url);
        window.opener.focus();
    } catch {
        // opened by hand, or its opener is gone or on another site
        window.open(url, '_blank', 'noopener');
    }
}

let handedOver = false;
window.addEventListener('pagehide', () => {
    if (state.away) return;
    if (!handedOver) {
        // the playlist was saved as it changed; saving it here could undo another tab's
        write(session, RESUME, popOutSource());
    }
    if (mode === 'window' && !handedOver) tell('window-closed');
});

if ('mediaSession' in navigator) {
    const system = {
        play: () => { if (!state.playing) actions.toggle(); },
        pause: () => { if (state.playing) actions.toggle(); },
        nexttrack: actions.next,
        previoustrack: actions.previous,
    };
    Object.entries(system).forEach(([name, action]) => {
        try {
            navigator.mediaSession.setActionHandler(name, () => action());
        } catch {
            // not one this browser has
        }
    });
}

// ---- start -----------------------------------------------------------------

if (!channel) view.root.querySelectorAll('[data-act="popout"], [data-act="return"]').forEach((node) => { node.hidden = true; });

if (mode === 'window') {
    view.root.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]:not([target])');
        if (!link) return;
        event.preventDefault();
        openPage(link.href);
    });
    tell('window-open');
}

const { query } = config();
if (mode === 'window' && query) {
    // a link to the player with a list of its own
    replace(query, { play: false });
} else {
    const old = load();
    if (old && state.open) replace(state.query, { play: false, rebuild: true });
    if (mode === 'window') {
        // newly popped out, or reloaded
        const [from] = [read(local, HANDOVER), read(session, RESUME)].filter(Boolean).sort((a, b) => b.at - a.at);
        pickUp(from);
        if (!state.items.length) replace('source=upcoming', { play: false });
    } else {
        pickUp(read(session, RESUME));
        tell('ping');
    }
}
draw();

// the Listen buttons (public/js/player-launcher.js)
if (mode === 'dock') window.arcanePlayer = { launch, id: me };
