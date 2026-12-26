/**
 * What the player looks like. It is built once, after <body>, and `render(state)`
 * brings it up to date; `act(name, value)` is told about every press. The rules
 * are under .player-tw in resources/css/tailwind.css. The bar is one height
 * whatever is playing (small, or large if the listener chose that): only its
 * middle differs between sources.
 */
import { describeEvent } from './queue';
import { SOUNDCLOUD_LOGO } from './soundcloud-logo';

const PROVIDERS = { soundcloud: 'SoundCloud', bandcamp: 'Bandcamp' };

const button = (action, icon, label, extra = '') =>
    `<button type="button" class="player-button-tw" data-act="${action}" aria-label="${label}" title="${label}" ${extra}><i class="bi ${icon}" aria-hidden="true"></i></button>`;

const markup = (mode) => `
    <div class="player-panel-tw" id="player-panel" data-part="panel" hidden>
        <div class="player-now-tw">
            <div class="player-cover-tw" data-part="cover"></div>
            <div class="player-details-tw">
                <a data-part="big-artist"></a>
                <p data-part="big-title"></p>
                <a class="player-muted-tw" data-part="event"></a>
                <div class="player-row-tw">
                    <button type="button" class="player-chip-tw" data-act="follow" data-part="follow"></button>
                    <label class="player-volume-tw" data-part="volume-row">
                        <i class="bi bi-volume-up" aria-hidden="true"></i><span class="sr-only">Volume</span>
                        <input type="range" min="0" max="100" data-part="volume">
                    </label>
                    ${mode === 'dock' ? '<button type="button" class="player-chip-tw player-phone-only-tw" data-act="popout">Open in its own window</button>' : ''}
                </div>
            </div>
        </div>
        <div class="player-list-head-tw">
            <h2 data-part="list-name"></h2>
            <button type="button" class="player-chip-tw" data-act="undo" data-part="undo" hidden>Undo</button>
            <button type="button" class="player-chip-tw" data-act="shuffle">Shuffle</button>
            <button type="button" class="player-chip-tw" data-act="clear">Clear</button>
        </div>
        <ol data-part="list"></ol>
        <button type="button" class="player-chip-tw" data-act="more" data-part="more" hidden>Load more</button>
        <p class="player-muted-tw" data-part="empty">Nothing in the playlist. Press Listen or “Play this list” on a page to fill it.</p>
    </div>
    <p class="player-status-tw" role="status" data-part="status"></p>
    <div class="player-bar-tw" data-part="bar">
        <div class="player-art-tw" data-part="art"></div>
        <div class="player-title-tw">
            <a data-part="title" target="_blank" rel="noopener"></a>
            <a class="player-muted-tw" data-part="artist"></a>
        </div>
        ${button('previous', 'bi-skip-start-fill', 'Previous', 'data-part="previous"')}
        <div class="player-middle-tw">
            <div class="player-controls-tw" data-part="controls">
                ${button('toggle', 'bi-play-fill', 'Play', 'data-part="toggle"')}
                <span data-part="position">0:00</span>
                <input type="range" min="0" max="1000" value="0" data-part="seek" aria-label="Position in the track">
                <span data-part="duration">0:00</span>
            </div>
            <div class="player-soundcloud-tw" data-part="soundcloud"></div>
            <div class="player-bandcamp-tw" data-part="bandcamp"></div>
            <span class="player-wait-tw" data-part="wait" hidden>Loading Bandcamp’s player…</span>
        </div>
        ${button('next', 'bi-skip-end-fill', 'Next', 'data-part="next"')}
        <div class="player-links-tw">
            <a class="player-source-tw" data-part="source" target="_blank" rel="noopener"></a>
            <a class="player-logo-tw" data-part="logo" target="_blank" rel="noopener" aria-label="Listen on SoundCloud" title="Listen on SoundCloud" hidden>${SOUNDCLOUD_LOGO}</a>
            <a class="player-buy-tw" data-part="buy" target="_blank" rel="noopener">Buy</a>
        </div>
        <div class="player-tools-tw">
            ${mode === 'dock' ? button('expand', 'bi-music-note-list', 'Playlist', 'data-part="expand" aria-expanded="false" aria-controls="player-panel"') : ''}
            ${button('size', 'bi-arrows-angle-expand', 'Larger player', 'data-part="size"')}
            ${mode === 'dock' ? button('popout', 'bi-box-arrow-up-right', 'Open in its own window', 'data-part="popout"') : button('return', 'bi-box-arrow-in-down-left', 'Put back in the page', 'data-part="return"')}
            ${mode === 'dock' ? button('close', 'bi-x-lg', 'Close the player') : ''}
        </div>
    </div>
    <div class="player-away-tw" data-part="away" hidden>
        <span>Playing in its own window</span>
        <button type="button" class="player-chip-tw" data-act="bring-back">Bring it back</button>
    </div>`;

