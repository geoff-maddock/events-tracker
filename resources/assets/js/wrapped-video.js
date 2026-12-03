/**
 * Arcane City Wrapped: the share video.
 *
 * Draws the cards of a Wrapped on a 1080x1920 canvas and records the canvas,
 * with the story's soundtrack, into a video file in the browser. It is a
 * shorter cut of the story (a few seconds a card, about a minute in all) so it
 * fits an Instagram story or reel. Nothing is uploaded or rendered on the
 * server.
 *
 * The cards are drawn from the same payload as the story (wrapped.js), in the
 * same colours and with the same timings, so the story's sound cues still land.
 * A canvas that has drawn a cross-origin image can't be recorded, so the
 * photos are loaded through the site (the `images` URL of the stage).
 */

export const WIDTH = 1080;
export const HEIGHT = 1920;
const FPS = 30;

// the cards are laid out on a 450x800 sheet, close to the story's own size, and scaled up
const LW = 450;
const LH = 800;
const PAD = 26;
const CW = LW - PAD * 2;
const TOP = 84;
const BOT = LH - 28;

/** Seconds a card is on screen. */
const CARD_SECONDS = 4.2;
const END_SECONDS = 4.6;

const INK = '#0f0c14';
// the accent: a payload can name its own (see paint())
let PINK = '#ff3ea5';
const BLUE = '#1f5cff';
const YEL = '#ffe14d';
const PAPER = '#f2ede1';
const theme = (cls) => ({ k: [INK, PAPER], p: [PINK, INK], b: [BLUE, PAPER], y: [YEL, INK], w: [PAPER, INK] })[cls];

const disp = (px) => `900 ${px}px "Big Shoulders Display", Impact, "Arial Narrow", sans-serif`;
const txt = (weight, px) => `${weight} ${px}px Archivo, system-ui, sans-serif`;
const fmt = (n) => Number(n).toLocaleString('en-US');
const up = (s) => String(s ?? '').toUpperCase();

const clamp = (v, lo = 0, hi = 1) => Math.max(lo, Math.min(hi, v));
const out3 = (p) => 1 - (1 - p) ** 3;
const inOut = (p) => (p < 0.5 ? 4 * p ** 3 : 1 - (-2 * p + 2) ** 3 / 2);
/** How far an animation that starts at `delay` and takes `dur` seconds has got, 0 to 1. */
const prog = (t, delay, dur) => clamp((t - delay) / dur);
/** The story's "pop": out to 114% and back. */
const pop = (p) => (p <= 0 ? 0 : p < 0.7 ? (p / 0.7) * 1.14 : 1.14 - ((p - 0.7) / 0.3) * 0.14);
/** The same number for the same input on every frame. */
const noise = (n) => {
    const x = Math.sin(n * 127.1 + 311.7) * 43758.5453;
    return x - Math.floor(x);
};
const initials = (name) =>
    String(name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0].toUpperCase())
        .join('');
const atLeast = (list, n) => {
    if (!list.length) return [];
    const out = [];
    while (out.length < n) out.push(...list);
    return out;
};

// ------------------------------------------------------------ drawing tools

function rrect(ctx, x, y, w, h, r) {
    r = Math.max(0, Math.min(r, w / 2, h / 2));
    ctx.beginPath();
    ctx.moveTo(x + r, y);
    ctx.arcTo(x + w, y, x + w, y + h, r);
    ctx.arcTo(x + w, y + h, x, y + h, r);
    ctx.arcTo(x, y + h, x, y, r);
    ctx.arcTo(x, y, x + w, y, r);
    ctx.closePath();
}

/** Cut a string to a width, with an ellipsis. The font must be set. */
function fit(ctx, s, w) {
    s = String(s ?? '');
    if (ctx.measureText(s).width <= w) return s;
    let lo = 0;
    let hi = s.length;
    while (lo < hi) {
        const mid = (lo + hi + 1) >> 1;
        if (ctx.measureText(s.slice(0, mid).trimEnd() + '…').width <= w) lo = mid;
        else hi = mid - 1;
    }
    return s.slice(0, lo).trimEnd() + '…';
}

