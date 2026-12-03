/**
 * Arcane City Wrapped (#2507): the story viewer.
 *
 * Reads the payload a builder stored (the JSON in #wrapped-data): a user's
 * year from App\Services\UserWrappedBuilder, or that of a tag, entity, series
 * or the site from a SubjectWrappedBuilder (#2521). Draws one slide per card
 * in it and plays them like a story: auto-advance, tap or arrow keys to move,
 * hold to pause. Cards there is nothing for are simply not in the payload.
 *
 * A card's `type` names its picture and every word on it comes from the
 * payload, so one picture serves many cards: `venues` is any ranked list with
 * photos. `tone` overrides the picture's colour.
 *
 * The soundtrack is synthesised with the Web Audio API, so there are no audio
 * files, and it only ever starts from a click.
 *
 * The owner can save the story as a video to share: wrapped-video.js draws a
 * shorter cut of it on a canvas and records that, with this soundtrack.
 */

import { canRecord, drawable, loadImages, record } from './wrapped-video';

const $ = (id) => document.getElementById(id);
const esc = (s) =>
    String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
const fmt = (n) => Number(n).toLocaleString('en-US');

// a fixed seed: the same tilt and jitter on every visit
let seed = 11;
const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;

const initials = (name) =>
    String(name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join('');

/** An image, or the name's initials on ink when there is none. */
const pic = (src, name, cls = '', style = '', second = null) =>
    src
        ? `<img class="${cls}" style="${style}" src="${esc(src)}" alt="" loading="eager" data-fallback="${esc(initials(name))}"${second && second !== src ? ` data-second="${esc(second)}"` : ''}>`
        : `<span class="${cls} noimg" style="${style}" aria-hidden="true">${esc(initials(name))}</span>`;

const head = (card, extra = '') =>
    `<p class="label r" style="--d:.1${extra}">${esc(card.label)}</p>` +
    `<h2 class="r" style="--d:.15">${esc(card.title)}</h2>` +
    (card.lede ? `<p class="lede r" style="--d:.3">${esc(card.lede)}</p>` : '');

const foot = (f, delay) =>
    f ? `<p class="foot r" style="--d:${delay}">${esc(f.before)}<span class="hl">${esc(f.hl)}</span>${esc(f.after)}</p>` : '';

/** Colour, seconds on screen and how full the soundtrack is, per card type. */
const META = {
    intro: { cls: 'k', t: 7, lv: 0 },
    shows: { cls: 'p', t: 7, lv: 1 },
    nights: { cls: 'y', t: 8, lv: 1 },
    busiest: { cls: 'b', t: 8, lv: 2 },
    venues: { cls: 'w', t: 8, lv: 2 },
    genres: { cls: 'k', t: 8, lv: 3 },
    act: { cls: 'p', t: 9, lv: 3 },
    week: { cls: 'b', t: 7, lv: 2 },
    quiet: { cls: 'b', t: 8, lv: 1 },
    built: { cls: 'y', t: 9, lv: 2 },
    spike: { cls: 'k', t: 9, lv: 3, sweep: true },
    clock: { cls: 'w', t: 8, lv: 2 },
    ahead: { cls: 'p', t: 8, lv: 2 },
    months: { cls: 'b', t: 8, lv: 2 },
    roll: { cls: 'w', t: 8, lv: 3 },
    summary: { cls: 'k', t: 0, lv: 0, end: true },
};

const TONES = ['k', 'p', 'b', 'y', 'w'];
/** The colour class of a card: its own `tone` when it names one, else its picture's. */
const tone = (card) => (TONES.includes(card.tone) ? card.tone : META[card.type].cls);

// drawn in the accent, which is the page's --pink
const SIGIL =
    '<div class="sig" aria-hidden="true"><svg viewBox="0 0 100 100" fill="none" style="stroke:var(--pink)" stroke-width="1.6"><circle cx="50" cy="50" r="46"/><circle cx="50" cy="50" r="36" style="stroke:#1f5cff"/><path d="M50 8 L86 71 H14 Z"/><path d="M50 92 L14 29 H86 Z" style="stroke:#ffe14d"/><circle cx="50" cy="50" r="8" style="fill:var(--pink)"/></svg></div>';

// the switch on an entity's or series' last card, for whoever can edit it
const PUBLIC_OFF = 'Make it public';
const PUBLIC_ON = 'Public: make it private';

/** Repeat a short list of flyers until it can fill a background. */
const atLeast = (list, n) => {
    if (!list.length) return [];
    const out = [];
    while (out.length < n) out.push(...list);
    return out;
};

function render(data, video = false, extras = {}) {
    const year = String(data.year);
    const flyers = data.flyers || [];

    const draw = {
        intro(card) {
            const wall = atLeast(flyers, 18);
            const col = (k) => {
                const a = wall.filter((_, i) => i % 3 === k);
                return [...a, ...a].map((s) => `<img src="${esc(s)}" alt="">`).join('');
            };
            const colours = ['var(--pink)', 'var(--yel)', 'var(--blue)', 'inherit'];
            return (
                (wall.length ? `<div class="wall" aria-hidden="true">${[0, 1, 2].map((k) => `<div>${col(k)}</div>`).join('')}</div><div class="fade"></div>` : '') +
                SIGIL +
                '<div class="fill"></div>' +
                `<p class="label r" style="--d:.1">${esc(card.label)}</p>` +
                `<h1 class="big slamwrap" aria-label="${esc(year)}">${[...year].map((ch, i) => `<span style="--i:${i};color:${colours[i % 4]}">${esc(ch)}</span>`).join('')}</h1>` +
                `<p class="lede r" style="--d:1">${esc(card.lede)}</p>`
            );
        },

        shows(card) {
            const years = card.years || [];
            const max = Math.max(1, ...years.map(([, n]) => n));
            const bars = years.length
                ? `<div class="years">${years.map(([y, n], i) => `<i class="${y === data.year ? 'hi' : ''}" style="--i:${i};height:${Math.max(1, (n / max) * 100)}%" title="${y}: ${n}"></i>`).join('')}</div>` +
                  `<div class="axis"><span>${years[0][0]}</span><span>${year}</span></div>`
                : '';
            return (
                `<p class="label r" style="--d:.1">${esc(card.label)}</p>` +
                `<div class="big r" style="--d:.2"><span data-count="${card.count}">0</span></div>` +
                `<h2 class="r" style="--d:.4">${esc(card.title)}</h2>` +
                `<p class="lede r" style="--d:.6">${esc(card.lede)}</p>` +
                `<div class="fill">${card.record ? '<div class="stampx">Most ever</div>' : ''}${bars}</div>`
            );
        },

        nights(card) {
            const months = ['J', 'F', 'M', 'A', 'M', 'J', 'J', 'A', 'S', 'O', 'N', 'D'];
            const dim = [31, card.leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
            const streak = new Set(card.streak || []);
            const keys = card.keys || ['Out', 'Two or more', 'The streak'];
            let i = 0;
            let cal = '';
            let many = false;
            months.forEach((m, mi) => {
                cal += `<span>${m}</span>`;
                for (let d = 1; d <= 31; d++) {
                    if (d > dim[mi]) {
                        cal += '<i class="x"></i>';
                        continue;
                    }
                    const key = String(mi + 1).padStart(2, '0') + String(d).padStart(2, '0');
                    const n = +card.days[key] || 0;
                    many = many || n > 1;
                    cal += n ? `<i class="n ${streak.has(key) ? 'st' : n > 1 ? 'n2' : ''}" style="--i:${i++}"></i>` : '<i></i>';
                }
            });
            return (
                head(card) +
                `<div class="fill"><div class="cal">${cal}</div></div>` +
                `<div class="key r" style="--d:1.8"><span><b style="background:var(--ink)"></b>${esc(keys[0])}</span>` +
                (many ? `<span><b style="background:var(--pink)"></b>${esc(keys[1])}</span>` : '') +
                (streak.size ? `<span><b style="background:var(--blue)"></b>${esc(keys[2])}</span>` : '') +
                '</div>'
            );
        },

        busiest(card) {
            const mid = (card.events.length - 1) / 2;
            return (
                head(card) +
                `<div class="fill"><div class="fan">${card.events
                    .map(
                        (e, i) =>
                            `<div class="flyer" style="--i:${i};--rot:${(i - mid) * 11}deg;--fx:${(i - mid) * 30}px;left:${50 + (i - mid) * 7.5}%"><span class="num">${i + 1}</span>${e.img ? `<img src="${esc(e.img)}" alt="${esc(e.name)}">` : `<span class="blank">${esc(e.name)}</span>`}</div>`
                    )
                    .join('')}</div></div>` +
                `<ol class="picks">${card.events.map((e, i) => `<li class="r" style="--d:${2.4 + i * 0.1}"><b>${i + 1}</b>${esc(e.name)}</li>`).join('')}</ol>`
            );
        },

        venues(card) {
            const max = Math.max(1, ...card.venues.map((v) => v.count));
            return (
                head(card) +
                `<div class="fill"><div class="rows">${card.venues
                    .map(
                        (v, i) =>
                            `<div class="row ${v.new ? 'hi' : ''}">${pic(v.img, v.name, 'ph', `--i:${i}`)}<b>${esc(v.name)}</b><em>${fmt(v.count)}</em><div class="bar2" style="--i:${i};width:${(v.count / max) * 100}%"></div>${v.new ? `<span class="new">${esc(card.new_label)}</span>` : ''}</div>`
                    )
                    .join('')}</div></div>` +
                foot(card.foot, 1.8)
            );
        },

        genres(card) {
            const pal = [
                ['var(--pink)', 'var(--ink)'],
                ['var(--blue)', 'var(--paper)'],
                ['var(--yel)', 'var(--ink)'],
                ['var(--paper)', 'var(--ink)'],
            ];
            const max = Math.max(1, ...card.tags.map(([, n]) => n));
            const eq = Array.from(
                { length: 20 },
                () => `<i style="--a:${(0.12 + rnd() * 0.3).toFixed(2)};--b:${(0.5 + rnd() * 0.5).toFixed(2)};--t:${(0.45 + rnd() * 0.6).toFixed(2)}s"></i>`
            ).join('');
            return (
                `<div class="eqbg" id="eqbg" aria-hidden="true">${eq}</div>` +
                `<p class="label r" style="--d:.1;color:var(--pink)">${esc(card.label)}</p>` +
                `<h2 class="r" style="--d:.15;color:var(--yel)">${esc(card.title)}</h2>` +
                `<p class="lede r" style="--d:.3">${esc(card.lede)}</p>` +
                `<div class="fill"><div class="tags">${card.tags
                    .map(([t, n], i) => {
                        const [bg, fg] = pal[i % 4];
                        return `<span style="--i:${i};--fs:${Math.round(15 + Math.sqrt(n / max) * 28)}px;--bg:${bg};--fg:${fg};--rot:${(rnd() * 8 - 4).toFixed(1)}deg">${esc(t)} <small>${fmt(n)}</small></span>`;
                    })
                    .join('')}</div></div>`
            );
        },

        act(card) {
            const runners = card.runners || [];
            return (
                `<p class="label r" style="--d:.1">${esc(card.label)}</p>` +
                `<div class="hero"><div class="flyer frame">${pic(card.img || card.thumb, card.name, 'shot', '', card.thumb)}<div class="cover"></div></div><div class="tag">${esc(card.name)} &times;${fmt(card.count)}</div></div>` +
                `<p class="lede r" style="--d:1">${esc(card.lede)}</p>` +
                `<div class="fill mid">${
                    runners.length
                        ? `<div class="faces" style="grid-template-columns:repeat(${Math.max(3, runners.length)},minmax(0,1fr))">${runners
                              .map((a, i) => `<div>${pic(a.img, a.name, 'face', `--i:${i}`)}<em class="r" style="--d:${1.6 + i * 0.12}">${fmt(a.count)}</em><span>${esc(a.name)}</span></div>`)
                              .join('')}</div>`
                        : ''
                }</div>` +
                (card.me ? `<div class="me r" style="--d:2.1">${pic(card.me.img, '', 'mine')}${esc(card.me.text)}</div>` : '')
            );
        },

        week(card) {
            const max = Math.max(1, ...card.days.map(([, n]) => n));
            return (
                head(card) +
                `<div class="fill"><div class="week">${card.days
                    .map(([d, n], i) => `<div class="${i === card.top ? 'hi' : ''}"><em>${fmt(n)}</em><i style="--i:${i};height:${(n / max) * 78}%"></i><span>${d}</span></div>`)
                    .join('')}</div></div>` +
                `<div class="stub r" style="--d:1.9"><span>${esc(card.stub || 'Usual start')}</span><b>${esc(card.usual)}</b></div>`
            );
        },

        quiet(card) {
            return (
                head(card) +
                `<div class="fill"><div class="rail">${card.events
                    .filter((e) => e.img)
                    .map((e, i) => `<div class="flyer wide" style="--i:${i};--rot:${(rnd() * 12 - 6).toFixed(1)}deg;z-index:${i}"><img src="${esc(e.img)}" alt="${esc(e.name)}"></div>`)
                    .join('')}</div>` +
                `<ul class="list">${card.events.map((e, i) => `<li class="r" style="--d:${1 + i * 0.1}"><span class="d">${esc(e.date)}</span><span>${esc(e.name)}</span></li>`).join('')}</ul></div>`
            );
        },

        built(card) {
            const marquee = atLeast(card.flyers || [], 8);
            return (
                head(card) +
                `<div class="fill mid"><div class="grid2">${card.stats
                    .map(([n, l], i) => `<div class="r" style="--d:${0.5 + i * 0.12}"><div class="n" data-count="${n}">0</div><div class="l">${esc(l)}</div></div>`)
                    .join('')}</div></div>` +
                (marquee.length
                    ? `<div class="marquee r" style="--d:1.2" aria-hidden="true"><div>${[...marquee, ...marquee].map((s) => `<img src="${esc(s)}" alt="">`).join('')}</div></div>`
                    : '')
            );
        },

        spike(card) {
            const max = Math.max(1, ...card.days.map(([, n]) => n));
            return (
                `<p class="label r" style="--d:.1;color:var(--pink)">${esc(card.label)}</p>` +
                `<h2 class="r" style="--d:.15">${esc(card.title)}</h2>` +
                (card.dig ? `<div class="dig r" style="--d:.3">Digging back to <b id="yr" data-from="${card.dig.from}" data-to="${card.dig.to}">${card.dig.from}</b></div>` : '') +
                `<div class="big spikenum r" style="--d:.4"><span data-count="${card.count}">0</span></div>` +
                `<p class="lede r" style="--d:.6">${esc(card.lede)}</p>` +
                `<div class="fill"><div class="surge">${card.days
                    .map(([d, n], i) => `<div><span>${fmt(n)}</span><i style="--i:${i};height:${(n / max) * 76}%"></i><span>${esc(d)}</span></div>`)
                    .join('')}</div></div>`
            );
        },

        clock(card) {
            const hours = card.hours;
            const hm = Math.max(1, ...hours);
            const cx = 150;
            const cy = 150;
            const r0 = 36;
            const r1 = 108;
            const F = 'font-family="Archivo, system-ui, sans-serif"';
            const P = (a, rr) => `${(cx + rr * Math.cos(a)).toFixed(1)} ${(cy + rr * Math.sin(a)).toFixed(1)}`;
            let svg = '';
            hours.forEach((v, h) => {
                const a0 = (h / 24) * 2 * Math.PI - Math.PI / 2 + 0.02;
                const a1 = ((h + 1) / 24) * 2 * Math.PI - Math.PI / 2 - 0.02;
                const r = r0 + (r1 - r0) * Math.sqrt(v / hm);
                const c = h === card.peak ? 'var(--pink)' : h < 5 ? '#1f5cff' : '#0f0c14';
                svg += `<path style="--i:${h};fill:${c}" d="M${P(a0, r0)} L${P(a0, r)} A${r} ${r} 0 0 1 ${P(a1, r)} L${P(a1, r0)} A${r0} ${r0} 0 0 0 ${P(a0, r0)}Z"/>`;
            });
            svg += `<circle cx="150" cy="150" r="${r1 + 4}" fill="none" stroke="#0f0c14" stroke-opacity=".15" stroke-dasharray="2 6"/>`;
            [
                ['MIDNIGHT', 0, 130],
                ['6 AM', 6, 136],
                ['NOON', 12, 132],
                ['6 PM', 18, 136],
            ].forEach(([t, h, rr]) => {
                const a = (h / 24) * 2 * Math.PI - Math.PI / 2;
                svg += `<text x="${(cx + rr * Math.cos(a)).toFixed(1)}" y="${(cy + rr * Math.sin(a) + 4).toFixed(1)}" text-anchor="middle" font-size="12" font-weight="800" fill="#0f0c14" ${F}>${t}</text>`;
            });
            // the hand sweeps round to the middle of the peak hour
            const turn = ((card.peak + 0.5) / 24) * 360;
            svg +=
                `<g class="hand" style="--turn:${turn}deg"><line x1="150" y1="150" x2="150" y2="${150 - r1 - 6}" stroke="#ffe14d" stroke-width="8" stroke-linecap="round"/><line x1="150" y1="150" x2="150" y2="${150 - r1 - 6}" stroke="#0f0c14" stroke-width="2.5" stroke-linecap="round"/></g>` +
                `<circle cx="150" cy="150" r="31" fill="#f2ede1" stroke="#0f0c14" stroke-width="2"/><text x="150" y="146" text-anchor="middle" font-size="12" fill="#0f0c14" ${F}>peak</text>` +
                `<text x="150" y="163" text-anchor="middle" font-size="${card.peak_label.length > 5 ? 12 : 16}" font-weight="800" style="fill:var(--pink)" ${F}>${esc(card.peak_label)}</text>`;
            return head(card) + `<div class="fill mid"><svg class="clock" viewBox="-10 -10 320 320" role="img" aria-label="Your edits by hour of the day">${svg}</svg></div>` + foot(card.foot, 2.4);
        },

        ahead(card) {
            return (
                head(card) +
                `<div class="fill"><div class="rail">${card.events
                    .filter((e) => e.img)
                    .map((e, i) => `<div class="flyer" style="--i:${i};--rot:${(rnd() * 12 - 6).toFixed(1)}deg;z-index:${i}"><img src="${esc(e.img)}" alt="${esc(e.name)}"></div>`)
                    .join('')}</div>` +
                `<ul class="list">${card.events.map((e, i) => `<li class="r" style="--d:${1.2 + i * 0.1}"><span class="d">${esc(e.date)}</span><span>${esc(e.name)}</span></li>`).join('')}</ul></div>`
            );
        },

        months(card) {
            const max = Math.max(1, ...card.months.map(([, n]) => n));
            return (
                `<p class="label r" style="--d:.1">${esc(card.label)}</p>` +
                (card.count ? `<div class="big mid r" style="--d:.2"><span data-count="${card.count}">0</span></div>` : '') +
                `<h2 class="r" style="--d:.3">${esc(card.title)}</h2>` +
                (card.lede ? `<p class="lede r" style="--d:.5">${esc(card.lede)}</p>` : '') +
                `<div class="fill"><div class="months">${card.months
                    .map(([m, n], i) => `<div class="${i === card.top ? 'hi' : ''}"><em>${n ? fmt(n) : ''}</em><i style="--i:${i};height:${(n / max) * 82}%"></i><span>${esc(m)}</span></div>`)
                    .join('')}</div></div>`
            );
        },

        roll(card) {
            const names = card.names || [];
            // a long list scrolls past; a short one just stands there
            const scroll = names.length > 9;
            const line = (n, i) => `<span${scroll ? '' : ` class="r" style="--d:${(0.5 + i * 0.08).toFixed(2)}"`}>${esc(n)}</span>`;
            return (
                head(card) +
                `<div class="fill"><div class="roll${scroll ? ' scrolling' : ''}" style="--n:${names.length}"><div>${names.map(line).join('')}${scroll ? names.map(line).join('') : ''}</div></div></div>`
            );
        },

        summary(card) {
            const mosaic = atLeast(flyers, 48).slice(0, 48);
            return (
                (mosaic.length ? `<div class="mosaic" aria-hidden="true">${mosaic.map((s) => `<img src="${esc(s)}" alt="">`).join('')}</div>` : '') +
                `<div class="fill mid"><div class="ticket"><div class="top"><span>${esc(card.ticket || 'Admit one')}</span><small>${esc(card.who)}</small></div><div class="grid2">${card.stats
                    .map(([n, l]) => `<div><div class="n${String(n).length > 8 ? ' long' : ''}">${esc(n)}</div><div class="l">${esc(l)}</div></div>`)
                    .join('')}</div></div></div>` +
                (card.url ? `<p class="where r" style="--d:.9">${esc(card.url)}</p>` : '') +
                `<p class="foot r quietfoot" style="--d:1">${esc(card.foot)}</p>` +
                '<div class="endrow r" style="--d:1.1"><button type="button" class="btn" id="again">Play it again</button><button type="button" class="btn alt" id="snd2">Sound off</button>' +
                (video ? '<button type="button" class="btn alt" id="vid">Save as video</button>' : '') +
                (extras.publish ? `<button type="button" class="btn alt" id="pub" aria-pressed="${extras.publish.on ? 'true' : 'false'}">${extras.publish.on ? PUBLIC_ON : PUBLIC_OFF}</button>` : '') +
                (extras.more ? `<a class="btn alt" id="more" href="${esc(extras.more.url)}">${esc(extras.more.label)}</a>` : '') +
                '</div>'
            );
        },
    };

    return data.cards
        .filter((card) => draw[card.type] && META[card.type])
        .map((card) => {
            const meta = META[card.type];
            return `<section class="slide ${tone(card)}" data-type="${card.type}" data-t="${meta.t}" data-lv="${meta.lv}"${meta.sweep ? ' data-sweep="1"' : ''}${meta.end ? ' data-end="1"' : ''}>${draw[card.type](card)}</section>`;
        })
        .join('');
}

// ---------------------------------------------------------------- sound
// A synthesised techno loop that fills out as the story goes on, plus cues
// timed to each card's animation.
const A = { ctx: null, on: false, lv: 0, step: 0, next: 0, timer: null, bus: null, arr: null, comp: null, tap: null };
// the tempo and key shift a little with the payload's `seed`, so two subjects' videos don't sound the same
let S16 = 60 / 122 / 4;
let KEY = 1;
function tune(seed) {
    const n = Math.abs(Math.trunc(Number(seed) || 0));
    if (!n) return;
    S16 = 60 / (116 + (n % 7) * 2) / 4;
    KEY = 2 ** ((((n >> 3) % 7) - 3) / 12);
}
const PROG = [
    [220, 261.63, 329.63],
    [174.61, 220, 261.63],
    [261.63, 329.63, 392],
    [196, 246.94, 293.66],
];
const ROOT = [55, 43.65, 65.41, 49];

function audioInit() {
    if (A.ctx) return true;
    const C = window.AudioContext || window.webkitAudioContext;
    if (!C) return false;
    try {
        const c = new C();
        A.ctx = c;
        A.out = c.createGain();
        A.out.gain.value = 0;
        const comp = c.createDynamicsCompressor();
        comp.threshold.value = -14;
        comp.ratio.value = 4;
        A.out.connect(comp);
        comp.connect(c.destination);
        A.comp = comp;
        A.an = c.createAnalyser();
        A.an.fftSize = 64;
        comp.connect(A.an);
        A.arr = new Uint8Array(A.an.frequencyBinCount);
        A.mus = c.createGain();
        A.mus.gain.value = 0.5;
        A.lp = c.createBiquadFilter();
        A.lp.type = 'lowpass';
        A.lp.frequency.value = 16000;
        A.lp.connect(A.mus);
        A.mus.connect(A.out);
        A.fx = c.createGain();
        A.fx.gain.value = 0.8;
        A.fx.connect(A.out);
        const nb = c.createBuffer(1, c.sampleRate, c.sampleRate);
        const d = nb.getChannelData(0);
        for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
        A.noise = nb;
        return true;
    } catch {
        A.ctx = null;
        return false;
    }
}

/** The soundtrack as a stream, for the video recorder. Null when there is no sound to be had. */
function audioStream() {
    if (!audioInit() || !A.ctx.createMediaStreamDestination) return null;
    if (!A.tap) {
        A.tap = A.ctx.createMediaStreamDestination();
        A.comp.connect(A.tap);
    }
    return A.tap.stream;
}

const env = (g, t, a, peak, dec) => {
    g.gain.setValueAtTime(0.0001, t);
    g.gain.linearRampToValueAtTime(peak, t + a);
    g.gain.exponentialRampToValueAtTime(0.0001, t + a + dec);
};

function osc(type, f, t, dur, peak, dest, f2, a = 0.005) {
    const c = A.ctx;
    const o = c.createOscillator();
    const g = c.createGain();
    o.type = type;
    o.frequency.setValueAtTime(f, t);
    if (f2) o.frequency.exponentialRampToValueAtTime(f2, t + dur * 0.6);
    env(g, t, a, peak, dur);
    o.connect(g);
    g.connect(dest);
    o.start(t);
    o.stop(t + a + dur + 0.05);
    return o;
}

function noise(t, dur, peak, dest, type, f, f2, q = 1) {
    const c = A.ctx;
    const s = c.createBufferSource();
    const fl = c.createBiquadFilter();
    const g = c.createGain();
    s.buffer = A.noise;
    fl.type = type;
    fl.frequency.setValueAtTime(f, t);
    if (f2) fl.frequency.exponentialRampToValueAtTime(f2, t + dur);
    fl.Q.value = q;
    env(g, t, 0.004, peak, dur);
    s.connect(fl);
    fl.connect(g);
    g.connect(dest);
    s.start(t, Math.random() * 0.5);
    s.stop(t + dur + 0.05);
}

const kick = (t) => osc('sine', 160, t, 0.32, 0.95, A.lp, 42);
const hat = (t, v = 0.12, open = false) => noise(t, open ? 0.14 : 0.035, v, A.lp, 'highpass', 7500);
const clap = (t) => {
    for (let k = 0; k < 3; k++) noise(t + k * 0.011, 0.09, 0.28, A.lp, 'bandpass', 1400, 0, 1.2);
};
const bass = (t, f) => {
    const c = A.ctx;
    const o = c.createOscillator();
    const fl = c.createBiquadFilter();
    const g = c.createGain();
    o.type = 'sawtooth';
    o.frequency.value = f;
    fl.type = 'lowpass';
    fl.Q.value = 8;
    fl.frequency.setValueAtTime(900, t);
    fl.frequency.exponentialRampToValueAtTime(140, t + 0.18);
    env(g, t, 0.004, 0.32, 0.2);
    o.connect(fl);
    fl.connect(g);
    g.connect(A.lp);
    o.start(t);
    o.stop(t + 0.3);
};

function pad(t, chord, dur, peak = 0.07) {
    const c = A.ctx;
    const fl = c.createBiquadFilter();
    const g = c.createGain();
    fl.type = 'lowpass';
    fl.frequency.value = 1100;
    g.gain.setValueAtTime(0.0001, t);
    g.gain.linearRampToValueAtTime(peak, t + 0.5);
    g.gain.setValueAtTime(peak, t + dur - 0.4);
    g.gain.linearRampToValueAtTime(0.0001, t + dur);
    fl.connect(g);
    g.connect(A.lp);
    chord.forEach((f) =>
        [-7, 7].forEach((dt) => {
            const o = c.createOscillator();
            o.type = 'sawtooth';
            o.frequency.value = f;
            o.detune.value = dt;
            o.connect(fl);
            o.start(t);
            o.stop(t + dur + 0.05);
        })
    );
}

const stab = (t, chord, dest = A.lp, peak = 0.09) => chord.forEach((f) => osc('square', f * 2, t, 0.16, peak, dest));

function play(step, t) {
    const s = step % 16;
    const bar = Math.floor(step / 16) % 4;
    const L = A.lv;
    const chord = PROG[bar].map((f) => f * KEY);
    const root = ROOT[bar] * KEY;
    if (s === 0) pad(t, chord, S16 * 16, L === 0 ? 0.09 : 0.06);
    if (L >= 1 && s % 4 === 0) kick(t);
    if (s % 4 === 2) hat(t, L === 0 ? 0.06 : 0.13, L >= 2);
    if (L >= 3 && s % 2 === 1) hat(t, 0.05);
    if (L >= 2 && (s % 4 === 2 || s === 15)) bass(t, root * (s === 15 ? 2 : 1));
    if (L >= 3 && (s === 4 || s === 12)) clap(t);
    if (L >= 2 && s === 7 && bar % 2 === 1) stab(t, chord, A.lp, 0.05);
}

function sched() {
    const c = A.ctx;
    if (!c) return;
    while (A.next < c.currentTime + 0.15) {
        play(A.step, A.next);
        A.next += S16;
        A.step++;
    }
}

// cue effects, routed through a per-card bus so skipping a card silences its cues
const fx = {
    whoosh: (t, d) => noise(t, 0.45, 0.35, d, 'bandpass', 300, 5000, 2),
    tick: (t, d, f = 2200) => osc('square', f, t, 0.018, 0.06, d),
    blip: (t, d, f = 880) => osc('triangle', f, t, 0.09, 0.22, d),
    pop: (t, d, f = 520) => osc('sine', f, t, 0.09, 0.3, d, f * 2.2),
    swish: (t, d) => noise(t, 0.16, 0.28, d, 'highpass', 1800, 6000),
    slap: (t, d) => {
        noise(t, 0.07, 0.4, d, 'bandpass', 1600, 0, 1);
        osc('sine', 140, t, 0.1, 0.35, d, 70);
    },
    thump: (t, d) => {
        osc('sine', 110, t, 0.45, 1, d, 32);
        noise(t, 0.12, 0.5, d, 'lowpass', 900);
    },
    hit: (t, d, f = 220) => {
        osc('sine', 150, t, 0.3, 0.8, d, 40);
        osc('sawtooth', f, t, 0.25, 0.12, d);
        osc('square', f * 1.5, t, 0.2, 0.06, d);
    },
    ding: (t, d) => {
        osc('sine', 1318.5, t, 1.4, 0.25, d);
        osc('sine', 1975.5, t, 1, 0.12, d);
    },
    swell: (t) => pad(t, [220, 329.63, 440, 523.25], 3.2, 0.12),
};
const NOTES = [220, 261.63, 293.66, 329.63, 392, 440, 523.25, 587.33, 659.25, 783.99, 880, 1046.5];

/** The cues of a card: [seconds in, effect, pitch]. */
function cues(slide) {
    const list = [];
    const add = (t, name, arg) => list.push([t, name, arg]);
    const count = (selector) => slide.querySelectorAll(selector).length;
    switch (slide.dataset.type) {
        case 'intro':
            [220, 261.63, 329.63, 440].forEach((f, k) => add(0.3 + k * 0.15, 'hit', f));
            break;
        case 'shows':
            for (let k = 0; k < 24; k++) add(k * 0.058, 'tick', 1200 + k * 60);
            if (count('.stampx')) add(2, 'thump');
            break;
        case 'nights':
            for (let k = 0; k < 12; k++) add(0.4 + k * 0.11, 'blip', NOTES[k]);
            if (count('.cal .st')) add(2.4, 'pop', 700);
            break;
        case 'busiest':
            for (let k = 0; k < count('.fan .flyer'); k++) add(0.5 + k * 0.35, 'swish');
            break;
        case 'venues':
            for (let k = 0; k < count('.row'); k++) add(0.45 + k * 0.14, 'pop', 440 + k * 90);
            if (count('.new')) add(1.6, 'slap');
            break;
        case 'genres':
            for (let k = 0; k < count('.tags span'); k++) add(0.4 + k * 0.09, 'slap');
            break;
        case 'act':
            add(0.5, 'whoosh');
            add(1.2, 'hit', 329.63);
            for (let k = 0; k < count('.faces > div'); k++) add(1.4 + k * 0.12, 'pop', 600 + k * 70);
            break;
        case 'week':
            for (let k = 0; k < 7; k++) add(0.5 + k * 0.1, 'blip', 300 + k * 60);
            add(1.8, 'hit', 440);
            break;
        case 'built':
            for (let k = 0; k < count('.grid2 > div'); k++) add(0.5 + k * 0.12, 'pop', 500 + k * 60);
            for (let k = 0; k < 22; k++) add(0.5 + k * 0.065, 'tick', 1800);
            break;
        case 'spike':
            for (let k = 0; k < 38; k++) add(0.4 + k * 0.068, 'tick', 2600 - k * 40);
            for (let k = 0; k < count('.surge > div'); k++) add(0.8 + k * 0.18, 'thump');
            break;
        case 'clock':
            for (let k = 0; k < 15; k++) add(1.4 + k * 0.12, 'tick', k % 2 ? 1500 : 1900);
            add(3.2, 'ding');
            break;
        case 'quiet':
        case 'ahead':
            for (let k = 0; k < Math.max(1, count('.rail .flyer')); k++) add(0.4 + k * 0.12, 'swish');
            break;
        case 'months':
            for (let k = 0; k < 12; k++) add(0.5 + k * 0.07, 'blip', NOTES[k]);
            add(1.7, 'hit', 440);
            break;
        case 'roll':
            for (let k = 0; k < Math.min(14, count('.roll span')); k++) add(0.5 + k * 0.16, 'tick', 1500 + (k % 4) * 180);
            break;
        case 'summary':
            add(0.2, 'slap');
            add(0.1, 'swell');
            break;
    }
    return list;
}

// ------------------------------------------------------------- the story
function start() {
    const source = $('wrapped-data');
    const stage = $('stage');
    if (!source || !stage) return;

    const data = JSON.parse(source.textContent);
    if (/^#[0-9a-f]{6}$/i.test(data.accent || '')) stage.style.setProperty('--pink', data.accent);
    tune(data.seed);
    // whoever is given a place to read the photos from can save it as a video, where the browser can record one
    const imageBase = stage.dataset.images;
    const cards = data.cards.filter((card) => drawable(card.type) && META[card.type]);
    const canExport = Boolean(imageBase) && canRecord() && cards.length > 0;
    const publish = stage.dataset.publish ? { url: stage.dataset.publish, on: stage.dataset.public === '1' } : null;
    const more = /^(https?:)?\//.test(stage.dataset.more || '') ? { url: stage.dataset.more, label: stage.dataset.moreLabel || 'More' } : null;
    $('slides').outerHTML = render(data, canExport, { publish, more });

    const smos = $('smos');
    if (smos) smos.innerHTML = atLeast(data.flyers || [], 28).slice(0, 28).map((s) => `<img src="${esc(s)}" alt="">`).join('');

    // a photo that fails to load gives way to initials (or nothing) instead of a broken-image icon
    stage.querySelectorAll('img').forEach((img) => {
        img.addEventListener('error', () => {
            // the full-size photo is missing: try its thumbnail before giving up
            if (img.dataset.second) {
                img.src = img.dataset.second;
                delete img.dataset.second;
                return;
            }
            if (img.dataset.fallback !== undefined) {
                const span = document.createElement('span');
                span.className = `${img.className} noimg`;
                span.style.cssText = img.style.cssText;
                span.textContent = img.dataset.fallback;
                span.setAttribute('aria-hidden', 'true');
                img.replaceWith(span);
            } else {
                img.style.visibility = 'hidden';
            }
        });
    });

    const slides = [...stage.querySelectorAll('.slide')];
    const ticks = $('ticks');
    ticks.innerHTML = slides.map(() => '<i><b></b></i>').join('');
    const bars = [...ticks.children];
    const eqbg = $('eqbg');
    const eqBars = eqbg ? [...eqbg.children] : [];
    const soundButtons = ['snd', 'snd2'].map($).filter(Boolean);
    const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;

    let cur = -1;
    let t0 = 0;
    let paused = true;
    let elapsed = 0;
    let started = false;
    let prevTimer;
    // set while a video is being recorded: the story is driven by the recorder then
    let recording = null;

    function tween(el, from, to, dur, delay, format) {
        const begin = performance.now() + delay;
        const frame = (now) => {
            const p = reduce ? 1 : Math.max(0, Math.min(1, (now - begin) / dur));
            el.textContent = format(Math.round(from + (to - from) * (1 - (1 - p) ** 3)));
            if (p < 1) requestAnimationFrame(frame);
        };
        requestAnimationFrame(frame);
    }

    function cardSound(i) {
        if (!A.on) return;
        const c = A.ctx;
        const t = c.currentTime;
        const slide = slides[i];
        if (A.bus) {
            const old = A.bus;
            old.gain.setTargetAtTime(0, t, 0.03);
            setTimeout(() => old.disconnect(), 300);
        }
        A.bus = c.createGain();
        A.bus.connect(A.fx);
        fx.whoosh(t, A.fx);
        cues(slide).forEach(([dt, name, arg]) => fx[name](t + dt, A.bus, arg));
        A.lv = +slide.dataset.lv;
        A.lp.frequency.cancelScheduledValues(t);
        if (slide.dataset.sweep) {
            A.lp.frequency.setValueAtTime(300, t);
            A.lp.frequency.exponentialRampToValueAtTime(16000, t + 3.2);
        } else {
            A.lp.frequency.setTargetAtTime(slide.dataset.end ? 2500 : 16000, t, 0.3);
        }
    }

    function setSound(on) {
        if (on && !audioInit()) {
            soundButtons.forEach((b) => (b.textContent = 'No sound'));
            return;
        }
        A.on = on;
        const c = A.ctx;
        if (c) {
            if (on) {
                c.resume();
                A.out.gain.setTargetAtTime(0.9, c.currentTime, 0.05);
                if (!A.timer) {
                    A.next = c.currentTime + 0.05;
                    A.timer = setInterval(sched, 25);
                }
                if (cur >= 0) cardSound(cur);
            } else {
                A.out.gain.setTargetAtTime(0, c.currentTime, 0.05);
            }
        }
        soundButtons.forEach((b) => {
            b.textContent = on ? 'Sound on' : 'Sound off';
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
        });
        if (eqbg) eqbg.classList.toggle('live', on);
    }

    function go(i) {
        i = Math.max(0, Math.min(slides.length - 1, i));
        if (i === cur) return;
        const back = i < cur;
        slides.forEach((s) => s.classList.remove('prev'));
        if (cur >= 0) {
            const old = slides[cur];
            old.classList.remove('on', 'back');
            old.classList.add('prev');
            clearTimeout(prevTimer);
            prevTimer = setTimeout(() => old.classList.remove('prev'), 650);
        }
        const s = slides[i];
        s.classList.toggle('back', back);
        void s.offsetWidth;
        s.classList.add('on');
        cur = i;
        elapsed = 0;
        t0 = performance.now();
        stage.style.setProperty('--chrome', getComputedStyle(s).color);
        bars.forEach((b, j) => {
            b.firstChild.style.width = j < i ? '100%' : '0';
        });
        s.querySelectorAll('[data-count]').forEach((el, k) => tween(el, 0, +el.dataset.count, 1400, el.classList.contains('n') ? 500 + k * 120 : 0, fmt));
        const yr = s.querySelector('#yr');
        if (yr) tween(yr, +yr.dataset.from, +yr.dataset.to, 2600, 400, String);
        $('live').textContent = `Card ${i + 1} of ${slides.length}`;
        cardSound(i);
    }

    function tick(now) {
        if (started && cur >= 0) {
            const d = +slides[cur].dataset.t * 1000;
            // with reduced motion nothing moves on by itself
            if (!paused && d && !reduce && !recording) {
                const e = elapsed + (now - t0);
                bars[cur].firstChild.style.width = Math.min(100, (e / d) * 100) + '%';
                if (e >= d) go(cur + 1);
            } else if (!d || reduce) {
                bars[cur].firstChild.style.width = '100%';
            }
        }
        if (A.on && A.an) {
            A.an.getByteFrequencyData(A.arr);
            const lvl = (A.arr[0] + A.arr[1] + A.arr[2]) / 765;
            stage.style.setProperty('--lvl', lvl.toFixed(3));
            if (cur >= 0 && slides[cur].dataset.type === 'genres') {
                eqBars.forEach((b, k) => {
                    b.style.transform = `scaleY(${Math.max(0.06, A.arr[(k % 14) + 1] / 255).toFixed(3)})`;
                });
            }
        }
        requestAnimationFrame(tick);
    }

    function setPause(p) {
        if (p === paused) return;
        if (p) elapsed += performance.now() - t0;
        else t0 = performance.now();
        paused = p;
        $('pp').textContent = p ? 'Play' : 'Pause';
        if (A.ctx && A.on) {
            if (p) A.ctx.suspend();
            else A.ctx.resume();
        }
    }

    function begin(withSound) {
        if (started) return;
        started = true;
        $('start').classList.add('gone');
        $('start').setAttribute('inert', '');
        paused = false;
        go(0);
        if (withSound) setSound(true);
        $('next').focus({ preventScroll: true });
    }

    $('go').addEventListener('click', (e) => {
        e.stopPropagation();
        begin(true);
    });
    $('quiet').addEventListener('click', (e) => {
        e.stopPropagation();
        begin(false);
    });

    let held = false;
    let hold;
    // the tap zones lie over the slides, so a tap on a slide's own button is passed on to it
    const buttonUnder = (e) =>
        e.clientX || e.clientY ? document.elementsFromPoint(e.clientX, e.clientY).find((el) => el.matches('.slide.on .btn')) : null;
    const tap = (step) => (e) => {
        if (held || !started) return;
        const button = buttonUnder(e);
        if (button) button.click();
        else go(cur + step);
    };
    $('next').addEventListener('click', tap(1));
    $('prev').addEventListener('click', tap(-1));
    $('pp').addEventListener('click', (e) => {
        e.stopPropagation();
        if (started) setPause(!paused);
    });
    soundButtons.forEach((b) =>
        b.addEventListener('click', (e) => {
            e.stopPropagation();
            setSound(!A.on);
        })
    );
    const restart = () => {
        setPause(false);
        // go() only clears the card it is leaving, and this starts from none
        slides.forEach((s) => s.classList.remove('on', 'back', 'prev'));
        cur = -1;
        go(0);
    };
    const again = $('again');
    if (again) {
        again.addEventListener('click', (e) => {
            e.stopPropagation();
            restart();
        });
    }

    // --------------------------------------------- public or private (#2522)
    const pub = $('pub');
    if (pub && publish) {
        pub.addEventListener('click', async (e) => {
            e.stopPropagation();
            if (pub.disabled) return;
            pub.disabled = true;
            const on = !publish.on;
            try {
                const response = await fetch(publish.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': stage.dataset.token || '' },
                    credentials: 'same-origin',
                    body: JSON.stringify({ public: on }),
                });
                if (!response.ok) throw new Error((await response.json().catch(() => ({}))).message || 'That did not work. Try again.');
                publish.on = on;
                pub.textContent = on ? PUBLIC_ON : PUBLIC_OFF;
                pub.setAttribute('aria-pressed', on ? 'true' : 'false');
                $('live').textContent = on ? 'Public now: anyone with the link can watch it.' : 'Private again: only the people who can edit this page can watch it.';
            } catch (error) {
                $('live').textContent = error.message;
                pub.textContent = error.message;
                setTimeout(() => (pub.textContent = publish.on ? PUBLIC_ON : PUBLIC_OFF), 4000);
            } finally {
                pub.disabled = false;
            }
        });
    }
    const moreLink = $('more');
    if (moreLink) moreLink.addEventListener('click', (e) => e.stopPropagation());

    // ------------------------------------------------------- save as video
    const panel = $('rec');
    const vid = $('vid');
    if (vid && panel) {
        const canvas = $('rec-canvas');
        const preview = $('rec-video');
        const status = $('rec-status');
        const share = $('rec-share');
        const save = $('rec-save');
        const close = $('rec-close');
        const scenes = cards.map((card) => ({ card, cls: tone(card) }));
        let file = null;
        let url = null;
        // whether the story's sound was on before the video took it over
        let soundWas = false;

        const shut = () => {
            if (recording) {
                recording.abort(new DOMException('Cancelled', 'AbortError'));
                return;
            }
            panel.hidden = true;
            preview.pause();
            preview.removeAttribute('src');
            preview.load();
            preview.hidden = true;
            canvas.hidden = false;
            share.hidden = true;
            save.hidden = true;
            if (url) URL.revokeObjectURL(url);
            url = null;
            file = null;
            if (A.on !== soundWas) setSound(soundWas);
            vid.focus({ preventScroll: true });
        };

        const make = async () => {
            if (recording) return;
            const ctl = new AbortController();
            recording = ctl;
            soundWas = A.on;
            // inside the click, so the browser lets the sound start
            const audio = audioStream();
            if (audio) A.ctx.resume();
            setPause(false);
            panel.hidden = false;
            close.textContent = 'Cancel';
            close.focus({ preventScroll: true });
            status.textContent = 'Getting the flyers…';
            canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
            const hidden = () => {
                if (document.hidden) ctl.abort(new Error('The recording stopped because this page went to the background. Keep it open while it records.'));
            };
            document.addEventListener('visibilitychange', hidden);
            try {
                const [imgs] = await Promise.all([
                    loadImages(data, imageBase, (done, all) => {
                        status.textContent = `Getting the flyers… ${done} of ${all}`;
                    }),
                    ...['900 50px "Big Shoulders Display"', '400 14px Archivo', '500 14px Archivo', '700 14px Archivo', '800 14px Archivo'].map((font) =>
                        document.fonts.load(font).catch(() => {})
                    ),
                ]);
                ctl.signal.throwIfAborted();
                if (audio) {
                    // the tune from its first bar
                    A.step = 0;
                    A.next = A.ctx.currentTime + 0.05;
                    setSound(true);
                }
                const result = await record({
                    canvas,
                    scenes,
                    data,
                    imgs,
                    audio: A.on ? audio : null,
                    signal: ctl.signal,
                    onCard: (i) => {
                        // the story follows underneath, for each card's sound
                        if (i === 0) restart();
                        else go(i);
                    },
                    onProgress: (left) => {
                        status.textContent = `Recording… ${left}s left. Keep this page open.`;
                    },
                });
                const slug = String(data.subject?.name || '')
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, '-')
                    .replace(/^-+|-+$/g, '')
                    .slice(0, 40);
                const name = `arcane-city-wrapped-${slug ? `${slug}-` : ''}${data.year}.${result.ext}`;
                file = new File([result.blob], name, { type: result.blob.type });
                url = URL.createObjectURL(result.blob);
                preview.src = url;
                preview.hidden = false;
                canvas.hidden = true;
                save.href = url;
                save.download = name;
                save.hidden = false;
                share.hidden = !(navigator.canShare && navigator.canShare({ files: [file] }));
                status.textContent =
                    result.ext === 'mp4'
                        ? `Your video is ready: ${Math.round(result.seconds)} seconds, ${(result.blob.size / 1048576).toFixed(1)} MB.`
                        : 'Your video is ready, but this browser saved it as WebM, which Instagram does not take. Chrome, Edge and Safari save an MP4.';
                close.textContent = 'Done';
                (share.hidden ? save : share).focus({ preventScroll: true });
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    recording = null;
                    shut();
                } else {
                    status.textContent = (error && error.message) || 'The video could not be made in this browser.';
                    close.textContent = 'Close';
                }
            } finally {
                recording = null;
                document.removeEventListener('visibilitychange', hidden);
                // quiet while the finished video is open, so it can be played; shut() puts the sound back
                if (!panel.hidden && A.on) setSound(false);
            }
        };

        vid.addEventListener('click', (e) => {
            e.stopPropagation();
            make();
        });
        close.addEventListener('click', shut);
        share.addEventListener('click', async () => {
            try {
                await navigator.share({ files: [file], title: data.subject ? `${data.subject.name}: ${data.year} on Arcane City` : `My ${data.year} on Arcane City` });
            } catch (error) {
                // closing the share sheet is not a failure
                if (error && error.name !== 'AbortError') status.textContent = 'Sharing did not work here. Download the video and add it from your photos.';
            }
        });
    }
    const videoOpen = () => panel && !panel.hidden;

    addEventListener('keydown', (e) => {
        if (e.target.closest('a, button:not(.nav button)') && (e.key === 'Enter' || e.key === ' ')) return;
        if (videoOpen()) {
            if (e.key === 'Escape') $('rec-close').click();
            return;
        }
        if (!started) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                begin(true);
            }
            return;
        }
        if (e.key === 'ArrowRight') go(cur + 1);
        else if (e.key === 'ArrowLeft') go(cur - 1);
        else if (e.key === ' ') {
            e.preventDefault();
            setPause(!paused);
        } else if (e.key === 'm') setSound(!A.on);
        else if (e.key === 'Escape') $('close').click();
    });

    stage.addEventListener('pointerdown', (e) => {
        if (!started || e.target.closest('a, button:not(.nav button), .rec')) return;
        held = false;
        hold = setTimeout(() => {
            held = true;
            setPause(true);
        }, 280);
    });
    const release = () => {
        clearTimeout(hold);
        if (held) {
            setPause(false);
            setTimeout(() => (held = false), 0);
        }
    };
    stage.addEventListener('pointerup', release);
    stage.addEventListener('pointercancel', release);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden && started) setPause(true);
    });

    stage.style.setProperty('--chrome', '#f2ede1');
    requestAnimationFrame(tick);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
else start();
