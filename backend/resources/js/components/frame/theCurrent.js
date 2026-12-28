/*
 * The letter of the house, written by a current: threads in the hues of all its matters come in from the edge of the window, become
 * one water in the stem, go round the bowl once, pass behind the stem and leave as lime for what is asked. In a page that is read
 * from the left it runs the other way round, because what is asked stands on the other side. Nothing in it is a figure, so nothing
 * in it is as thick as anything: it is a sign, and hidden from whoever does not see it.
 *
 * `draw(canvas, { room, width, height, toLeft, shown, lit })` paints one moment of it. `shown` is how far it has come (0 to 1),
 * `lit` where the glint is, or null. The colours are the tokens', read from the element, so it is right in both themes.
 */
const THREADS = 15;
/* What each thread is before it is one with the rest: sold, in hand, people, late, goods, outside, running. */
const MATTERS = ['violet', 'violet', 'azure', 'sky', 'teal', 'orchid', 'orchid', 'coral', 'amber', 'coral', 'violet', 'azure', 'azure', 'teal', 'aqua'];

const ease = (x) => { const v = Math.max(0, Math.min(1, x)); return v * v * (3 - 2 * v); };
const rgbOf = (hex) => { const v = hex.trim().replace('#', ''); return [0, 2, 4].map((i) => parseInt(v.slice(i, i + 2), 16)); };
const mix = (a, b, x) => a.map((v, i) => v + (b[i] - v) * x);

/** The way the current goes: points an equal step apart, with the side each one faces and how far it is spread there. */
export function wayOf({ room, width, toLeft = true }) {
    const unit = Math.min(room.h * 0.70 / 530, room.w * 0.60 / 330);
    const [band, r] = [100 * unit, 115 * unit];
    // In a small window the words stand at the start, so the letter stands to the end of the middle.
    const aside = width < 620 ? -(toLeft ? 1 : -1) * room.w * 0.24 : 0;
    const xs = room.x + room.w / 2 - 65 * unit + aside;
    const yc = room.y + room.h / 2 - 100 * unit;
    const foot = yc + 330 * unit;
    const out = [];
    const put = (x, y, dx, dy, spread, part) => out.push({ x, y, nx: -dy, ny: dx, spread, part });
    const step = Math.max(3, unit * 6);

    // From the edge of the window: one long bend, wide as it comes and close as it rises.
    const turn = Math.max(r * 1.55, 90);
    const [sx, sy] = [width + 60, foot + turn];
    const bend = [[sx, sy], [xs + (sx - xs) * 0.42, sy + turn * 0.1], [xs, sy - turn * 0.02], [xs, foot]];
    const many = Math.max(40, Math.round(((sx - xs) + turn) / step));
    for (let i = 0; i < many; i += 1) {
        const [v, u] = [i / many, 1 - i / many];
        const at = (k) => u ** 3 * bend[0][k] + 3 * u * u * v * bend[1][k] + 3 * u * v * v * bend[2][k] + v ** 3 * bend[3][k];
        const by = (k) => 3 * u * u * (bend[1][k] - bend[0][k]) + 6 * u * v * (bend[2][k] - bend[1][k]) + 3 * v * v * (bend[3][k] - bend[2][k]);
        const [dx, dy] = [by(0), by(1)];
        const long = Math.hypot(dx, dy) || 1;
        put(at(0), at(1), dx / long, dy / long, 1, 'in');
    }
    for (let y = foot; y > yc; y -= step) put(xs, y, 0, -1, 0, 'stem');
    for (let a = Math.PI; a < Math.PI * 2.5; a += step / r) put(xs + r + r * Math.cos(a), yc + r * Math.sin(a), -Math.sin(a), Math.cos(a), 0, 'bowl');
    const end = xs - band / 2;
    for (let x = xs + r; x > end; x -= step) put(x, yc + r, -1, 0, 0, 'behind');
    for (let x = end; x > -60; x -= step) put(x, yc + r, -1, 0, 1, 'out');

    const [comes, goes] = [out.filter((p) => p.part === 'in').length, out.filter((p) => p.part === 'out').length];
    let [i, o] = [0, 0];
    for (const p of out) {
        if (p.part === 'in') { i += 1; p.spread = 1 - ease(i / comes); }
        else if (p.part === 'out') { o += 1; p.spread = ease((o / goes) * 1.15); }
    }

    return { points: out, band, unit, xs, yc };
}

