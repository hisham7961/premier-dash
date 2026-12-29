/*
 * What a machine can fault on a page that is open.
 *
 * `judge` runs in the browser, on the page as it stands, so it holds everything it needs. It hands
 * back faults, and words in the other language for `words.mjs` to say whose they are. It decides
 * nothing that takes an eye: whether a page is good is for a person, and the pictures are for them.
 *
 * The contrast is that of WCAG 2.1 AA: 4.5 to 1, or 3 to 1 for text of 24 pixels, or of 18.66 in bold.
 * What is out of use, and what is drawn for its looks alone, is not asked for any.
 */

/** Put on every page before anything of its own: says in which component's file an element was written, and where it stands. */
export function whereabouts(marks) {
    globalThis.__whereOf = (el) => {
        let file = null;
        for (let at = el; at && file === null; at = at.parentElement) {
            // A component's outermost element carries its own mark before that of whoever placed it.
            const mark = at.getAttributeNames?.().map((name) => /^data-v-([0-9a-f]{8})$/.exec(name)?.[1]).find((one) => one && marks[one]);
            if (mark) file = marks[mark];
        }
        const name = (one) => one.tagName.toLowerCase() + [...one.classList].slice(0, 3).map((word) => `.${word}`).join('');
        const steps = [];
        for (let at = el; at && at !== document.body && steps.length < 3; at = at.parentElement) steps.unshift(name(at));

        return { file, at: steps.join(' > ') };
    };
    /** The files whose parts stand on the page now. One without a style of its own bears no mark and is not among them. */
    globalThis.__filesHere = () => [...new Set([...document.querySelectorAll('body *')].flatMap((el) => el.getAttributeNames().map((name) => (name.startsWith('data-v-') ? marks[name.slice(7, 15)] : null)).filter(Boolean)))];
}

