/**
 * The player's lists come from /player/queue, a page of artists at a time, and
 * each artist's playable sources from their own address, looked up when they
 * are reached (App\Services\Player\PlayerQueueBuilder).
 */
const RETRY_DELAY = 1500;

export async function getJson(url) {
    const response = await fetch(url, {
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        credentials: 'same-origin',
    });
    if (!response.ok) {
        throw Object.assign(new Error(`HTTP ${response.status}`), { status: response.status });
    }
    return response.json();
}

let lastId = 0;
/** A place in the playlist. `source` is what it plays, once known. */
export function entry(item, extra = {}) {
    lastId += 1;
    const { entity, event, providers, sources_url } = item;
    return { source: null, state: 'idle', added: false, all: false, entity, event, providers, sources_url, ...extra, id: lastId };
}

export async function getPage(url, query, offset = 0) {
    const params = new URLSearchParams(query);
    if (offset) params.set('offset', String(offset));
    const { items, next_offset: next } = await getJson(`${url}?${params}`);
    return { items, next: typeof next === 'number' ? next : null };
}

/** An artist's sources, and where to go instead when there are none; null when the lookup failed. */
export async function getSources(url) {
    for (let attempt = 0; attempt < 2; attempt += 1) {
        try {
            const { sources, page } = await getJson(url);
            return { sources: sources ?? [], page: page ?? null };
        } catch {
            if (attempt === 0) await new Promise((done) => setTimeout(done, RETRY_DELAY));
        }
    }
    return null;
}

/** What a list is, for the line above it. */
export function describeQuery(query) {
    const params = new URLSearchParams(query);
    const source = params.get('source') ?? 'upcoming';
    const named = {
        radar: 'Your radar',
        attending: 'Shows you’re attending',
        event: 'Event lineup',
        series: 'Series',
        entity: 'Artist',
        window: `Shows ${[(params.get('window') ?? '').replace(/-/g, ' '), params.get('tag')?.replace(/-/g, ' ')].filter(Boolean).join(' · ')}`,
        venue: `Shows at ${(params.get('slug') ?? 'a venue').replace(/-/g, ' ')}`,
    }[source];
    if (named) return named;

    const filters = [...params]
        .filter(([name, value]) => name.startsWith('filters[') && value !== '' && !name.includes('entity_status') && !name.includes('display_type'))
        .map(([name, value]) => {
            const [field, end] = name.slice(8, -1).split('][');
            // a date range: "from 2026-12-23 until 2026-12-24"
            if (end === 'start' || end === 'end') return `${end === 'start' ? 'from' : 'until'} ${value.slice(0, 10)}`;
            return `${field.replace(/_/g, ' ')}: ${value}`;
        });
    const artists = params.get('filters[display_type]') === 'following' ? 'Artists you follow' : 'Artists';
    const what = source === 'entities' ? artists : filters.length ? 'Shows' : 'Upcoming shows';
    return [what, filters.join(', ')].filter(Boolean).join(' · ');
}

export function describeEvent(event) {
    // the day at the venue, whatever time zone the visitor is in
    const date = new Date(event.start_at ? `${event.start_at.slice(0, 10)}T12:00` : NaN);
    const day = Number.isNaN(date.getTime())
        ? ''
        : date.toLocaleDateString(undefined, { weekday: 'short', month: 'short', day: 'numeric' });
    return [event.past && day ? `Played ${day}` : day, event.name, event.venue].filter(Boolean).join(' · ');
}