/** Break a string into lines of a width. The font must be set. */
function wrap(ctx, s, w, maxLines = 20) {
    const lines = [];
    let line = '';
    const push = (word) => {
        // a word wider than the line is broken wherever it has to be
        while (ctx.measureText(word).width > w && word.length > 1) {
            let n = word.length - 1;
            while (n > 1 && ctx.measureText(word.slice(0, n)).width > w) n--;
            lines.push(word.slice(0, n));
            word = word.slice(n);
        }
        return word;
    };
    String(s ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .forEach((word) => {
            const next = line ? `${line} ${word}` : word;
            if (ctx.measureText(next).width <= w) {
                line = next;
                return;
            }
            if (line) lines.push(line);
            line = push(word);
        });
    if (line) lines.push(line);
    if (lines.length > maxLines) {
        lines.length = maxLines;
        lines[maxLines - 1] = fit(ctx, lines[maxLines - 1] + ' …', w);
    }
    return lines;
}

function text(ctx, s, x, y, { font, color, align = 'left', width = 0 } = {}) {
    if (font) ctx.font = font;
    if (color) ctx.fillStyle = color;
    ctx.textAlign = align;
    ctx.textBaseline = 'top';
    ctx.fillText(width ? fit(ctx, s, width) : String(s ?? ''), x, y);
}

/** An image filling a box, cropped like `object-fit: cover`. */
function cover(ctx, img, x, y, w, h) {
    const scale = Math.max(w / img.naturalWidth, h / img.naturalHeight);
    const sw = w / scale;
    const sh = h / scale;
    ctx.drawImage(img, (img.naturalWidth - sw) / 2, (img.naturalHeight - sh) / 2, sw, sh, x, y, w, h);
}

/** A photo in a box, or the name's initials on ink when there is none. `round` is the corner radius. */
function pic(ctx, env, src, name, x, y, w, h, round = 0) {
    const img = src ? env.imgs.get(src) : null;
    ctx.save();
    rrect(ctx, x, y, w, h, round);
    ctx.clip();
    if (img) {
        cover(ctx, img, x, y, w, h);
    } else {
        ctx.fillStyle = INK;
        ctx.fillRect(x, y, w, h);
        const size = Math.min(w, h) * 0.36;
        ctx.font = disp(size);
        ctx.fillStyle = YEL;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(initials(name), x + w / 2, y + h / 2);
    }
    ctx.restore();
}

/** A flyer in its paper frame, with the event's name when it has no photo. */
function flyer(ctx, env, src, name, x, y, w, pad = 5) {
    ctx.fillStyle = 'rgba(0,0,0,.25)';
    ctx.fillRect(x, y + 8, w, w);
    ctx.fillStyle = PAPER;
    ctx.fillRect(x, y, w, w);
    const img = src ? env.imgs.get(src) : null;
    const inner = w - pad * 2;
    if (img) {
        cover(ctx, img, x + pad, y + pad, inner, inner);
        return;
    }
    ctx.fillStyle = INK;
    ctx.fillRect(x + pad, y + pad, inner, inner);
    ctx.font = disp(15);
    ctx.fillStyle = PAPER;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'top';
    const lines = wrap(ctx, up(name), inner - 12, Math.max(1, Math.floor((inner - 12) / 16)));
    lines.forEach((line, k) => ctx.fillText(line, x + w / 2, y + w / 2 - (lines.length * 16) / 2 + k * 16));
}

/** Draw something as it rises into place: the story's `.r`. */
function rise(ctx, t, delay, draw) {
    const p = out3(prog(t, delay, 0.6));
    if (p <= 0) return;
    ctx.save();
    ctx.globalAlpha *= p;
    ctx.translate(0, 22 * (1 - p));
    draw();
    ctx.restore();
}

/** Draw something scaled and turned about a point. */
function about(ctx, x, y, scale, degrees, draw) {
    ctx.save();
    ctx.translate(x, y);
    ctx.rotate((degrees * Math.PI) / 180);
    ctx.scale(scale, scale);
    ctx.translate(-x, -y);
    draw();
    ctx.restore();
}

/** A number counting up to its value, as the story's `data-count` does. */
const counted = (n, t, delay = 0) => fmt(Math.round(n * out3(prog(t, delay, 1.4))));

/** The photos of a list that arrived: a background of flyers has no gaps for the ones that didn't. */
const loaded = (list, env) => (list || []).filter((src) => env.imgs.get(src));

/** Label, title and lede from the top of a card. Returns where the rest can start. */
function head(ctx, card, t, env, { label = env.fg, title = env.fg, delays = [0.1, 0.15, 0.3] } = {}) {
    let y = TOP;
    rise(ctx, t, delays[0], () => text(ctx, card.label, PAD, y, { font: txt(800, 14), color: label, width: CW }));
    y += 28;
    ctx.font = disp(50);
    const lines = wrap(ctx, up(card.title), CW, 3);
    rise(ctx, t, delays[1], () => lines.forEach((line, k) => text(ctx, line, PAD, y + k * 44, { font: disp(50), color: title })));
    y += lines.length * 44 + 4;
    if (card.lede) y = lede(ctx, card.lede, t, delays[2], y + 10, env);
    return y;
}

function lede(ctx, s, t, delay, y, env, color = env.fg) {
    ctx.font = txt(500, 17);
    const lines = wrap(ctx, s, 290, 4);
    rise(ctx, t, delay, () => lines.forEach((line, k) => text(ctx, line, PAD, y + k * 23, { font: txt(500, 17), color })));
    return y + lines.length * 23;
}

/** The lines of a footnote with one highlighted run: [[text, highlighted]] per line. */
function footLines(ctx, f) {
    ctx.font = txt(700, 14);
    const words = [];
    [
        [f.before, false],
        [f.hl, true],
        [f.after, false],
    ].forEach(([part, hl]) => {
        const s = String(part ?? '');
        s.split(/(\s+)/)
            .filter((w) => w !== '')
            .forEach((w) => words.push([w, hl]));
    });
    const lines = [[]];
    let width = 0;
    words.forEach(([w, hl]) => {
        const space = /^\s+$/.test(w);
        const ww = ctx.measureText(space ? ' ' : w).width + (hl ? 10 : 0);
        if (!space && width + ww > CW && width > 0) {
            lines.push([]);
            width = 0;
        }
        if (space && width === 0) return;
        lines[lines.length - 1].push([space ? ' ' : w, hl, ww]);
        width += ww;
    });
    return lines;
}

/** A footnote at the bottom of a card. Returns its top. */
function foot(ctx, f, t, delay, env) {
    if (!f) return BOT;
    const lines = footLines(ctx, f);
    const top = BOT - lines.length * 20;
    rise(ctx, t, delay, () =>
        lines.forEach((line, k) => {
            let x = PAD;
            const y = top + k * 20;
            line.forEach(([w, hl, ww]) => {
                if (hl) {
                    ctx.fillStyle = INK;
                    rrect(ctx, x, y - 1, ww, 19, 3);
                    ctx.fill();
                    text(ctx, w, x + 5, y + 2, { font: txt(700, 14), color: YEL });
                } else {
                    text(ctx, w, x, y + 2, { font: txt(700, 14), color: env.fg });
                }
                x += ww;
            });
        })
    );
    return top;
}

/** Flyers overlapping in a row, sliding in from the right. Returns the row's height. */
function rail(ctx, env, events, t, y, share, overlap, seedBase) {
    const list = events.filter((e) => e.img);
    if (!list.length) return 0;
    const w = CW * share;
    list.forEach((e, i) => {
        const p = out3(prog(t, 0.4 + i * 0.12, 0.55));
        if (p <= 0) return;
        const x = PAD + 4 + i * w * (1 - overlap) + 420 * (1 - p);
        ctx.save();
        ctx.globalAlpha *= p;
        about(ctx, x + w / 2, y + w / 2, 1, noise(seedBase + i) * 12 - 6, () => flyer(ctx, env, e.img, e.name, x, y, w, 4));
        ctx.restore();
    });
    return w;
}

/** A date and a name per line, ruled. */
function dated(ctx, events, t, delay, top, env) {
    events.forEach((e, i) => {
        const y = top + i * 37;
        rise(ctx, t, delay + i * 0.1, () => {
            ctx.fillStyle = env.fg;
            ctx.fillRect(PAD, y, CW, 2);
            text(ctx, e.date, PAD, y + 9, { font: disp(21), color: env.fg, width: 60 });
            text(ctx, e.name, PAD + 70, y + 12, { font: txt(600, 14), color: env.fg, width: CW - 70 });
        });
    });
}

/** A grid of big numbers with a label each. `value(n, k)` gives the text of a number. */
function statGrid(ctx, stats, x, y, w, color, t, delay, value, rule = 3) {
    const colW = (w - 14) / 2;
    stats.forEach(([n, label], k) => {
        const cx = x + (k % 2) * (colW + 14);
        const cy = y + Math.floor(k / 2) * 92;
        const draw = () => {
            ctx.fillStyle = color;
            ctx.fillRect(cx, cy, colW, rule);
            const s = value(n, k);
            if (s.length > 8) {
                ctx.font = disp(24);
                wrap(ctx, s, colW, 2).forEach((line, j) => text(ctx, line, cx, cy + 12 + j * 24, { font: disp(24), color }));
            } else {
                text(ctx, s, cx, cy + 11, { font: disp(50), color, width: colW });
            }
            text(ctx, label, cx, cy + 62, { font: txt(600, 13), color, width: colW });
        };
        if (delay === null) draw();
        else rise(ctx, t, delay + k * 0.12, draw);
    });
    return Math.ceil(stats.length / 2) * 92 - 12;
}

// ---------------------------------------------------------------- the cards

const CARDS = {
    intro(ctx, card, t, env) {
        const wall = atLeast(loaded(env.data.flyers, env), 18);
        if (wall.length) {
            const size = (LW - 48) / 3;
            ctx.save();
            ctx.globalAlpha = 0.6;
            about(ctx, LW / 2, LH / 2, 1.32, -8, () => {
                for (let k = 0; k < 3; k++) {
                    const col = wall.filter((_, i) => i % 3 === k);
                    const step = size + 12;
                    const span = col.length * step;
                    // the middle column drifts down, the others up
                    const moved = ((t + env.at) * 14) % span;
                    const shift = k === 1 ? span - moved : moved;
                    for (let i = 0; i < col.length * 3; i++) {
                        const top = i * step - shift - step;
                        if (top < -step * 2 || top > LH + step) continue;
                        const img = env.imgs.get(col[i % col.length]);
                        ctx.fillStyle = PAPER;
                        ctx.fillRect(12 + k * (size + 12), top, size, size);
                        if (img) cover(ctx, img, 15 + k * (size + 12), top + 3, size - 6, size - 6);
                    }
                }
            });
            ctx.restore();
            const fade = ctx.createLinearGradient(0, LH * 0.15, 0, LH);
            fade.addColorStop(0, 'rgba(15,12,20,0)');
            fade.addColorStop(0.53, 'rgba(15,12,20,.93)');
            fade.addColorStop(1, INK);
            ctx.fillStyle = fade;
            ctx.fillRect(0, 0, LW, LH);
        }

        // the sigil, turning
        about(ctx, 386, 182, 2.2, (t + env.at) * 9, () => {
            ctx.lineWidth = 1.6;
            const ring = (r, color) => {
                ctx.strokeStyle = color;
                ctx.beginPath();
                ctx.arc(386, 182, r, 0, Math.PI * 2);
                ctx.stroke();
            };
            const tri = (points, color) => {
                ctx.strokeStyle = color;
                ctx.beginPath();
                points.forEach(([x, y], k) => (k ? ctx.lineTo(336 + x, 132 + y) : ctx.moveTo(336 + x, 132 + y)));
                ctx.closePath();
                ctx.stroke();
            };
            ring(46, PINK);
            ring(36, BLUE);
            tri(
                [
                    [50, 8],
                    [86, 71],
                    [14, 71],
                ],
                PINK
            );
            tri(
                [
                    [50, 92],
                    [14, 29],
                    [86, 29],
                ],
                YEL
            );
            ctx.fillStyle = PINK;
            ctx.beginPath();
            ctx.arc(386, 182, 8, 0, Math.PI * 2);
            ctx.fill();
        });

        ctx.font = txt(500, 17);
        const lines = wrap(ctx, card.lede, 290, 5);
        const ledeTop = BOT - lines.length * 23;
        rise(ctx, t, 1, () => lines.forEach((line, k) => text(ctx, line, PAD, ledeTop + k * 23, { font: txt(500, 17), color: PAPER })));

        const yearTop = ledeTop - 12 - 150;
        const colours = [PINK, YEL, BLUE, PAPER];
        ctx.font = disp(176);
        let x = PAD;
        [...String(env.data.year)].forEach((ch, i) => {
            ctx.font = disp(176);
            const w = ctx.measureText(ch).width;
            const p = prog(t, 0.3 + i * 0.15, 0.55);
            if (p > 0) {
                const scale = p < 0.6 ? 2.6 - (p / 0.6) * 1.65 : 0.95 + ((p - 0.6) / 0.4) * 0.05;
                ctx.save();
                ctx.globalAlpha *= clamp(p / 0.6);
                about(ctx, x + w / 2, yearTop + 75, scale, 0, () => text(ctx, ch, x, yearTop, { font: disp(176), color: colours[i % 4] }));
                ctx.restore();
            }
            x += w;
        });

        ctx.font = txt(800, 14);
        const label = wrap(ctx, card.label, CW, 2);
        rise(ctx, t, 0.1, () =>
            label.forEach((line, k) => text(ctx, line, PAD, yearTop - 10 - (label.length - k) * 20, { font: txt(800, 14), color: PAPER }))
        );
    },

    shows(ctx, card, t, env) {
        let y = TOP;
        rise(ctx, t, 0.1, () => text(ctx, card.label, PAD, y, { font: txt(800, 14), color: env.fg, width: CW }));
        y += 26;
        rise(ctx, t, 0.2, () => text(ctx, counted(card.count, t), PAD, y, { font: disp(170), color: env.fg, width: CW }));
        y += 150;
        ctx.font = disp(50);
        const title = wrap(ctx, up(card.title), CW, 2);
        rise(ctx, t, 0.4, () => title.forEach((line, k) => text(ctx, line, PAD, y + k * 44, { font: disp(50), color: env.fg })));
        y += title.length * 44 + 14;
        y = lede(ctx, card.lede, t, 0.6, y, env);

        const years = card.years || [];
        const top = y + 18;
        const base = BOT - 36;
        if (years.length && base - top > 40) {
            const max = Math.max(1, ...years.map(([, n]) => n));
            const w = Math.min(48, (CW - (years.length - 1) * 2) / years.length);
            years.forEach(([yr, n], i) => {
                const h = Math.max(0.01, n / max) * (base - top) * out3(prog(t, 0.5 + i * 0.03, 0.7));
                const x = PAD + i * (w + 2);
                const hi = yr === env.data.year;
                ctx.save();
                ctx.globalAlpha *= hi ? 1 : 0.3;
                ctx.fillStyle = hi ? YEL : env.fg;
                rrect(ctx, x, base - h, w, h, Math.min(2, h / 2));
                ctx.fill();
                ctx.restore();
                if (hi && h > 1) {
                    ctx.strokeStyle = INK;
                    ctx.lineWidth = 2;
                    ctx.strokeRect(x - 1, base - h - 1, w + 2, h + 1);
                }
            });
            text(ctx, years[0][0], PAD, base + 8, { font: txt(700, 13), color: env.fg });
            text(ctx, env.data.year, PAD + CW, base + 8, { font: txt(700, 13), color: env.fg, align: 'right' });
        }
        if (card.record) {
            const p = prog(t, 2, 0.5);
            if (p > 0) {
                const scale = p < 0.55 ? 3 - (p / 0.55) * 2.08 : 0.92 + ((p - 0.55) / 0.45) * 0.08;
                const angle = p < 0.55 ? -30 + (p / 0.55) * 20 : -10;
                ctx.font = disp(28);
                const w = ctx.measureText('MOST EVER').width + 32;
                const x = PAD + CW - w;
                ctx.save();
                ctx.globalAlpha *= clamp(p / 0.55);
                about(ctx, x + w / 2, top + 22, scale, angle, () => {
                    ctx.strokeStyle = INK;
                    ctx.lineWidth = 4;
                    rrect(ctx, x, top, w, 46, 4);
                    ctx.stroke();
                    text(ctx, 'MOST EVER', x + 16, top + 10, { font: disp(28), color: INK });
                });
                ctx.restore();
            }
        }
    },

    nights(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const streak = new Set(card.streak || []);
        const dim = [31, card.leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        const base = BOT - 34;
        const colW = (CW - 44) / 12;
        const rowH = (base - top - 22) / 31;
        const r = Math.min(7.5, (rowH - 2) / 2);
        let i = 0;
        let many = false;
        const keys = card.keys || ['Out', 'Two or more', 'The streak'];
        'JFMAMJJASOND'.split('').forEach((m, mi) => {
            const cx = PAD + mi * (colW + 4) + colW / 2;
            text(ctx, m, cx, top, { font: txt(800, 12), color: env.fg, align: 'center' });
            for (let d = 1; d <= dim[mi]; d++) {
                const key = String(mi + 1).padStart(2, '0') + String(d).padStart(2, '0');
                const n = +card.days[key] || 0;
                const cy = top + 22 + (d - 1) * rowH + rowH / 2;
                many = many || n > 1;
                ctx.beginPath();
                if (!n) {
                    ctx.fillStyle = 'rgba(15,12,20,.13)';
                    ctx.arc(cx, cy, r, 0, Math.PI * 2);
                    ctx.fill();
                    continue;
                }
                const inStreak = streak.has(key);
                let scale = pop(prog(t, 0.4 + i++ * 0.008, 0.3));
                if (inStreak && t > 2.4) scale = 1 + 0.2 * (1 - Math.cos((t - 2.4) * Math.PI * 2));
                if (scale <= 0) continue;
                ctx.fillStyle = inStreak ? BLUE : n > 1 ? PINK : INK;
                ctx.arc(cx, cy, r * scale, 0, Math.PI * 2);
                ctx.fill();
                if (inStreak || n > 1) {
                    ctx.strokeStyle = INK;
                    ctx.lineWidth = 1.5;
                    ctx.stroke();
                }
            }
        });
        rise(ctx, t, 1.8, () => {
            let x = PAD;
            [[keys[0], INK, true], [keys[1], PINK, many], [keys[2], BLUE, streak.size > 0]].forEach(([label, color, show]) => {
                if (!show) return;
                ctx.fillStyle = color;
                ctx.beginPath();
                ctx.arc(x + 6, base + 22, 5.5, 0, Math.PI * 2);
                ctx.fill();
                ctx.strokeStyle = INK;
                ctx.lineWidth = 1.5;
                ctx.stroke();
                text(ctx, label, x + 17, base + 15, { font: txt(700, 13), color: env.fg });
                x += 17 + ctx.measureText(label).width + 14;
            });
        });
    },

    busiest(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const events = card.events || [];
        const listTop = BOT - events.length * 24;
        const mid = (events.length - 1) / 2;
        const w = clamp(listTop - 26 - top - 16, 60, CW * 0.44);
        const bottom = listTop - 26;
        events.forEach((e, i) => {
            const p = out3(prog(t, 0.5 + i * 0.35, 0.6));
            if (p <= 0) return;
            const x = PAD + CW * (0.5 + (i - mid) * 0.075) - w / 2;
            const y = bottom - w;
            ctx.save();
            ctx.globalAlpha *= p;
            ctx.translate((i - mid) * 30 * (1 - p), w * 1.3 * (1 - p));
            about(ctx, x + w / 2, y + w * 1.3, 1, (i - mid) * 9 * p, () => {
                flyer(ctx, env, e.img, e.name, x, y, w);
                ctx.fillStyle = YEL;
                ctx.beginPath();
                ctx.arc(x + 4, y + 4, 16, 0, Math.PI * 2);
                ctx.fill();
                ctx.strokeStyle = INK;
                ctx.lineWidth = 2;
                ctx.stroke();
                text(ctx, i + 1, x + 4, y - 6, { font: disp(19), color: INK, align: 'center' });
            });
            ctx.restore();
        });
        events.forEach((e, i) =>
            rise(ctx, t, 2.4 + i * 0.1, () => {
                text(ctx, i + 1, PAD, listTop + i * 24 - 2, { font: disp(18), color: YEL });
                text(ctx, e.name, PAD + 20, listTop + i * 24, { font: txt(600, 14), color: env.fg, width: CW - 20 });
            })
        );
    },

    venues(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const bottom = foot(ctx, card.foot, t, 1.8, env) - 14;
        const venues = card.venues || [];
        if (!venues.length) return;
        const max = Math.max(1, ...venues.map((v) => v.count));
        const size = clamp((bottom - top - (venues.length + 1) * 8) / venues.length, 30, 68);
        const gap = Math.max(8, (bottom - top - venues.length * size) / (venues.length + 1));
        venues.forEach((v, i) => {
            const y = top + gap + i * (size + gap);
            const x = PAD + size + 12;
            const s = pop(prog(t, 0.45 + i * 0.14, 0.45));
            if (s > 0) {
                about(ctx, PAD + size / 2, y + size / 2, s, 0, () => {
                    ctx.fillStyle = INK;
                    rrect(ctx, PAD - 3, y - 3, size + 6, size + 6, 12);
                    ctx.fill();
                    pic(ctx, env, v.img, v.name, PAD, y, size, size, 10);
                });
            }
            ctx.font = disp(28);
            const count = fmt(v.count);
            const cw = ctx.measureText(count).width;
            text(ctx, count, PAD + CW, y + size / 2 - 27, { font: disp(28), color: env.fg, align: 'right' });
            text(ctx, v.name, x, y + size / 2 - 22, { font: txt(800, 17), color: env.fg, width: PAD + CW - x - cw - 10 });
            const bw = (PAD + CW - x) * (v.count / max) * out3(prog(t, 0.6 + i * 0.14, 0.8));
            if (bw > 0.5) {
                ctx.fillStyle = v.new ? PINK : env.fg;
                rrect(ctx, x, y + size / 2 + 6, bw, 10, 5);
                ctx.fill();
            }
            const badge = v.new ? pop(prog(t, 1.6, 0.4)) : 0;
            if (badge > 0) {
                ctx.font = disp(15);
                const label = up(card.new_label);
                const w = ctx.measureText(label).width + 16;
                const bx = PAD + CW - 46 - w;
                about(ctx, bx + w / 2, y + 4, badge, 6, () => {
                    ctx.fillStyle = PINK;
                    rrect(ctx, bx, y - 8, w, 25, 3);
                    ctx.fill();
                    ctx.strokeStyle = INK;
                    ctx.lineWidth = 2;
                    ctx.stroke();
                    text(ctx, label, bx + 8, y - 3, { font: disp(15), color: INK });
                });
            }
        });
    },

    genres(ctx, card, t, env) {
        // the equaliser behind
        ctx.save();
        ctx.globalAlpha = 0.28;
        const eq = ctx.createLinearGradient(0, LH * 0.38, 0, LH);
        eq.addColorStop(0, PINK);
        eq.addColorStop(1, BLUE);
        ctx.fillStyle = eq;
        const bw = (LW - 16 - 19 * 5) / 20;
        for (let k = 0; k < 20; k++) {
            const a = 0.12 + noise(k) * 0.3;
            const b = 0.5 + noise(k + 40) * 0.5;
            const period = 0.45 + noise(k + 80) * 0.6;
            const h = LH * 0.62 * (a + (b - a) * (0.5 - 0.5 * Math.cos((t * Math.PI * 2) / period)));
            rrect(ctx, 8 + k * (bw + 5), LH - h, bw, h + 4, 3);
            ctx.fill();
        }
        ctx.restore();

        const top = head(ctx, card, t, env, { label: PINK, title: YEL }) + 18;
        const pal = [
            [PINK, INK],
            [BLUE, PAPER],
            [YEL, INK],
            [PAPER, INK],
        ];
        const tags = card.tags || [];
        const max = Math.max(1, ...tags.map(([, n]) => n));
        const chips = tags.map(([name, n], i) => {
            const fs = Math.round(15 + Math.sqrt(n / max) * 28);
            ctx.font = disp(fs);
            const label = fit(ctx, up(name), CW - 60);
            const lw = ctx.measureText(label + ' ').width;
            ctx.font = disp(fs * 0.55);
            const count = fmt(n);
            return { label, count, fs, lw, w: lw + ctx.measureText(count).width + 22, h: Math.round(fs * 1.2) + 8, i };
        });
        const rows = [[]];
        let width = 0;
        chips.forEach((chip) => {
            if (width && width + chip.w > CW) {
                rows.push([]);
                width = 0;
            }
            rows[rows.length - 1].push(chip);
            width += chip.w + 9;
        });
        // from the bottom up, as many rows as fit
        let y = BOT;
        const placed = [];
        for (let r = rows.length - 1; r >= 0; r--) placed.unshift(rows[r]);
        let height = placed.reduce((sum, row) => sum + Math.max(...row.map((c) => c.h)) + 9, -9);
        while (placed.length > 1 && height > BOT - top) {
            const gone = placed.pop();
            height -= Math.max(...gone.map((c) => c.h)) + 9;
        }
        y = BOT - height;
        placed.forEach((row) => {
            const rowH = Math.max(...row.map((c) => c.h));
            let x = PAD;
            row.forEach((chip) => {
                const p = prog(t, 0.4 + chip.i * 0.09, 0.45);
                if (p > 0) {
                    const [bg, fg] = pal[chip.i % 4];
                    const rot = noise(chip.i + 7) * 8 - 4;
                    const e = out3(p);
                    const cy = y + rowH - chip.h;
                    ctx.save();
                    ctx.globalAlpha *= clamp(p / 0.6);
                    ctx.translate(0, -36 * (1 - e));
                    about(ctx, x + chip.w / 2, cy + chip.h / 2, 1.5 - 0.5 * e, rot * (4 * e - 3), () => {
                        ctx.fillStyle = '#000';
                        rrect(ctx, x + 4, cy + 4, chip.w + 2, chip.h + 2, 8);
                        ctx.fill();
                        ctx.fillStyle = INK;
                        rrect(ctx, x - 2, cy - 2, chip.w + 4, chip.h + 4, 9);
                        ctx.fill();
                        ctx.fillStyle = bg;
                        rrect(ctx, x, cy, chip.w, chip.h, 7);
                        ctx.fill();
                        text(ctx, chip.label, x + 11, cy + 4 + chip.fs * 0.1, { font: disp(chip.fs), color: fg });
                        text(ctx, chip.count, x + 11 + chip.lw, cy + 4 + chip.fs * 0.5, { font: disp(chip.fs * 0.55), color: fg });
                    });
                    ctx.restore();
                }
                x += chip.w + 9;
            });
            y += rowH + 9;
        });
    },

    act(ctx, card, t, env) {
        rise(ctx, t, 0.1, () => text(ctx, card.label, PAD, TOP, { font: txt(800, 14), color: env.fg, width: CW }));
        const runners = card.runners || [];
        const w = CW * (runners.length || card.me ? 0.8 : 0.88);
        const h = (w - 10) * 0.8 + 10;
        const x = (LW - w) / 2;
        const y = TOP + 44;
        about(ctx, LW / 2, y + h / 2, 1, -3, () => {
            ctx.fillStyle = 'rgba(0,0,0,.25)';
            ctx.fillRect(x, y + 8, w, h);
            ctx.fillStyle = PAPER;
            ctx.fillRect(x, y, w, h);
            pic(ctx, env, env.imgs.get(card.img) ? card.img : card.thumb, card.name, x + 5, y + 5, w - 10, h - 10);
            // the ink that wipes off the photo
            const wipe = inOut(prog(t, 0.5, 0.7));
            if (wipe < 1) {
                ctx.fillStyle = INK;
                ctx.fillRect(x + 5 + (w - 10) * wipe, y + 5, (w - 10) * (1 - wipe), h - 10);
            }
            const s = pop(prog(t, 1.2, 0.45));
            if (s > 0) {
                ctx.font = disp(34);
                const count = ` ×${fmt(card.count)}`;
                const label = fit(ctx, card.name, w - 28 - ctx.measureText(count).width) + count;
                const tw = ctx.measureText(label).width + 28;
                const tx = x + w + 10 - tw;
                const ty = y + h + 16 - 48;
                about(ctx, tx + tw / 2, ty + 24, s, 5, () => {
                    ctx.fillStyle = INK;
                    rrect(ctx, tx - 3, ty - 3, tw + 6, 54, 6);
                    ctx.fill();
                    ctx.fillStyle = YEL;
                    rrect(ctx, tx, ty, tw, 48, 4);
                    ctx.fill();
                    text(ctx, label, tx + 14, ty + 8, { font: disp(34), color: INK });
                });
            }
        });
        const after = lede(ctx, card.lede, t, 1, y + h + 34, env);

        let bottom = BOT;
        if (card.me) {
            bottom = BOT - 58;
            rise(ctx, t, 2.1, () => {
                ctx.fillStyle = INK;
                rrect(ctx, PAD, bottom, CW, 58, 29);
                ctx.fill();
                if (env.imgs.get(card.me.img)) {
                    pic(ctx, env, card.me.img, '', PAD + 8, bottom + 8, 42, 42, 21);
                } else {
                    ctx.fillStyle = PINK;
                    ctx.beginPath();
                    ctx.arc(PAD + 29, bottom + 29, 21, 0, Math.PI * 2);
                    ctx.fill();
                }
                ctx.font = txt(700, 14);
                const lines = wrap(ctx, card.me.text, CW - 62 - 18, 2);
                lines.forEach((line, k) => text(ctx, line, PAD + 62, bottom + 29 - lines.length * 9 + k * 18 + 2, { font: txt(700, 14), color: PAPER }));
            });
            bottom -= 14;
        }
        if (!runners.length) return;
        const cols = Math.max(3, runners.length);
        const colW = (CW - (cols - 1) * 10) / cols;
        const size = Math.min(colW, bottom - after - 18 - 48);
        if (size < 24) return;
        const fy = after + 18 + (bottom - after - 18 - size - 48) / 2;
        runners.forEach((a, i) => {
            const cx = PAD + i * (colW + 10) + colW / 2;
            const s = pop(prog(t, 1.4 + i * 0.12, 0.45));
            if (s > 0) {
                about(ctx, cx, fy + size / 2, s, 0, () => {
                    ctx.fillStyle = INK;
                    ctx.beginPath();
                    ctx.arc(cx, fy + size / 2, size / 2 + 3, 0, Math.PI * 2);
                    ctx.fill();
                    pic(ctx, env, a.img, a.name, cx - size / 2, fy, size, size, size / 2);
                });
            }
            rise(ctx, t, 1.6 + i * 0.12, () => text(ctx, fmt(a.count), cx, fy + size + 8, { font: disp(22), color: env.fg, align: 'center' }));
            text(ctx, a.name, cx, fy + size + 32, { font: txt(700, 12), color: env.fg, align: 'center', width: colW });
        });
    },

    week(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const days = card.days || [];
        const stub = card.stub || 'Usual start';
        const stubTop = BOT - 50;
        rise(ctx, t, 1.9, () => {
            ctx.font = disp(30);
            const vw = ctx.measureText(String(card.usual ?? '')).width;
            ctx.font = txt(800, 16);
            const lw = ctx.measureText(stub).width;
            ctx.fillStyle = YEL;
            rrect(ctx, PAD, stubTop, lw + vw + 50, 50, 6);
            ctx.fill();
            ctx.strokeStyle = INK;
            ctx.lineWidth = 3;
            ctx.setLineDash([7, 5]);
            ctx.beginPath();
            ctx.moveTo(PAD + 1.5, stubTop);
            ctx.lineTo(PAD + 1.5, stubTop + 50);
            ctx.stroke();
            ctx.setLineDash([]);
            text(ctx, stub, PAD + 18, stubTop + 17, { font: txt(800, 16), color: INK });
            text(ctx, card.usual, PAD + 32 + lw, stubTop + 10, { font: disp(30), color: INK });
        });
        if (!days.length) return;
        const base = stubTop - 14 - 24;
        const room = base - top - 34;
        const max = Math.max(1, ...days.map(([, n]) => n));
        const colW = (CW - (days.length - 1) * 8) / days.length;
        days.forEach(([d, n], i) => {
            const hi = i === card.top;
            const x = PAD + i * (colW + 8);
            const h = Math.max(2, (n / max) * room * 0.92) * out3(prog(t, hi ? 1.1 : 0.5 + i * 0.1, 0.7));
            ctx.save();
            if (hi && t > 1.8) {
                ctx.shadowColor = 'rgba(255,225,77,.75)';
                ctx.shadowBlur = 60 * (0.5 - 0.5 * Math.cos(((t - 1.8) * Math.PI * 2) / 0.98));
            }
            ctx.fillStyle = hi ? YEL : PAPER;
            rrect(ctx, x, base - h, colW, h, Math.min(5, h / 2));
            ctx.fill();
            ctx.restore();
            text(ctx, fmt(n), x + colW / 2, base - h - 30, { font: disp(24), color: env.fg, align: 'center' });
            text(ctx, d, x + colW / 2, base + 8, { font: txt(800, 13), color: env.fg, align: 'center' });
        });
    },

    quiet(ctx, card, t, env) {
        listed(ctx, card, t, env, 0.38, 0.21, 1);
    },

    ahead(ctx, card, t, env) {
        listed(ctx, card, t, env, 0.23, 0.46, 1.2);
    },

    built(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const marquee = atLeast(loaded(card.flyers, env), 8);
        let bottom = BOT;
        if (marquee.length) {
            bottom = BOT - 84;
            rise(ctx, t, 1.2, () => {
                const span = marquee.length * 94;
                const shift = (t * 26) % span;
                for (let i = 0; i * 94 - shift < LW; i++) {
                    const x = i * 94 - shift;
                    if (x < -94) continue;
                    ctx.fillStyle = INK;
                    rrect(ctx, x - 3, bottom - 3, 90, 90, 5);
                    ctx.fill();
                    pic(ctx, env, marquee[i % marquee.length], '', x, bottom, 84, 84, 3);
                }
            });
            bottom -= 14;
        }
        const stats = (card.stats || []).slice(0, Math.max(2, Math.floor((bottom - top + 12) / 92) * 2));
        const height = Math.ceil(stats.length / 2) * 92 - 12;
        statGrid(ctx, stats, PAD, top + Math.max(0, (bottom - top - height) / 2), CW, env.fg, t, 0.5, (n, k) => counted(n, t, 0.5 + k * 0.12));
    },

    spike(ctx, card, t, env) {
        let y = TOP;
        rise(ctx, t, 0.1, () => text(ctx, card.label, PAD, y, { font: txt(800, 14), color: PINK, width: CW }));
        y += 28;
        ctx.font = disp(50);
        const title = wrap(ctx, up(card.title), CW, 2);
        rise(ctx, t, 0.15, () => title.forEach((line, k) => text(ctx, line, PAD, y + k * 44, { font: disp(50), color: env.fg })));
        y += title.length * 44 + 4;
        if (card.dig) {
            const top = y + 12;
            rise(ctx, t, 0.3, () => {
                text(ctx, 'Digging back to', PAD, top + 13, { font: txt(800, 16), color: env.fg });
                const lw = ctx.measureText('Digging back to').width;
                const yr = String(Math.round(card.dig.from + (card.dig.to - card.dig.from) * out3(prog(t, 0.4, 2.6))));
                ctx.font = disp(36);
                const w = ctx.measureText(yr).width + 20;
                ctx.fillStyle = YEL;
                rrect(ctx, PAD + lw + 10, top, w, 44, 4);
                ctx.fill();
                text(ctx, yr, PAD + lw + 20, top + 5, { font: disp(36), color: INK });
            });
            y = top + 44;
        }
        const numTop = y + 12;
        rise(ctx, t, 0.4, () => text(ctx, counted(card.count, t), PAD, numTop, { font: disp(130), color: YEL, width: CW }));
        y = lede(ctx, card.lede, t, 0.6, numTop + 126, env);
        const days = card.days || [];
        const top = y + 18 + 20;
        const base = BOT - 24;
        if (!days.length || base - top < 40) return;
        const max = Math.max(1, ...days.map(([, n]) => n));
        const colW = (CW - (days.length - 1) * 10) / days.length;
        days.forEach(([d, n], i) => {
            const x = PAD + i * (colW + 10);
            const h = Math.max(2, (n / max) * (base - top)) * out3(prog(t, 0.8 + i * 0.18, 0.9));
            ctx.fillStyle = PINK;
            rrect(ctx, x, base - h, colW, h, Math.min(4, h / 2));
            ctx.fill();
            text(ctx, fmt(n), x + colW / 2, base - h - 20, { font: txt(700, 13), color: env.fg, align: 'center', width: colW + 8 });
            text(ctx, d, x + colW / 2, base + 8, { font: txt(700, 13), color: env.fg, align: 'center', width: colW + 8 });
        });
    },

    clock(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const bottom = foot(ctx, card.foot, t, 2.4, env) - 14;
        const hours = card.hours || [];
        const size = Math.min(360, CW, bottom - top);
        if (size < 80 || !hours.length) return;
        const max = Math.max(1, ...hours);
        const r0 = 36;
        const r1 = 108;
        ctx.save();
        ctx.translate((LW - size) / 2, top + (bottom - top - size) / 2);
        ctx.scale(size / 320, size / 320);
        ctx.translate(10, 10);
        hours.forEach((v, h) => {
            const s = pop(prog(t, 0.4 + h * 0.04, 0.5));
            if (s <= 0) return;
            const a0 = (h / 24) * 2 * Math.PI - Math.PI / 2 + 0.02;
            const a1 = ((h + 1) / 24) * 2 * Math.PI - Math.PI / 2 - 0.02;
            const r = r0 + (r1 - r0) * Math.sqrt(v / max);
            about(ctx, 150, 150, s, 0, () => {
                ctx.fillStyle = h === card.peak ? PINK : h < 5 ? BLUE : INK;
                ctx.beginPath();
                ctx.arc(150, 150, r, a0, a1);
                ctx.arc(150, 150, r0, a1, a0, true);
                ctx.closePath();
                ctx.fill();
            });
        });
        ctx.strokeStyle = 'rgba(15,12,20,.15)';
        ctx.lineWidth = 1;
        ctx.setLineDash([2, 6]);
        ctx.beginPath();
        ctx.arc(150, 150, r1 + 4, 0, Math.PI * 2);
        ctx.stroke();
        ctx.setLineDash([]);
        [
            ['MIDNIGHT', 0, 130],
            ['6 AM', 6, 136],
            ['NOON', 12, 132],
            ['6 PM', 18, 136],
        ].forEach(([label, h, rr]) => {
            const a = (h / 24) * 2 * Math.PI - Math.PI / 2;
            text(ctx, label, 150 + rr * Math.cos(a), 150 + rr * Math.sin(a) - 7, { font: txt(800, 12), color: INK, align: 'center' });
        });
        // the hand sweeps round to the middle of the peak hour
        const turn = ((card.peak + 0.5) / 24) * 360 * inOut(prog(t, 1.4, 1.8));
        about(ctx, 150, 150, 1, turn, () => {
            ctx.lineCap = 'round';
            [
                [YEL, 8],
                [INK, 2.5],
            ].forEach(([color, width]) => {
                ctx.strokeStyle = color;
                ctx.lineWidth = width;
                ctx.beginPath();
                ctx.moveTo(150, 150);
                ctx.lineTo(150, 150 - r1 - 6);
                ctx.stroke();
            });
            ctx.lineCap = 'butt';
        });
        ctx.fillStyle = PAPER;
        ctx.beginPath();
        ctx.arc(150, 150, 31, 0, Math.PI * 2);
        ctx.fill();
        ctx.strokeStyle = INK;
        ctx.lineWidth = 2;
        ctx.stroke();
        text(ctx, 'peak', 150, 135, { font: txt(400, 12), color: INK, align: 'center' });
        const peak = String(card.peak_label ?? '');
        text(ctx, peak, 150, 149, { font: txt(800, peak.length > 5 ? 12 : 16), color: PINK, align: 'center' });
        ctx.restore();
    },

    months(ctx, card, t, env) {
        let y = TOP;
        rise(ctx, t, 0.1, () => text(ctx, card.label, PAD, y, { font: txt(800, 14), color: env.fg, width: CW }));
        y += 26;
        if (card.count) {
            const at = y;
            rise(ctx, t, 0.2, () => text(ctx, counted(card.count, t), PAD, at, { font: disp(128), color: env.fg, width: CW }));
            y += 116;
        }
        ctx.font = disp(50);
        const title = wrap(ctx, up(card.title), CW, 2);
        const titleTop = y;
        rise(ctx, t, 0.3, () => title.forEach((line, k) => text(ctx, line, PAD, titleTop + k * 44, { font: disp(50), color: env.fg })));
        y += title.length * 44 + 14;
        if (card.lede) y = lede(ctx, card.lede, t, 0.5, y, env);

        const months = card.months || [];
        const top = y + 40;
        const base = BOT - 24;
        if (!months.length || base - top < 40) return;
        const max = Math.max(1, ...months.map(([, n]) => n));
        const colW = (CW - (months.length - 1) * 5) / months.length;
        months.forEach(([m, n], i) => {
            const hi = i === card.top;
            const x = PAD + i * (colW + 5);
            const h = Math.max(2, (n / max) * (base - top)) * out3(prog(t, 0.5 + i * 0.07, 0.7));
            ctx.save();
            ctx.globalAlpha *= hi ? 1 : 0.45;
            ctx.fillStyle = hi ? (env.bg === PINK ? YEL : PINK) : env.fg;
            rrect(ctx, x, base - h, colW, h, Math.min(4, h / 2));
            ctx.fill();
            ctx.restore();
            if (hi && h > 2) {
                ctx.strokeStyle = INK;
                ctx.lineWidth = 2;
                ctx.strokeRect(x - 1, base - h - 1, colW + 2, h + 1);
            }
            if (n) text(ctx, fmt(n), x + colW / 2, base - h - 20, { font: disp(15), color: env.fg, align: 'center' });
            text(ctx, m, x + colW / 2, base + 8, { font: txt(800, 12), color: env.fg, align: 'center' });
        });
    },

    roll(ctx, card, t, env) {
        const top = head(ctx, card, t, env) + 18;
        const names = card.names || [];
        const step = 38;
        const line = (name, k, y) => {
            ctx.save();
            if (k % 3 === 1) ctx.globalAlpha *= 0.62;
            text(ctx, up(name), PAD, y, { font: disp(31), color: env.fg, width: CW });
            ctx.restore();
        };
        if (names.length <= 9) {
            names.forEach((name, k) => rise(ctx, t, 0.5 + k * 0.08, () => line(name, k, top + k * step)));
            return;
        }
        // a long list scrolls up through the space under the heading
        const room = BOT - top;
        const span = names.length * step;
        const shift = ((env.at + t) * 34) % span;
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, top, LW, room);
        ctx.clip();
        ctx.globalAlpha *= out3(prog(t, 0.4, 0.6));
        for (let k = 0; k * step - shift < room; k++) {
            const y = top + k * step - shift;
            if (y > top - step) line(names[k % names.length], k % names.length, y);
        }
        ctx.restore();
    },

    summary(ctx, card, t, env) {
        const mosaic = atLeast(loaded(env.data.flyers, env), 60).slice(0, 60);
        if (mosaic.length) {
            ctx.save();
            ctx.globalAlpha = 0.3;
            about(ctx, LW / 2, LH / 2, 1.16, 6, () => {
                const size = (LW + 48 - 25) / 6;
                mosaic.forEach((src, i) => {
                    const img = env.imgs.get(src);
                    if (img) cover(ctx, img, -24 + (i % 6) * (size + 5), -24 + Math.floor(i / 6) * (size + 5), size, size);
                });
            });
            ctx.restore();
        }

        // from the bottom: the site's name, then the footnote
        text(ctx, 'ARCANE.CITY', PAD, BOT - 34, { font: disp(38), color: PINK });
        ctx.font = disp(38);
        const brand = ctx.measureText('ARCANE.CITY ').width;
        text(ctx, 'WRAPPED', PAD + brand, BOT - 34, { font: disp(38), color: PAPER });
        ctx.font = txt(500, 13);
        const note = wrap(ctx, card.foot, CW, 3);
        let noteTop = BOT - 34 - 14 - note.length * 18;
        rise(ctx, t, 1, () => {
            ctx.globalAlpha *= 0.85;
            note.forEach((line, k) => text(ctx, line, PAD, noteTop + k * 18, { font: txt(500, 13), color: PAPER }));
        });
        if (card.url) {
            // where the subject lives, so a shared video leads back somewhere
            noteTop -= 36;
            const where = noteTop;
            rise(ctx, t, 0.9, () => text(ctx, up(card.url), PAD, where, { font: disp(26), color: YEL, width: CW }));
        }

        const stats = (card.stats || []).slice(0, 8);
        const inner = CW - 40;
        const height = 18 + 24 + 12 + 16 + Math.ceil(stats.length / 2) * 92 - 12 + 20;
        const y = TOP + Math.max(0, (noteTop - 14 - TOP - height) / 2);
        const p = prog(t, 0.2, 0.6);
        if (p <= 0) return;
        const e = out3(p);
        ctx.save();
        ctx.globalAlpha *= clamp(p / 0.6);
        ctx.translate(0, -36 * (1 - e));
        about(ctx, LW / 2, y + height / 2, 1.5 - 0.5 * e, -2 * (4 * e - 3), () => {
            ctx.fillStyle = 'rgba(0,0,0,.33)';
            rrect(ctx, PAD, y + 12, CW, height, 12);
            ctx.fill();
            ctx.fillStyle = PAPER;
            rrect(ctx, PAD, y, CW, height, 12);
            ctx.fill();
            const ticket = up(card.ticket || 'Admit one');
            text(ctx, ticket, PAD + 20, y + 18, { font: disp(24), color: INK });
            const aw = ctx.measureText(ticket).width;
            text(ctx, card.who, PAD + 20 + inner, y + 26, { font: txt(700, 12), color: INK, align: 'right', width: inner - aw - 12 });
            ctx.strokeStyle = INK;
            ctx.lineWidth = 2;
            ctx.setLineDash([6, 5]);
            ctx.beginPath();
            ctx.moveTo(PAD + 20, y + 55);
            ctx.lineTo(PAD + 20 + inner, y + 55);
            ctx.stroke();
            ctx.setLineDash([]);
            statGrid(ctx, stats, PAD + 20, y + 70, inner, INK, t, null, (n) => String(n), 2);
        });
        ctx.restore();
    },
};

/** The two cards that are a row of flyers over a dated list. */
function listed(ctx, card, t, env, share, overlap, delay) {
    const top = head(ctx, card, t, env) + 18;
    const hasFlyers = (card.events || []).some((e) => e.img);
    const railH = hasFlyers ? CW * share + 18 : 0;
    const events = (card.events || []).slice(0, Math.max(1, Math.floor((BOT - top - railH) / 37)));
    const listTop = BOT - events.length * 37 + 8;
    if (hasFlyers) rail(ctx, env, events, t, listTop - railH, share, overlap, card.type === 'quiet' ? 20 : 60);
    dated(ctx, events, t, delay, listTop, env);
}

// ---------------------------------------------------------------- a frame

const textures = new Map();
/** The dotted print texture over every card, in the card's text colour. */
function texture(ctx, color) {
    if (!textures.has(color)) {
        const tile = document.createElement('canvas');
        tile.width = tile.height = 16;
        const c = tile.getContext('2d');
        c.globalAlpha = 0.1;
        c.fillStyle = color;
        c.beginPath();
        c.arc(8, 8, 2.6, 0, Math.PI * 2);
        c.fill();
        textures.set(color, tile);
    }
    return ctx.createPattern(textures.get(color), 'repeat');
}

function paintCard(ctx, scene, t, env) {
    const [bg, fg] = theme(scene.cls) || theme('k');
    ctx.fillStyle = bg;
    ctx.fillRect(0, 0, LW, LH);
    ctx.save();
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.fillStyle = texture(ctx, fg);
    ctx.fillRect(0, 0, WIDTH, HEIGHT);
    ctx.restore();
    ctx.save();
    CARDS[scene.card.type](ctx, scene.card, t, { ...env, bg, fg, at: scene.start });
    ctx.restore();
    return fg;
}

/** Can this card be drawn? */
export const drawable = (type) => Object.hasOwn(CARDS, type);

/** When each card starts and how long it stays, in seconds. */
export function timeline(scenes) {
    let start = 0;
    return scenes.map((scene, i) => {
        const seconds = i === scenes.length - 1 ? END_SECONDS : CARD_SECONDS;
        const timed = { ...scene, start, seconds };
        start += seconds;
        return timed;
    });
}

/**
 * Draw the video's frame at `time` seconds.
 *
 * @param {CanvasRenderingContext2D} ctx of a WIDTH x HEIGHT canvas
 * @param {Array} scenes from timeline()
 * @param {number} time
 * @param {{data: object, imgs: Map<string, HTMLImageElement>}} env
 * @returns {number} the index of the card on screen
 */
export function paint(ctx, scenes, time, env) {
    const last = scenes[scenes.length - 1];
    time = clamp(time, 0, last.start + last.seconds);
    PINK = /^#[0-9a-f]{6}$/i.test(env.data.accent || '') ? env.data.accent : '#ff3ea5';
    let i = scenes.findIndex((s) => time < s.start + s.seconds);
    if (i < 0) i = scenes.length - 1;
    const scene = scenes[i];
    const t = time - scene.start;

    ctx.setTransform(WIDTH / LW, 0, 0, HEIGHT / LH, 0, 0);
    ctx.globalAlpha = 1;
    let fg;
    // a new card wipes up over the one before it
    const wipe = i > 0 ? inOut(prog(t, 0, 0.6)) : 1;
    if (wipe < 1) {
        paintCard(ctx, scenes[i - 1], scenes[i - 1].seconds + t, env);
        ctx.save();
        ctx.beginPath();
        ctx.rect(0, LH * (1 - wipe), LW, LH * wipe);
        ctx.clip();
        fg = paintCard(ctx, scene, t, env);
        ctx.restore();
    } else {
        fg = paintCard(ctx, scene, t, env);
    }

    // the story's bar: a tick per card and the name
    const w = (LW - 28 - (scenes.length - 1) * 4) / scenes.length;
    scenes.forEach((s, k) => {
        const x = 14 + k * (w + 4);
        ctx.save();
        ctx.globalAlpha = 0.28;
        ctx.fillStyle = fg;
        rrect(ctx, x, 14, w, 3, 1.5);
        ctx.fill();
        ctx.restore();
        const done = k < i ? 1 : k === i ? t / s.seconds : 0;
        if (done > 0) {
            ctx.fillStyle = fg;
            rrect(ctx, x, 14, w * done, 3, 1.5);
            ctx.fill();
        }
    });
    text(ctx, 'arcane.city wrapped', 14, 30, { font: txt(800, 13), color: fg });
    return i;
}

// -------------------------------------------------------------- the photos

/** Every photo URL of a payload: the same keys App\Services\UserWrappedService::imageUrls() reads. */
export function imageUrls(data) {
    const urls = new Set();
    const walk = (value, key) => {
        if (typeof value === 'string') {
            if (key === 'img' || key === 'thumb' || key === 'flyers') urls.add(value);
        } else if (Array.isArray(value)) {
            value.forEach((v) => walk(v, key));
        } else if (value && typeof value === 'object') {
            Object.entries(value).forEach(([k, v]) => walk(v, k));
        }
    };
    walk(data, '');
    return [...urls].filter(Boolean);
}

/**
 * Load the payload's photos through the site, so the canvas stays recordable.
 * A photo that doesn't arrive is left out and drawn as its fallback.
 */
export async function loadImages(data, base, onProgress = () => {}) {
    const urls = imageUrls(data);
    const imgs = new Map();
    let done = 0;
    const load = (url) =>
        new Promise((resolve) => {
            const img = new Image();
            const finish = (ok) => {
                clearTimeout(timer);
                if (ok && img.naturalWidth) imgs.set(url, img);
                onProgress(++done, urls.length);
                resolve();
            };
            const timer = setTimeout(() => finish(false), 15000);
            img.onload = () => finish(true);
            img.onerror = () => finish(false);
            img.src = `${base}${base.includes('?') ? '&' : '?'}src=${encodeURIComponent(url)}`;
        });
    // a few at a time: each one is a request the site answers by fetching the photo
    const queue = [...urls];
    await Promise.all(
        Array.from({ length: 6 }, async () => {
            while (queue.length) await load(queue.shift());
        })
    );
    return imgs;
}

// ------------------------------------------------------------- the recorder

/** The best container this browser can record: MP4 where it can, since Instagram takes nothing else. */
export function videoType() {
    if (typeof MediaRecorder === 'undefined') return null;
    const types = [
        ['video/mp4;codecs=avc1.640028,mp4a.40.2', 'mp4'],
        ['video/mp4;codecs=avc1.4d0028,mp4a.40.2', 'mp4'],
        ['video/mp4', 'mp4'],
        ['video/webm;codecs=vp9,opus', 'webm'],
        ['video/webm;codecs=vp8,opus', 'webm'],
        ['video/webm', 'webm'],
    ];
    const found = types.find(([mime]) => MediaRecorder.isTypeSupported(mime));
    return found ? { mime: found[0], ext: found[1] } : null;
}

export const canRecord = () => typeof HTMLCanvasElement !== 'undefined' && 'captureStream' in HTMLCanvasElement.prototype && videoType() !== null;

/**
 * Play the video on the canvas once, recording it.
 *
 * @param {object} options
 * @param {HTMLCanvasElement} options.canvas WIDTH x HEIGHT, and on the page: a hidden canvas isn't repainted
 * @param {Array} options.scenes [{card, cls}] in story order
 * @param {object} options.data the payload
 * @param {Map} options.imgs from loadImages()
 * @param {MediaStream|null} options.audio the soundtrack, if there is one
 * @param {AbortSignal} options.signal stops the recording; the promise rejects with its reason
 * @param {(i: number) => void} options.onCard called as each card comes on, for its sound
 * @param {(left: number) => void} options.onProgress seconds left
 * @returns {Promise<{blob: Blob, ext: string, seconds: number}>}
 */
export function record({ canvas, scenes, data, imgs, audio, signal, onCard = () => {}, onProgress = () => {} }) {
    return new Promise((resolve, reject) => {
        const type = videoType();
        const timed = timeline(scenes);
        const total = timed[timed.length - 1].start + timed[timed.length - 1].seconds;
        const ctx = canvas.getContext('2d');
        const env = { data, imgs };
        const stream = canvas.captureStream(FPS);
        if (audio) audio.getAudioTracks().forEach((track) => stream.addTrack(track));

        let recorder;
        try {
            recorder = new MediaRecorder(stream, { mimeType: type.mime, videoBitsPerSecond: 8_000_000, audioBitsPerSecond: 160_000 });
        } catch (error) {
            reject(error);
            return;
        }
        const chunks = [];
        let frame = 0;
        let failed = null;
        const stop = () => {
            cancelAnimationFrame(frame);
            signal.removeEventListener('abort', abort);
            if (recorder.state !== 'inactive') recorder.stop();
            stream.getVideoTracks().forEach((track) => track.stop());
        };
        const abort = () => {
            failed = signal.reason ?? new Error('stopped');
            stop();
        };
        recorder.ondataavailable = (e) => {
            if (e.data.size) chunks.push(e.data);
        };
        recorder.onerror = (e) => {
            failed = e.error ?? new Error('The recorder failed.');
            stop();
        };
        recorder.onstop = () => {
            if (failed) reject(failed);
            else resolve({ blob: new Blob(chunks, { type: type.mime.split(';')[0] }), ext: type.ext, seconds: total });
        };
        if (signal.aborted) {
            reject(signal.reason ?? new Error('stopped'));
            return;
        }
        signal.addEventListener('abort', abort);

        let card = -1;
        let began = 0;
        const draw = (now) => {
            const time = (now - began) / 1000;
            const i = paint(ctx, timed, time, env);
            if (i !== card) {
                card = i;
                onCard(i);
            }
            onProgress(Math.max(0, Math.ceil(total - time)));
            if (time >= total) {
                // let the last frame reach the recorder before it stops
                setTimeout(stop, 200);
                return;
            }
            frame = requestAnimationFrame(draw);
        };
        paint(ctx, timed, 0, env);
        recorder.start(1000);
        began = performance.now();
        frame = requestAnimationFrame(draw);
    });
}