export function clock(ms) {
    const seconds = Math.floor(ms / 1000);
    const minutes = Math.floor(seconds / 60);
    const rest = String(seconds % 60).padStart(2, '0');
    return minutes < 60 ? `${minutes}:${rest}` : `${Math.floor(minutes / 60)}:${String(minutes % 60).padStart(2, '0')}:${rest}`;
}

export function createView(mode, act) {
    const root = document.createElement('section');
    root.id = 'player-bar';
    root.className = `player-tw player-${mode}-tw`;
    root.setAttribute('aria-label', 'Audio player');
    root.innerHTML = markup(mode);
    root.hidden = true;
    document.documentElement.append(root);

    const part = (name) => root.querySelector(`[data-part="${name}"]`);
    let seeking = false;
    let drawnList = null;

    root.addEventListener('click', (event) => {
        const pressed = event.target.closest('[data-act]');
        if (pressed) act(pressed.dataset.act, Number(pressed.closest('[data-entry]')?.dataset.entry));
    });
    part('seek').addEventListener('input', () => { seeking = true; });
    part('seek').addEventListener('change', (event) => {
        seeking = false;
        act('seek', Number(event.target.value) / 1000);
    });
    part('volume').addEventListener('input', (event) => act('volume', Number(event.target.value)));
    root.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && mode === 'dock' && !part('panel').hidden) {
            act('expand');
            part('expand').focus();
        }
    });

    function link(name, text, href) {
        const node = part(name);
        node.textContent = text ?? '';
        node.hidden = !text;
        if (href) node.href = href;
        else node.removeAttribute('href');
    }

    function picture(name, url) {
        const node = part(name);
        if (node.dataset.url === (url ?? '')) return;
        node.dataset.url = url ?? '';
        if (!url) {
            node.innerHTML = '<i class="bi bi-music-note-beamed" aria-hidden="true"></i>';
            return;
        }
        const image = document.createElement('img');
        image.alt = '';
        image.src = url;
        image.addEventListener('error', () => picture(name, null), { once: true });
        node.replaceChildren(image);
    }

    function row(item, index, state) {
        const node = document.createElement('li');
        node.dataset.entry = item.id;
        node.dataset.state = item.state;
        node.innerHTML = `
            <button type="button" class="player-pick-tw" data-act="pick"><span data-text="name"></span><span class="player-muted-tw" data-text="about"></span></button>
            ${button('up', 'bi-chevron-up', 'Move up', index === 0 ? 'disabled' : '')}
            ${button('down', 'bi-chevron-down', 'Move down', index === state.items.length - 1 ? 'disabled' : '')}
            ${button('remove', 'bi-x', 'Remove')}`;
        const title = item.source?.title;
        node.querySelector('[data-text="name"]').textContent = title ? `${item.entity.name} · ${title}` : item.entity.name;
        if (item.state === 'unavailable' && item.page) {
            const open = document.createElement('a');
            Object.assign(open, { className: 'player-chip-tw', href: item.page.url, target: '_blank', rel: 'noopener', textContent: `Open on ${PROVIDERS[item.page.provider]}` });
            open.setAttribute('aria-label', `${open.textContent}: ${item.entity.name}`);
            node.querySelector('.player-pick-tw').after(open);
        }
        node.querySelector('[data-text="about"]').textContent = item.state === 'unavailable'
            ? 'Can’t be played here'
            : item.event ? describeEvent(item.event) : item.providers.map((name) => PROVIDERS[name]).join(' / ');
        // named after the row they act on
        node.querySelectorAll('.player-button-tw').forEach((tool) => {
            tool.setAttribute('aria-label', `${tool.title}: ${item.entity.name}`);
        });
        if (index === state.index) node.querySelector('.player-pick-tw').setAttribute('aria-current', 'true');
        return node;
    }

    function renderList(state) {
        const drawn = JSON.stringify([state.index, state.items.map((item) => [item.id, item.state, item.source?.title])]);
        if (drawn === drawnList) return;
        drawnList = drawn;

        // drawing it again must not lose a keyboard user's place
        const held = document.activeElement?.closest?.('[data-entry]');
        const heldAct = held && document.activeElement.dataset.act;
        part('list').replaceChildren(...state.items.map((item, index) => row(item, index, state)));
        if (!held) return;
        const again = part('list').querySelector(`[data-entry="${held.dataset.entry}"]`) ?? part('list').lastElementChild;
        const target = again?.querySelector(`[data-act="${heldAct}"]:not(:disabled)`) ?? again?.querySelector('.player-pick-tw');
        target?.focus({ preventScroll: true });
    }

    function render(state) {
        const item = state.items[state.index];
        const source = item?.source;
        const bandcamp = state.mounted === 'bandcamp';
        const ownPlayer = state.refused || (state.large && state.mounted === 'soundcloud');

        root.hidden = !state.open;
        document.documentElement.toggleAttribute('data-player', state.open && mode === 'dock');
        document.documentElement.toggleAttribute('data-player-large', state.large && !state.away);
        part('bar').hidden = state.away;
        part('away').hidden = !state.away;
        part('status').textContent = state.status;

        link('title', state.sound?.title ?? source?.title ?? (item ? item.entity.name : 'Nothing playing'), state.sound?.url ?? source?.url);
        // SoundCloud asks for the uploader's name wherever its sound is played
        const uploader = state.sound?.uploader;
        const artist = !item ? '' : uploader && uploader !== item.entity.name ? `${item.entity.name} · ${uploader}` : item.entity.name;
        link('artist', artist, item?.entity.url);
        // a provider's picture is only asked for once its music is
        const art = state.mounted ? state.sound?.artwork ?? source?.artwork : null;
        picture('art', art);
        picture('cover', art);

        const toggle = part('toggle');
        toggle.disabled = !state.items.length;
        toggle.title = state.starting ? 'Loading, press to stop' : state.playing ? 'Pause' : 'Play';
        toggle.setAttribute('aria-label', toggle.title);
        toggle.firstElementChild.className = `bi ${state.starting ? 'bi-arrow-repeat player-spin-tw' : state.playing ? 'bi-pause-fill' : 'bi-play-fill'}`;
        part('controls').hidden = bandcamp || ownPlayer;
        part('soundcloud').classList.toggle('is-shown', ownPlayer);
        part('bandcamp').hidden = !bandcamp;
        part('wait').hidden = !(bandcamp && state.waiting);
        part('previous').disabled = !item || (state.index === 0 && state.mounted !== 'soundcloud');
        part('next').disabled = !item || (state.index >= state.items.length - 1 && state.nextOffset === null);
        part('size').title = state.large ? 'Smaller player' : 'Larger player';
        part('size').setAttribute('aria-label', part('size').title);
        part('size').firstElementChild.className = `bi ${state.large ? 'bi-arrows-angle-contract' : 'bi-arrows-angle-expand'}`;
        part('seek').disabled = !state.duration;
        if (!seeking) part('seek').value = String(state.duration ? Math.round((state.position / state.duration) * 1000) : 0);
        part('seek').setAttribute('aria-valuetext', `${clock(state.position)} of ${clock(state.duration)}`);
        part('position').textContent = clock(state.position);
        part('duration').textContent = clock(state.duration);

        const provider = source?.provider ?? '';
        // nothing to play: the way to the artist's own page instead
        const page = item?.state === 'unavailable' ? item.page : null;
        if (page) link('source', `Open on ${PROVIDERS[page.provider]}`, page.url);
        else link('source', provider === 'bandcamp' ? PROVIDERS.bandcamp : '', state.sound?.url ?? source?.url);
        part('source').dataset.provider = provider;
        part('source').classList.toggle('is-instead', Boolean(page));
        part('logo').hidden = provider !== 'soundcloud';
        part('logo').href = state.sound?.url ?? source?.url ?? '';
        const buy = source?.provider === 'soundcloud' ? state.sound?.buy ?? source.buy_url : source?.buy_url;
        link('buy', buy ? 'Buy' : '', buy);

        if (mode === 'dock') part('expand').setAttribute('aria-expanded', String(state.expanded));
        const showPanel = !state.away && (mode === 'window' || state.expanded);
        part('panel').hidden = !showPanel;
        if (!showPanel) return;

        link('big-artist', item?.entity.name ?? 'Nothing playing', item?.entity.url);
        part('big-title').textContent = state.sound?.title ?? source?.title ?? '';
        link('event', item?.event ? describeEvent(item.event) : '', item?.event?.url);
        part('follow').hidden = !item || item.entity.kind === 'link';
        part('follow').textContent = item?.entity.followed ? 'Following' : 'Follow';
        part('follow').setAttribute('aria-pressed', String(Boolean(item?.entity.followed)));
        part('volume-row').hidden = bandcamp;
        part('volume').value = String(state.volume);
        part('list-name').textContent = state.name;
        part('undo').hidden = !state.canUndo;
        part('more').hidden = state.nextOffset === null;
        part('empty').hidden = state.items.length > 0;
        renderList(state);
    }

    return { root, part, render };
}