export function judge({ locale, theme, phone, signs, aName, letters }) {
    const faults = [];
    const other = [];
    const shown = (el) => el.checkVisibility({ opacityProperty: true, visibilityProperty: true });
    const isDrawnOnly = (el) => el.closest('[aria-hidden="true"]') !== null;
    const styles = new Map();
    const styleOf = (el) => { if (!styles.has(el)) styles.set(el, getComputedStyle(el)); return styles.get(el); };
    /** The parts of a list that CSS separates by commas, some of which have commas of their own. */
    const listOf = (css) => css.match(/(?:[^,(]|\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\))+/g)?.map((one) => one.trim()) ?? [];

    const whereOf = globalThis.__whereOf;
    const say = (kind, what, el = null) => faults.push({ kind, what, ...(el ? whereOf(el) : { file: null, at: null }) });
    const cut = (text, length = 110) => (text.length > length ? `${text.slice(0, length)}…` : text);

    /* ── The page as a whole ────────────────────────────────────────────────────────────── */

    const root = document.documentElement;
    // A page that is in the other language as a whole is one fault, and its words are judged in that one.
    const spoken = letters[root.lang] ? root.lang : locale;
    const { mine, foreign } = letters[spoken];
    if (root.lang !== locale) say('language', `the page says it is in "${root.lang}"`);
    if (root.dir !== (spoken === 'ar' ? 'rtl' : 'ltr')) say('language', `the page runs "${root.dir}"`);
    if (root.dataset.theme && root.dataset.theme !== theme) say('theme', `the page is drawn in "${root.dataset.theme}"`);

    const headings = [...document.querySelectorAll('h1')].filter(shown);
    if (headings.length === 0) say('heading', 'no heading of the first level names the page');
    if (headings.length > 1) say('heading', `${headings.length} headings of the first level: ${headings.map((one) => `"${cut(one.textContent.trim(), 40)}"`).join(', ')}`, headings[1]);

    const wide = root.scrollWidth - window.innerWidth;
    if (wide > 1) {
        // What is fixed to the window, or scrolls in a box of its own, widens nothing, and neither does what lies before the start of a line.
        const held = (el) => {
            for (let at = el; at && at !== document.body; at = at.parentElement) if (styleOf(at).position === 'fixed' || (at !== el && styleOf(at).overflowX !== 'visible')) return true;
            return false;
        };
        const out = [...document.body.querySelectorAll('*')].filter((el) => {
            const box = el.getBoundingClientRect();
            return box.width > 0 && shown(el) && (root.dir === 'rtl' ? box.left < -1 : box.right > window.innerWidth + 1) && !held(el);
        });
        // The innermost of them is what pushes; those around it only follow.
        const pushes = out.find((el) => !out.some((inner) => inner !== el && el.contains(inner))) ?? null;
        say('width', `the page is ${wide}px wider than the window`, pushes);
    }

    const ids = new Map();
    for (const el of document.querySelectorAll('[id]')) ids.set(el.id, [...(ids.get(el.id) ?? []), el]);
    for (const [id, all] of ids) if (all.length > 1 && id !== '') say('name', `${all.length} elements have the id "${id}"`, all[1]);

    for (const image of document.images) if (image.complete && image.naturalWidth === 0 && shown(image)) say('picture', `a picture did not load: ${new URL(image.src).pathname}`, image);

    /* ── Colours ────────────────────────────────────────────────────────────────────────── */

    const brush = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d', { willReadFrequently: true });
    const known = new Map();

    /** Any colour CSS can write, as red, green, blue and how much of it covers what is behind. */
    function colour(css) {
        if (!known.has(css)) {
            const plain = /^rgba?\((\d+), (\d+), (\d+)(?:, ([\d.]+))?\)$/.exec(css);
            if (plain) {
                known.set(css, [Number(plain[1]), Number(plain[2]), Number(plain[3]), plain[4] === undefined ? 1 : Number(plain[4])]);
            } else {
                const covers = /\/\s*([\d.]+)(%?)\s*\)$/.exec(css);
                brush.clearRect(0, 0, 1, 1);
                brush.fillStyle = '#000';
                brush.fillStyle = css.replace(/\s*\/\s*[\d.]+%?\s*\)$/, ')');
                brush.fillRect(0, 0, 1, 1);
                const [red, green, blue, alpha] = brush.getImageData(0, 0, 1, 1).data;
                known.set(css, [red, green, blue, covers ? Number(covers[1]) / (covers[2] ? 100 : 1) : alpha / 255]);
            }
        }
        return known.get(css);
    }

    const over = ([r, g, b, a], [R, G, B]) => [r * a + R * (1 - a), g * a + G * (1 - a), b * a + B * (1 - a)];
    const light = ([r, g, b]) => [r, g, b].map((part) => part / 255).map((part) => (part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4))
        .reduce((sum, part, i) => sum + part * [0.2126, 0.7152, 0.0722][i], 0);
    const ratio = (one, two) => { const [a, b] = [light(one), light(two)].sort((x, y) => y - x); return (a + 0.05) / (b + 0.05); };
    const written = (rgb) => `#${rgb.slice(0, 3).map((part) => Math.round(part).toString(16).padStart(2, '0')).join('')}`;

    const grounded = new Map();
    /** The colour a straight gradient of a drawing has at a spot of the shape it fills. All of its colours where it is of another kind, for then the worst of them counts. */
    const stopAt = (el, what, stops, spot) => {
        const away = spot && what?.localName === 'linearGradient' && stops.length > 1 && ['gradientTransform', 'spreadMethod', 'href'].every((one) => !what.hasAttribute(one)) ? el.getScreenCTM() : null;
        if (!away) return stops;
        const isOfTheShape = what.gradientUnits.baseVal === 2;
        const ends = [what.x1, what.y1, what.x2, what.y2].map(({ baseVal: { unitType, valueInSpecifiedUnits: value } }) => (unitType === 1 ? value : unitType === 2 && isOfTheShape ? value / 100 : null));
        const box = el.getBBox();
        if (ends.includes(null) || (isOfTheShape && (box.width === 0 || box.height === 0))) return stops;
        const at = new DOMPoint(...spot).matrixTransform(away.inverse());
        const [x, y] = isOfTheShape ? [(at.x - box.x) / box.width, (at.y - box.y) / box.height] : [at.x, at.y];
        const [x1, y1, x2, y2] = ends;
        const far = ((x - x1) * (x2 - x1) + (y - y1) * (y2 - y1)) / Math.max(1e-9, (x2 - x1) ** 2 + (y2 - y1) ** 2);
        const places = [...what.querySelectorAll('stop')].map((one) => one.offset.baseVal);
        const next = places.findIndex((one) => one >= far);
        if (next <= 0) return [stops[next === 0 ? 0 : stops.length - 1]];
        const part = (far - places[next - 1]) / Math.max(1e-6, places[next] - places[next - 1]);

        return [stops[next].map((one, i) => stops[next - 1][i] + (one - stops[next - 1][i]) * part)];
    };
    /** What an svg is filled with: one colour, that of a gradient at the spot, or each of a pattern's and what is seen between them. */
    const fillsOf = (el, spot = null) => {
        const { fill, fillOpacity } = styleOf(el);
        if (fill === 'none') return [];
        const covers = (rgba, part) => [rgba[0], rgba[1], rgba[2], rgba[3] * part * Number(fillOpacity)];
        const named = /url\(["']?#([^"')]+)/.exec(fill);
        if (!named) return [covers(colour(fill), 1)];
        const what = document.getElementById(named[1]);
        const stops = [...what?.querySelectorAll('stop') ?? []].map((stop) => covers(colour(styleOf(stop).stopColor), Number(styleOf(stop).stopOpacity)));
        if (what?.localName !== 'pattern') return stopAt(el, what, stops, spot);

        return [...[...what.querySelectorAll('rect, path, circle')].flatMap((one) => (styleOf(one).fill.startsWith('url') || styleOf(one).fill === 'none' ? [] : [covers(colour(styleOf(one).fill), Number(styleOf(one).opacity))])), [0, 0, 0, 0]];
    };
    const laid = new Map();
    const marked = new Map();
    const colours = (image) => (image.match(/(?:rgba?|color|oklch|oklab|lab|lch|hsla?|hwb)\((?:[^()]|\([^()]*\))*\)/g) ?? []).map(colour);
    /** The colour a plain gradient of a box has at a spot. All of its colours where it is of another kind, for then the worst of them counts. */
    const colourAt = (image, { left, top, width, height }, x, y) => {
        const all = colours(image);
        const parts = /^linear-gradient\((.*)\)$/.exec(image) ? listOf(image.slice(16, -1)) : [];
        const turn = /^(-?[\d.]+)deg$/.exec(parts[0] ?? '')?.[1] ?? { 'to top': 0, 'to right': 90, 'to bottom': 180, 'to left': 270 }[parts[0]] ?? (/^to /.test(parts[0] ?? '') ? null : 180);
        const places = parts.slice(-all.length).map((one) => / (-?[\d.]+)%$/.exec(one)?.[1] ?? null);
        if (all.length < 2 || turn === null || parts.length < all.length || parts.some((one) => /px$/.test(one))) return all;
        const [sin, cos] = [Math.sin(turn * Math.PI / 180), Math.cos(turn * Math.PI / 180)];
        const at = 0.5 + ((x - left - width / 2) * sin - (y - top - height / 2) * cos) / (Math.abs(width * sin) + Math.abs(height * cos));
        const stands = places.map((one, i) => (one === null ? i / (all.length - 1) : Number(one) / 100));
        const next = stands.findIndex((one) => one >= at);
        if (next <= 0) return [all[next === 0 ? 0 : all.length - 1]];
        const far = (at - stands[next - 1]) / Math.max(1e-6, stands[next] - stands[next - 1]);

        return [all[next].map((part, i) => all[next - 1][i] + (part - all[next - 1][i]) * far)];
    };
    /** What is laid under its neighbours, as the mark that moves to the page that is open or the bar a share is written on: placed, coloured and without a word. */
    const laidIn = (parent) => {
        if (!laid.has(parent)) laid.set(parent, [...parent.children].filter((one) => styleOf(one).position === 'absolute' && one.textContent.trim() === '' && styleOf(one).visibility === 'visible').map((one) => {
            const [flat, part, box] = [colour(styleOf(one).backgroundColor), Number(styleOf(one).opacity), one.getBoundingClientRect()];
            const [sizes, repeats] = [listOf(styleOf(one).backgroundSize), listOf(styleOf(one).backgroundRepeat)];
            // A strip along an edge, as the line under the page that is open, lies under no word.
            const isStrip = (i) => /no-repeat/.test(repeats[i % repeats.length]) && /(^| )[\d.]+px/.test(sizes[i % sizes.length] ?? '');
            const images = listOf(styleOf(one).backgroundImage).filter((image, i) => image !== 'none' && !/^url\(/.test(image) && !isStrip(i)).reverse();
            const seen = (x, y) => images.reduce((under, image) => colourAt(image, box, x, y).flatMap((at) => under.map((below) => (at[3] === 1 ? at : below[3] === 0 ? at : [...over(at, below), 1]))), [flat]).slice(0, 12).map(([r, g, b, a]) => [r, g, b, a * part]);

            return [seen, box, one, flat[3] > 0 || images.length > 0];
        }).filter(([, , , isSeen]) => isSeen));

        return laid.get(parent);
    };
    /** Where the words of an element stand: at both their ends and in their middle, so that a word that runs off what lies under it is judged against both. */
    const spotsOf = (el) => {
        const own = [...el.childNodes].filter((one) => one.nodeType === Node.TEXT_NODE && one.data.trim() !== '');
        const boxes = own.length === 0 ? [el.getBoundingClientRect()] : own.flatMap((one) => { const range = document.createRange(); range.selectNodeContents(one); return [...range.getClientRects()]; });

        return boxes.filter(({ width }) => width > 0).slice(0, 4).flatMap(({ left, right, top, bottom }) => [left + Math.min(1, (right - left) / 4), (left + right) / 2, right - Math.min(1, (right - left) / 4)].map((x) => [x, (top + bottom) / 2]));
    };
    /** What a drawing paints under a word of its own, spot by spot: the shapes that come before it and are filled there, the last of them on top. */
    const paintedUnder = (word, grounds) => {
        // A word with a rim of its own is read against the rim.
        const rim = styleOf(word);
        if (/^stroke/.test(rim.paintOrder) && rim.stroke !== 'none' && !rim.stroke.startsWith('url') && parseFloat(rim.strokeWidth) >= 3) return grounds.map((ground) => over(colour(rim.stroke), ground));
        const svg = word.ownerSVGElement;
        const shapes = [...svg.querySelectorAll('rect, path, circle, ellipse, polygon')].filter((one) => one.compareDocumentPosition(word) & Node.DOCUMENT_POSITION_FOLLOWING && !one.closest('defs, pattern, clipPath, mask, symbol') && shown(one));
        const seen = spotsOf(word).flatMap(([x, y]) => shapes.reduce((under, one) => {
            const away = one.getScreenCTM();
            const fills = away === null || !one.isPointInFill(new DOMPoint(x, y).matrixTransform(away.inverse())) ? [] : fillsOf(one, [x, y]);
            const part = fills.length === 0 ? 0 : fadedIn(one, svg);

            return fills.length === 0 ? under : fills.flatMap((fill) => under.map((below) => over([fill[0], fill[1], fill[2], fill[3] * part], below))).slice(0, 24);
        }, grounds));

        return seen.length > 0 ? [...new Map(seen.map((one) => [written(one), one])).values()] : grounds;
    };
    const fadedIn = (el, svg) => { let part = 1; for (let at = el; at && at !== svg; at = at.parentElement) part *= Number(styleOf(at).opacity); return part; };

    /** The shape a piece draws under everything in it, where it is no plain box: the path, and the colours it is filled with. */
    const drawn = new Map();
    const drawnIn = (el) => {
        if (!drawn.has(el)) {
            const path = [...el.children].find((one) => one.localName === 'svg' && styleOf(one).position === 'absolute' && Number(styleOf(one).zIndex) < 0)?.querySelector('path') ?? null;
            const fill = path && /url\(["']?#([^"')]+)/.exec(styleOf(path).fill);
            const stops = fill ? [...document.getElementById(fill[1])?.querySelectorAll('stop') ?? []].map((stop) => { const [r, g, b, a] = colour(styleOf(stop).stopColor); return [r, g, b, a * Number(styleOf(stop).stopOpacity)]; }) : path && styleOf(path).fill !== 'none' ? [colour(styleOf(path).fill)] : [];
            drawn.set(el, stops.length > 0 ? { path, stops } : null);
        }

        return drawn.get(el);
    };
    /** Whether the middle of an element lies on the shape: a way out may stand in a corner the piece gives away. */
    const isOn = (path, el) => {
        const [box, away] = [el.getBoundingClientRect(), path.getScreenCTM()];
        if (away === null || box.width === 0) return true;

        return path.isPointInFill(new DOMPoint(box.left + box.width / 2, box.top + box.height / 2).matrixTransform(away.inverse()));
    };

    /** Whether something is laid under any of those an element stands in: what is behind its words then depends on where they stand. */
    const isLaidUnder = (el) => {
        if (!el.parentElement) return false;
        if (!marked.has(el)) marked.set(el, laidIn(el.parentElement).some(([, , one]) => one !== el) || isLaidUnder(el.parentElement));

        return marked.get(el);
    };

    /** What can be painted behind the words of an element, looked for in it and in whatever it stands in: one colour, or each of a gradient's. Null over a picture. */
    function behind(el, words = el) {
        if (!el) return [theme === 'dark' ? [18, 18, 18] : [255, 255, 255]];
        if (grounded.has(el)) return grounded.get(el);
        const style = styleOf(el);
        const [flat, images] = [colour(style.backgroundColor), listOf(style.backgroundImage).filter((one) => one !== 'none')];
        // The ground of what stands on nothing of its own is that of whatever it stands in.
        const under = flat[3] < 1 && el.parentElement ? drawnIn(el.parentElement) : null;
        let grounds = flat[3] === 1 ? [flat] : behind(under && !isOn(under.path, el) ? el.parentElement.parentElement : el.parentElement, words);
        if (flat[3] < 1 && grounds !== null && el.parentElement) {
            const marks = laidIn(el.parentElement).filter(([, , one]) => one !== el);
            const spots = marks.length > 0 ? spotsOf(words) : [];
            if (spots.length > 0) {
                const seen = spots.flatMap(([x, y]) => marks.reduce((under, [fills, { left, right, top, bottom }]) => (x > left && x < right && y > top && y < bottom ? fills(x, y).flatMap((fill) => under.map((ground) => over(fill, ground))) : under), grounds));
                grounds = [...new Map(seen.map((one) => [written(one), one])).values()].slice(0, 24);
            }
        }
        if (grounds !== null && flat[3] > 0 && flat[3] < 1) grounds = grounds.map((ground) => over(flat, ground));
        const sizes = listOf(style.backgroundSize);
        for (const [i, image] of [...images.entries()].reverse()) {
            // A strip at an edge, as a shadow that says there is more to scroll to, is under no word.
            const size = sizes[i % Math.max(sizes.length, 1)] ?? 'auto';
            if (/^\d+(\.\d+)?px/.test(size) && parseFloat(size) < el.clientWidth * 0.8) continue;
            if (/^url\(/.test(image)) { grounds = null; break; }
            const stops = (image.match(/(?:rgba?|color|oklch|oklab|lab|lch|hsla?|hwb)\((?:[^()]|\([^()]*\))*\)/g) ?? []).map(colour);
            if (stops.length > 0 && grounds !== null) grounds = stops.flatMap((one) => grounds.map((ground) => over(one, ground))).slice(0, 12);
        }
        const shape = drawnIn(el);
        if (shape && grounds !== null) grounds = shape.stops.flatMap((one) => grounds.map((ground) => over(one, ground))).slice(0, 12);
        if (!isLaidUnder(el)) grounded.set(el, grounds);

        return grounds;
    }

    const faded = (el) => { let part = 1; for (let at = el; at; at = at.parentElement) part *= Number(styleOf(at).opacity); return part; };
    const outOfUse = (el) => el.closest(':disabled, [aria-disabled="true"]') !== null
        || [...(el.closest('label')?.querySelectorAll('input, select, textarea') ?? [])].some((one) => one.disabled);

    function contrast(el, text, css, style) {
        if (isDrawnOnly(el) || outOfUse(el) || !/[\p{L}\p{N}]/u.test(text)) return;
        const ink = colour(css);
        const inDrawing = ['text', 'tspan'].includes(el.localName);
        const around = behind(inDrawing ? el.ownerSVGElement : el);
        if (around === null || ink[3] === 0) return;
        const grounds = inDrawing ? paintedUnder(el, around) : around;
        const seen = [ink[0], ink[1], ink[2], ink[3] * faded(el)];
        const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && Number(style.fontWeight) >= 700);
        const asked = large ? 3 : 4.5;
        const [worst, ground] = grounds.map((one) => [ratio(over(seen, one), one), one]).sort((a, b) => a[0] - b[0])[0];
        if (worst < asked - 0.005) {
            say('contrast', `${Math.floor(worst * 100) / 100} to 1 where ${asked} is asked, ${written(over(seen, ground))} on ${written(ground)}${grounds.length > 1 ? ', at the worst place of a gradient' : ''}: "${cut(text, 50)}"`, el);
        }
    }

    /* ── Words ──────────────────────────────────────────────────────────────────────────── */

    const clean = (text) => text.replace(/[\u200e\u200f\u202a-\u202e\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
    const asCode = 'code, pre, kbd, samp, .mono, [data-code]';

    function words(text, el) {
        if (el.closest(asCode)) return;
        const found = signs.find(([kind, sign]) => sign.test(text) && !(['dictionary', 'code'].includes(kind) && aName.test(text)) && !(kind === 'style' && isDrawnOnly(el)));
        if (found) {
            say(found[0], `${found[2]}: "${cut(text)}"`, el);
            if (found[0] === 'dictionary') faults.at(-1).said = found[1].exec(text)[0];
        }
        // What is not in the page's own language is kept for whoever knows where each word came from,
        // but not where the page says itself that it is the name in the other language.
        if (/بالإنجليزي|بالعربي|\bin (English|Arabic)\b|\b(English|Arabic) (name|text|title)\b/i.test(calledBy(el))) return;
        // Nor where it says so to whoever listens, as over the two sides of a contract.
        const part = el.closest('[lang]');
        if (part !== root && letters[part?.lang] && part.lang !== spoken) return;
        for (const [run] of text.matchAll(foreign)) {
            if (/\p{L}{2,}/u.test(run)) other.push({ text: clean(run), within: text, alone: !mine.test(text), ...whereOf(el) });
        }
    }

    /** What stands beside a value to say what it is: the term of a list, the head of a column, the name of a field. */
    function calledBy(el) {
        const cell = el.closest('dd, td, label, li');
        const term = cell?.tagName === 'DD' ? cell.parentElement?.querySelector('dt') : cell?.tagName === 'LABEL' ? cell : null;

        return [term?.textContent, cell?.dataset?.label, el.closest('[aria-label]')?.getAttribute('aria-label')].filter(Boolean).join(' ');
    }

    /** What is there for somebody who listens has words, and no size. */
    const heard = new Map();
    function isHeard(el) {
        if (!el || el === document.body) return false;
        if (!heard.has(el)) {
            const [style, box] = [styleOf(el), el.getBoundingClientRect()];
            heard.set(el, ((box.width <= 1 || box.height <= 1) && style.overflowX !== 'visible') || /^inset\((?:50|100)%/.test(style.clipPath) || isHeard(el.parentElement));
        }
        return heard.get(el);
    }

    /** No standard names a size. Under this one an Arabic letter loses its dots. */
    const SMALLEST = 9;
    const boxes = [];
    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const line = document.createRange();
    while (walk.nextNode()) {
        const node = walk.currentNode;
        const el = node.parentElement;
        const text = clean(node.textContent);
        if (text === '' || !el || ['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE', 'OPTION', 'TITLE'].includes(el.tagName) || !shown(el)) continue;
        line.selectNodeContents(node);
        const rects = [...line.getClientRects()].filter((box) => box.width > 1 && box.height > 1);
        words(text, el);
        if (rects.length === 0 || isHeard(el)) continue;

        const style = styleOf(el);
        const css = el.closest('svg') ? style.fill : style.webkitTextFillColor || style.color;
        if (style.backgroundClip !== 'text' && !(el.closest('svg') && css === 'none')) contrast(el, text, css, style);
        const high = parseFloat(style.fontSize) * (el.ownerSVGElement ? Math.abs(el.getScreenCTM()?.d ?? 1) : 1);
        if (high < SMALLEST && /[\p{L}\p{N}]/u.test(text)) say('cut', `${Math.round(high * 10) / 10}px high, too small to read: "${cut(text, 50)}"`, el);
        if (!isDrawnOnly(el)) for (const box of rects) boxes.push({ el, text, box, style });
    }

    for (const field of document.querySelectorAll('input, textarea')) {
        if (!shown(field) || ['hidden', 'checkbox', 'radio', 'file', 'range', 'color'].includes(field.type)) continue;
        const text = clean(field.value || field.placeholder || '');
        if (text === '') continue;
        const style = field.value ? getComputedStyle(field) : getComputedStyle(field, '::placeholder');
        contrast(field, text, style.color, getComputedStyle(field));
        if (!field.value) words(text, field);
    }
    for (const el of document.querySelectorAll('[aria-label], [title], [alt]')) {
        if (!shown(el)) continue;
        // The exact name of a thing in the hint of its words is there for whoever has to look it up.
        const isLookedUp = /^[\w.:-]+$/.test(el.getAttribute('title')?.trim() ?? '') && clean(el.textContent) !== '';
        for (const name of ['aria-label', 'title', 'alt']) if (el.getAttribute(name)?.trim() && !(name === 'title' && isLookedUp)) words(clean(el.getAttribute(name)), el);
    }

    /* ── Words that cannot be read where they stand ─────────────────────────────────────── */

    const told = new Set();
    for (const { el, text, box } of boxes) {
        for (let at = el; at && at !== document.body; at = at.parentElement) {
            const style = styleOf(at);
            if (['auto', 'scroll'].includes(style.overflowX)) break;
            const room = at.getBoundingClientRect();
            const past = Math.max(box.right - room.right, room.left - box.left);
            const below = style.webkitLineClamp !== 'none' && at.scrollHeight > at.clientHeight + 2 && box.top >= room.bottom - 2;
            if ((['hidden', 'clip'].includes(style.overflowX) && at.scrollWidth > at.clientWidth + 1 && past > 2) || below) {
                const whole = at.closest('[title]')?.title || at.closest('[aria-label]')?.getAttribute('aria-label') || '';
                if (!clean(whole).includes(text) && !told.has(at)) { told.add(at); say('cut', `cut off, and said nowhere in full: "${cut(text)}"`, at); }
                break;
            }
            const framed = parseFloat(style.borderLeftWidth) + parseFloat(style.borderRightWidth) > 0 || colour(style.backgroundColor)[3] > 0.02;
            if (framed) {
                if (past > 2 && !told.has(at)) { told.add(at); say('cut', `runs ${Math.round(past)}px out of its box: "${cut(text)}"`, el); }
                break;
            }
        }
    }

    /** What of a box is seen through whatever round it cuts off or scrolls, or null where nothing is. */
    function inSight(el, { left, right, top, bottom }) {
        for (let at = el; at && at !== document.body; at = at.parentElement) {
            const style = styleOf(at);
            if (style.overflowX !== 'visible' || style.overflowY !== 'visible') {
                const room = at.getBoundingClientRect();
                [left, right, top, bottom] = [Math.max(left, room.left), Math.min(right, room.right), Math.max(top, room.top), Math.min(bottom, room.bottom)];
                if (right - left < 2 || bottom - top < 2) return null;
            }
            if (style.position === 'fixed') break;
        }
        return { left, right, top, bottom, height: bottom - top };
    }

    // Two texts on the same spot. Lines of one paragraph may touch, and what lies on top on purpose is a layer.
    const layer = (el) => { for (let at = el; at && at !== document.body; at = at.parentElement) if (['absolute', 'fixed', 'sticky'].includes(styleOf(at).position)) return at; return null; };
    const seen = boxes.map((one) => ({ ...one, box: inSight(one.el, one.box) })).filter(({ box }) => box !== null).sort((a, b) => a.box.top - b.box.top);
    for (let i = 0; i < seen.length; i++) {
        for (let j = i + 1; j < seen.length && seen[j].box.top < seen[i].box.bottom - 3; j++) {
            const [a, b] = [seen[i], seen[j]];
            if (a.el === b.el || a.el.contains(b.el) || b.el.contains(a.el) || told.has(b.el)) continue;
            const across = Math.min(a.box.right, b.box.right) - Math.max(a.box.left, b.box.left);
            const down = Math.min(a.box.bottom, b.box.bottom) - Math.max(a.box.top, b.box.top);
            if (across < 4 || down < Math.min(a.box.height, b.box.height) * 0.4 || layer(a.el) !== layer(b.el)) continue;
            told.add(b.el);
            say('cut', `"${cut(b.text, 40)}" is written over "${cut(a.text, 40)}"`, b.el);
        }
    }

    /* ── Hands ──────────────────────────────────────────────────────────────────────────── */

    const reached = 'a[href], button, input, select, textarea, summary, [tabindex]:not([tabindex="-1"]), [contenteditable="true"]';
    for (const el of document.querySelectorAll('body *')) {
        const listening = Object.getOwnPropertySymbols(el).find((one) => one.description === '_vei');
        if (listening && el[listening].onClick && styleOf(el).cursor === 'pointer' && !el.matches(reached) && !el.closest(reached) && !el.querySelector(reached) && shown(el)) {
            say('keyboard', `opens by a press of the mouse and by no key: "${cut(clean(el.textContent), 60)}"`, el);
        }
    }

    if (phone) {
        // 24 pixels each way, or so far from the next that a finger of 24 pixels meets one alone. A link inside a sentence is asked for neither.
        const targets = [...document.querySelectorAll('a[href], button, select, input:not([type="hidden"]), textarea, summary, [role="button"], [role="tab"], [role="switch"]')]
            .filter((el) => shown(el) && !isHeard(el) && !(el.tagName === 'A' && styleOf(el).display === 'inline'))
            .map((el) => {
                const { left, top, width, height } = ((el.matches('input[type="checkbox"], input[type="radio"]') && el.closest('label')) || el).getBoundingClientRect();
                return { el, left, top, width, height, x: left + width / 2, y: top + height / 2, small: width < 23.5 || height < 23.5 };
            })
            .filter(({ width, height }) => width > 1 && height > 1);
        // A menu or a form that is open lies over the page, and nobody presses what is beneath it.
        const layerOf = (el) => {
            for (let at = el; at && at !== document.body; at = at.parentElement) if (['fixed', 'sticky'].includes(styleOf(at).position) || (styleOf(at).position === 'absolute' && styleOf(at).zIndex !== 'auto')) return at;
            return null;
        };
        const from = (point, to) => (to.small ? Math.hypot(point.x - to.x, point.y - to.y) - 12
            : Math.hypot(Math.max(to.left - point.x, 0, point.x - to.left - to.width), Math.max(to.top - point.y, 0, point.y - to.top - to.height)));
        for (const one of targets.filter(({ small, el }) => small && !outOfUse(el))) {
            const next = targets.find((other) => other !== one && !other.el.contains(one.el) && !one.el.contains(other.el) && from(one, other) < 12 && layerOf(one.el) === layerOf(other.el));
            if (next) say('hand', `${Math.round(one.width)} by ${Math.round(one.height)} pixels, and too near to "${cut(clean(next.el.textContent || next.el.getAttribute('aria-label') || next.el.name || ''), 30)}" for a finger: "${cut(clean(one.el.textContent || one.el.getAttribute('aria-label') || one.el.name || one.el.type || ''), 40)}"`, one.el);
        }
    }

    /* ── What the page says of itself ───────────────────────────────────────────────────── */

    const said = [...document.querySelectorAll('.state__icon')].filter(shown).map((icon) => ({
        state: [...icon.classList].map((word) => /^state__icon--(\w+)$/.exec(word)?.[1]).find(Boolean) ?? 'unnamed',
        words: clean(icon.parentElement?.querySelector('.state__title')?.textContent ?? ''),
        ...whereOf(icon.parentElement ?? icon),
    }));

    return {
        faults,
        spoken,
        other,
        said,
        waits: [...document.querySelectorAll('[aria-busy="true"], .skeleton')].some(shown),
        heading: clean(headings[0]?.textContent ?? ''),
        window: clean(document.title),
        length: document.body.innerText.trim().length,
        tall: root.scrollHeight,
        links: [...new Set([...document.querySelectorAll('a[href]')].map((link) => link.getAttribute('href')).filter((href) => href?.startsWith('/')))],
        rows: document.querySelectorAll('tr.tr--link').length,
    };
}

/** What a program that reads the page aloud is given: every part that can be used has to have a name. */
export async function unnamed(page) {
    const NEED = new Set(['button', 'link', 'textbox', 'searchbox', 'combobox', 'listbox', 'checkbox', 'radio', 'switch', 'spinbutton', 'slider', 'tab', 'menuitem', 'dialog', 'alertdialog', 'image', 'img', 'progressbar', 'meter', 'DateTime', 'Date', 'InputTime']);
    const reader = await page.context().newCDPSession(page);
    const faults = [];

    try {
        const { nodes } = await reader.send('Accessibility.getFullAXTree');
        for (const { ignored, role, name, backendDOMNodeId } of nodes) {
            if (ignored || !NEED.has(role?.value) || (name?.value ?? '').trim() !== '' || backendDOMNodeId === undefined) continue;
            const { object } = await reader.send('DOM.resolveNode', { backendNodeId: backendDOMNodeId }).catch(() => ({}));
            if (!object?.objectId) continue;
            const { result } = await reader.send('Runtime.callFunctionOn', {
                objectId: object.objectId, returnByValue: true, functionDeclaration: 'function () { return this.nodeType === 1 ? globalThis.__whereOf(this) : null; }',
            });
            if (result?.value) faults.push({ kind: 'name', what: `a ${role.value} without a name`, ...result.value });
        }
    } finally {
        await reader.detach().catch(() => {});
    }

    return faults;
}