export function draw(canvas, { room, width, height, toLeft, shown = 1, lit = null, ratio = 1 }) {
    const pen = canvas.getContext?.('2d');
    // A window that is not laid out yet has no room for it.
    if (!pen || !(width > 0 && height > 0 && room.w > 0)) return;
    const style = getComputedStyle(canvas);
    const hue = (name) => rgbOf(style.getPropertyValue(name) || '#2fd0bd');
    const light = style.getPropertyValue('--current-ground').trim() === 'light';
    const matter = MATTERS.map((name) => hue(`--${name}-${light ? 'b' : 'hue'}`));
    const stops = [['--teal-b', 0.3], ['--teal-a', 0.46], ['--aqua-b', 0.58], ['--lime-a', 0.74], [light ? '--lime-deep' : '--lime-b', 1]].map(([name, at]) => [hue(name), at]);
    const one = (at) => {
        const next = stops.findIndex(([, stop]) => stop >= at);
        if (next <= 0) return stops[next === 0 ? 0 : stops.length - 1][0];
        const [[a, x], [b, y]] = [stops[next - 1], stops[next]];

        return mix(a, b, (at - x) / (y - x));
    };
    const hueAt = (n, at) => mix(matter[n], one(at), ease((at - 0.24) / 0.3));

    canvas.width = Math.round(width * ratio);
    canvas.height = Math.round(height * ratio);
    pen.setTransform(ratio, 0, 0, ratio, 0, 0);
    pen.clearRect(0, 0, width, height);
    pen.lineCap = 'butt';

    const { points, band, unit, xs, yc } = wayOf({ room, width, toLeft });
    /** How far along the current a point is, whichever way it runs. */
    const along = (i) => (toLeft ? i : points.length - 1 - i) / points.length;
    const thread = band / THREADS;
    // Where the letter stands over the form, the greeting stands beside it, and the threads keep under its last line.
    const wide = Math.min(height * 0.5, band * (width < 1000 ? 2.5 : 4.4));

    /** One thread from one point to another, a little further than its end so that no seam shows. */
    const run = (first, until) => {
        for (let n = 0; n < THREADS; n += 1) {
            const across = (n + 0.5) / THREADS - 0.5;
            const place = (i) => {
                const p = points[i];
                const loose = across * (band + (wide - band) * p.spread);
                const wave = p.spread * Math.sin(i / 34 + n * 0.42) * band * (0.16 + 0.1 * Math.sin(n * 1.7));

                return [p.x + p.nx * (loose + wave), p.y + p.ny * (loose + wave)];
            };
            // Rounder towards its middle, as a rope of water is.
            const deep = 1 - Math.abs(across) * 2;
            for (let i = first; i < until - 1; i += 1) {
                const p = points[i];
                const at = along(i);
                if (at > shown) continue;
                let colour = hueAt(n, at);
                const relief = (n % 2 ? 0.05 : -0.05) + (deep - 0.5) * 0.26;
                colour = relief > 0 ? mix(colour, [255, 255, 255], relief * (1 - p.spread)) : mix(colour, [0, 24, 34], -relief * (1 - p.spread));
                const near = lit === null ? 0 : Math.max(0, 1 - Math.abs((at - lit) * points.length - across * 26) / 22);
                if (near > 0) colour = mix(colour, [255, 255, 255], near * 0.55);
                const [ax, ay] = place(i);
                const [bx, by] = place(Math.min(points.length - 1, i + 2));
                const edge = p.part === 'in' || p.part === 'out' ? Math.min(1, 1.05 - p.spread * (light ? 0.42 : 0.55)) : 1;
                pen.strokeStyle = `rgb(${colour.map(Math.round).join(' ')} / ${edge})`;
                pen.lineWidth = Math.max(1.3, (thread + 0.7) * (1 - p.spread) ** 1.6);
                pen.beginPath();
                pen.moveTo(ax, ay);
                pen.lineTo(bx, by);
                pen.stroke();
            }
            // The light that lies on it.
            if (n % 2 === 0) continue;
            pen.strokeStyle = `rgb(255 255 255 / ${light ? 0.3 : 0.24})`;
            pen.lineWidth = Math.max(0.6, unit * 0.9);
            pen.beginPath();
            for (let i = first; i < until; i += 1) {
                if (points[i].spread > 0.5 || along(i) > shown) continue;
                pen.lineTo(...place(i));
            }
            pen.stroke();
        }
    };

    const partAt = (part) => points.findIndex((p) => p.part === part);
    const behind = partAt('behind');

    // Its shade on what lies beneath, before anything of it.
    pen.save();
    pen.filter = `blur(${Math.round(unit * 26)}px)`;
    pen.strokeStyle = light ? 'rgb(20 24 40 / 0.24)' : 'rgb(0 0 0 / 0.7)';
    pen.lineWidth = band * 0.92;
    pen.beginPath();
    for (let i = partAt('stem'); i < behind; i += 1) if (along(i) <= shown) pen.lineTo(points[i].x + unit * 6, points[i].y + unit * 26);
    pen.stroke();
    pen.restore();

    // What passes behind comes first, then the letter over it with its shade.
    run(behind, points.length);
    if (along(behind) <= shown) {
        pen.save();
        pen.filter = `blur(${Math.round(unit * 12)}px)`;
        pen.strokeStyle = 'rgb(0 26 36 / 0.55)';
        pen.lineWidth = band * 1.04;
        pen.beginPath();
        pen.moveTo(xs, yc + band * 0.55);
        pen.lineTo(xs, yc + band * 1.85);
        pen.stroke();
        pen.restore();
    }
    run(0, behind + 1);
}

/** It comes once, the glint goes along it a few times, and then it is still. `stop()` ends it where it is whole. */
export function comeIn(canvas, asked, { still }) {
    if (still || typeof requestAnimationFrame === 'undefined') { draw(canvas, asked()); return () => {}; }
    const began = performance.now();
    let [frame, over] = [0, false];
    const [COMES, GLINT, TIMES] = [1500, 2600, 3];
    const tick = (now) => {
        if (over) return;
        const spent = now - began;
        const shown = 1 - (1 - Math.min(1, spent / COMES)) ** 3;
        const after = spent - COMES * 0.8;
        const lit = after > 0 && after < GLINT * TIMES ? ((after % GLINT) / GLINT) * 1.3 - 0.1 : null;
        draw(canvas, { ...asked(), shown, lit });
        if (after < GLINT * TIMES) frame = requestAnimationFrame(tick); else draw(canvas, asked());
    };
    frame = requestAnimationFrame(tick);

    return () => { over = true; cancelAnimationFrame(frame); };
}
