/*
 * Where a surface has one of the three shapes of the two other directions. The look that was settled takes them in where
 * they serve a page (`SYSTEM.md`, 28 December, 21:43), so they close and open nothing: they are counted for whoever judges.
 * The three, and what never counted as one of them:
 *
 *   paper    the ruled paper of a ledger: a line between one row and the next. One hairline under the head stays,
 *            and one over the total at the foot.
 *   flow     the drawing of a flow: bands as thick as what they carry. Their edges are curves, and no other
 *            drawing here has one, since every line is stepped or straight.
 *   finding  a heading that states the finding: one with a figure in it, one that says a sentence over a panel, or
 *            one that is given to a part as its `finding`.
 *
 * It reads the source, so it answers for every surface, opened or not. A surface carries what its file has and what every
 * part has that it is built of: mended in the part, it is gone from all of them. What came out on a rendered page is looked
 * at by `tools/screens/tour/clothes.mjs`, with the same words for it.
 */
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, join, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { closes, keysIn } from './surfaces.mjs';

export const BORROWED = { paper: 'ruled paper', flow: 'a flow in bands', finding: 'a heading that states the finding' };

/* ── Words ─────────────────────────────────────────────────────────────────────────────── */

/** What stands in a heading by name and is no figure, though the page puts it in. */
const NAMES = /^(?:no|version|from|to|latest|name|named|who|what|day|date|when|year|month|period|time|currency|tax|title|kind|label|reference|key|place|country|market|product|entity|stage|segment|words|policy|with|by|at|of|in|it|one|other|rules?|types|company|side|group|area|unit)$/;
const NUMBERED = /\b(?:version|draft|round|step|year|page|stage|part|edition|level|article|clause)s? \{n\}/i;
const VERBS = /\b(?:is|are|was|were|has|have|had|does|do|did|can|cannot|could|may|might|must|will|would|should|needs?|stands?|holds?|comes?|goes|falls?|fell|rose|grew|makes?|owes?|waits?|reach(?:es|ed)?)\b/i;

/** Whether the words of a heading carry a figure that was counted or measured: one the page puts in. "The last 30 days" is a name. */
export function hasFigure(words) {
    return [...words.matchAll(/\{(\w+)\}/g)].some(([, name]) => (name === 'n' ? !NUMBERED.test(words) : !NAMES.test(name)));
}

/**
 * Whether they say a sentence and name nothing: something, and what it does. "What stands in the way" and "Waits for a second
 * person" are names of what a panel holds, "Three stand in the way" is none.
 */
export const saysMore = (words) => words.split(/\s+/).length > 3
    && !/^(?:what|who|whom|whose|which|how|why|where|when|whether|if|until|as|before|after|while)\b/i.test(words)
    && VERBS.test(words.replace(/^\S+/, '').replace(/\b(?:that|which|who|whose|whom|where|when)\b.*/i, ''));

/** The words of a key, and of one that counts those for many. */
const said = (english, key) => english.get(key) ?? english.get(`${key}.other`) ?? english.get(`${key}.many`);
export const stated = (words) => hasFigure(words) || saysMore(words);

/* ── The web ───────────────────────────────────────────────────────────────────────────── */

/** The rules of a style sheet, each with everything that stands around it and the line it begins on. */
export function rulesOf(css, first = 1) {
    const rules = [];
    const plain = css.replace(/\/\*[\s\S]*?\*\//g, (note) => note.replace(/[^\n]/g, ' '));
    const walk = (from, to, around) => {
        let start = from;
        const own = [];
        for (let at = from; at < to; at++) {
            if (plain[at] === ';') { own.push([plain.slice(start, at).trim(), start]); start = at + 1; }
            if (plain[at] !== '{') continue;
            const end = Math.min(closes(plain, at), to);
            const name = plain.slice(start, at).trim();
            const lead = plain.slice(start).search(/\S/) + start;
            if (/^@(?:media|container|supports|layer)/.test(name)) walk(at + 1, end, around);
            else if (!name.startsWith('@')) for (const one of commas(name)) walk(at + 1, end, { name: around ? (one.includes('&') ? one.replaceAll('&', around.name) : `${around.name} ${one}`) : one, at: lead });
            at = end;
            start = end + 1;
        }
        own.push([plain.slice(start, to).trim(), start]);
        if (around) for (const [text] of own) if (text.includes(':')) rules.push({ selector: around.name.replace(/\s+/g, ' '), line: first + plain.slice(0, around.at).split('\n').length - 1, property: text.slice(0, text.indexOf(':')).trim(), value: text.slice(text.indexOf(':') + 1).trim() });
    };
    walk(0, plain.length, null);

    return rules;
}
/** The selectors of a list, without parting what stands in brackets. */
const commas = (text) => { let depth = 0; return [...text].reduce((all, sign) => { depth += sign === '(' ? 1 : sign === ')' ? -1 : 0; if (sign === ',' && depth === 0) all.push(''); else all[all.length - 1] += sign; return all; }, ['']).map((one) => one.trim()).filter(Boolean); };

const isDrawn = (value) => !/^(?:0(?:px)?\b|none|unset|inherit)/.test(value) && !/\btransparent\b\s*$/.test(value) && /\d|var\(/.test(value);
/** The one line under the head, and the one over the total. */
const KEPT = /thead|tfoot|(?:^|[\s.:_-])(?:head|heads|foot|total|totals|sum|sums|result|last)\b|:last-child|:last-of-type|caption|legend/i;

/** Where a style sheet rules a line between one row and the next. `many` are the classes a page draws once for each of a list. */
export function ruledIn(css, many = new Set(), first = 1, isDrawing = false) {
    const found = [];
    for (const { selector, line, property, value } of rulesOf(css, first)) {
        // In a drawing a line is an axis, a goal or a mark, unless it parts the rows of its table.
        if (!isDrawing && /^background(?:-image)?$/.test(property) && /repeating-linear-gradient\(\s*(?:0deg|90deg|180deg|270deg|to (?:top|bottom|left|right)|var|#|rgb|transparent)/.test(value)) { found.push({ line, says: `${selector} lies on ruled paper` }); continue; }
        const isLine = /^border(?:-block|-top|-bottom)(?:-start|-end)?$/.test(property) || property === 'box-shadow' && /inset 0 -?1px 0/.test(value);
        if (!isLine || !isDrawn(value)) continue;
        const steps = selector.split(/\s*([+~>])\s*|\s+/).filter(Boolean);
        const last = steps.at(-1);
        if (KEPT.test(last) || steps.some((one) => /^(?:thead|tfoot)\b|is-total|--total/.test(one))) continue;
        const isNext = /^[+~]$/.test(steps.at(-2) ?? '') || steps.some((one, at) => /^[+~]$/.test(one) && /^(?:tr|tbody|li)\b/.test(steps[at + 1] ?? ''));
        const isRow = /^(?:tr|td|li|dt|dd|:is\((?:th, ?td|td, ?th|dt, ?dd)\)|tbody)(?![\w-])/.test(last) || /:not\(:(?:first|last)-(?:child|of-type)\)/.test(last);
        const isOfMany = [...last.matchAll(/\.([\w-]+)/g)].some(([, one]) => many.has(one)) && !isDrawing;
        if (isNext || isRow || isOfMany) found.push({ line, says: `${selector} has a line of its own` });
    }

    return found;
}

/** The parts that name a panel by their title. A dialog asks, and a state says what is so: neither is one. */
const PANELS = /^(?:Tile|Sheet|SheetPart|LeadArea|Register|NeedsYou|Related|RecordHead|ChartFrame|Bars|Bullet|CashRiver|Columns|Course|Dots|Flow|Funnel|Gauge|HeatCalendar|HeatGrid|Network|Points|Radar|Range|SmallMultiples|Stacks|Statement|Timeline|Treemap|Waterfall)$/;

/** Every heading of a component with the keys its words come from. */
function headingsOf(source, start, end, givesIt) {
    const text = source.slice(start, end);
    const lineOf = (at) => source.slice(0, start + at).split('\n').length;
    const found = [];
    const add = (expression, at, isPanel) => {
        let keys = keysIn(expression, source);
        const name = /^\s*(\w+)\s*$/.exec(expression)?.[1];
        const made = !keys && name ? new RegExp(`const ${name} = computed\\(`).exec(source) : null;
        if (made) { const body = source.slice(made.index, closes(source, made.index + made[0].length - 1)); keys = [...body.matchAll(/\b(\w+)\(['"`][\w.]+['"`]/g)].flatMap(([call]) => keysIn(`${call})`, source) ?? []); }
        found.push({ keys: keys ?? [], line: lineOf(at), isPanel });
    };
    for (const { 1: body, index } of text.matchAll(/<h[1-6]\b[^>]*>([\s\S]*?)<\/h[1-6]>/g)) for (const [, expression] of body.matchAll(/\{\{([\s\S]*?)\}\}/g)) add(expression, index, false);
    for (const { 1: tag, 2: attributes, index } of text.matchAll(/<([A-Z]\w+)\b((?:"[^"]*"|[^>"])*)>/g)) {
        if (!PANELS.test(tag)) continue;
        for (const [, name, expression] of attributes.matchAll(/\s:?(title|label|finding)="([^"]*)"/g)) {
            if (name === 'finding') { if (givesIt(tag)) found.push({ keys: [], line: lineOf(index), isPanel: true, given: tag }); } else if (name === 'title' || tag === 'LeadArea') add(expression, index, true);
        }
    }

    return found;
}

/** What one component or style sheet has of the three itself. */
export function carriedByVue(source, english = new Map(), isDrawing = false, givesIt = () => true) {
    const found = [];
    const lineAt = (at) => source.slice(0, at).split('\n').length;
    const [start, end] = [source.indexOf('<template'), source.lastIndexOf('</template>')];
    const text = start < 0 ? '' : source.slice(start, end);
    const many = new Set([...text.matchAll(/<[\w-]+\b((?:"[^"]*"|[^>"])*)>/g)].filter(([, attributes]) => /\sv-for=/.test(attributes)).flatMap(([, attributes]) => [...attributes.matchAll(/\s:?class="([^"]*)"/g)].flatMap(([, names]) => names.match(/[A-Za-z][\w-]*/g) ?? [])));
    for (const { 1: css, index, 0: whole } of source.matchAll(/<style\b[^>]*>([\s\S]*?)<\/style>/g)) found.push(...ruledIn(css, many, lineAt(index + whole.indexOf(css)), isDrawing).map((one) => ({ what: 'paper', ...one })));
    for (const { index } of source.matchAll(/`[^`\n]*(?<![\w.-])[CcSsQq] ?-?\$\{[^`\n]*?\}[ ,]-?\$\{[^`\n]*?\}[ ,]-?\$\{[^`\n]*`/g)) found.push({ what: 'flow', line: lineAt(index), says: 'a shape with edges that curve', ...(start < 0 ? { by: [...source.slice(0, index).matchAll(/^export (?:const|function) (\w+)/gm)].at(-1)?.[1] } : {}) });
    for (const { keys, line, isPanel, given } of start < 0 ? [] : headingsOf(source, start, end, givesIt)) {
        if (given) { found.push({ what: 'finding', line, says: `${given} is given a finding for its heading` }); continue; }
        const words = keys.map((key) => said(english, key)).filter(Boolean);
        const wrong = words.find((one) => hasFigure(one) || isPanel && saysMore(one));
        if (wrong) found.push({ what: 'finding', line, says: `"${wrong}"` });
    }

    return found;
}

/* ── The phone ─────────────────────────────────────────────────────────────────────────── */

const LINE = '(?:const )?(?:\\w*Divider|RowLine)\\(';
/** What one class of the app has of the three itself, `from` the line it begins on. */
export function carriedByClass(source, from = 1) {
    const found = [];
    const lineAt = (at) => from + source.slice(0, at).split('\n').length - 1;
    const say = (what, pattern, says) => { for (const { index } of source.matchAll(pattern)) found.push({ what, line: lineAt(index), says }); };
    say('paper', new RegExp(`separatorBuilder:[^;]{0,120}?=>\\s*${LINE}`, 'g'), 'a line between one row and the next');
    say('paper', new RegExp(`\\bif \\(\\s*(?:\\w+\\.)?\\w+ (?:>|!=|<) [^)]{1,40}\\)\\s*(?:\\.\\.\\.\\s*\\[\\s*)?${LINE}`, 'g'), 'a line between one row and the next');
    say('paper', new RegExp(`\\bfor \\((?:[^()]|\\([^()]*\\))*\\)\\s*\\.\\.\\.\\s*\\[\\s*${LINE}`, 'g'), 'a line over each row');
    say('paper', /\bTableBorder\([^;]{0,80}horizontalInside|\bTableBorder\.all\(|\bdivideTiles\(/g, 'a table with a line between its rows');
    say('flow', /\.\.?(?:cubicTo|quadraticBezierTo|conicTo)\(/g, 'a shape with edges that curve');
    say('finding', /\bLeadFinding\((?!\s*(?:this\b|\{))/g, 'a finding for a heading');

    return found.filter((one, at) => found.findIndex((other) => other.what === one.what && other.line === one.line) === at);
}

/** The headings of a class that say a figure or a sentence: `title:` of a panel. */
function headingsOfClass(source, from, english) {
    const found = [];
    for (const { index } of source.matchAll(/\b(?:LeadTile|Tile|RowSheet|Panel|StatementSheet|RegisterSheet|TileHead)\(/g)) {
        const call = source.slice(index, closes(source, source.indexOf('(', index)) + 1);
        const title = /[(,]\s*(?:title|label):\s*([\s\S]{0,160}?)(?:,\s*\w+:|\)$)/.exec(call)?.[1];
        for (const [, key] of title?.matchAll(/'((?:[a-z]\w*\.)+\w+)'/gi) ?? []) {
            const words = said(english, key);
            if (words && stated(words)) found.push({ what: 'finding', line: from + source.slice(0, index).split('\n').length - 1, says: `"${words}"` });
        }
    }

    return found;
}

/* ── A tree ────────────────────────────────────────────────────────────────────────────── */

const flat = (node, path = '') => Object.entries(node).flatMap(([key, one]) => (typeof one === 'string' ? [[path + key, one]] : one && typeof one === 'object' ? flat(one, `${path}${key}.`) : []));
const under = (folder, fits) => (existsSync(folder) ? readdirSync(folder, { recursive: true }).filter((name) => fits.test(name)).map((name) => join(folder, name)).sort() : []);

/**
 * What every surface of a tree carries.
 *
 * @returns {Promise<{ own: Map, isRebuilt: (line) => boolean, of: (line) => Array }>} `own` are the places themselves by file, `of` what a line of the
 *   register has by them: `[{ what, at, says }]`, where `at` is where it is written.
 */
export async function borrowedIn(root, { known = [] } = {}) {
    const JS = join(root, 'backend/resources/js');
    const LIB = join(root, 'mobile/lib');
    const words = existsSync(join(JS, 'i18n/en.js')) ? new Map(flat((await import(pathToFileURL(join(JS, 'i18n/en.js')).href)).default)) : new Map();
    // The app has a dictionary of its own beside the keys it shares.
    for (const file of under(join(LIB, 'l10n'), /\.dart$/)) for (const [, key, text] of readFileSync(file, 'utf8').matchAll(/'([\w.]+)':\s*((?:'(?:[^'\\\n]|\\.)*'\s*)+)/g)) {
        const said = [...text.matchAll(/'((?:[^'\\\n]|\\.)*)'/g)].map(([, one]) => one).join('');
        if (!words.has(key) && !/[\u0600-\u06ff]/.test(said)) words.set(key, said);
    }
    const isKnown = (what, at) => known.some((one) => one.what === what && at.replace(/:\d+$/, '') === one.file && String(one.why ?? '').length >= 25 && one.by && one.on);
    const own = new Map();
    const uses = new Map();
    const keep = (id, file, found) => { const mine = found.map(({ what, line, says, by }) => ({ what, at: `${file}:${line}`, says, ...(by ? { by } : {}) })).filter(({ what, at }) => !isKnown(what, at)); if (mine.length > 0) own.set(id, mine); };

    // A part that says its `finding` as a reading under the figure is as it should be.
    const givesIt = (tag) => { const [file] = under(join(JS, 'components'), new RegExp(`(?:^|/)${tag}\\.vue$`)); const source = file ? readFileSync(file, 'utf8') : ''; return /:?(?:title|heading|name)="[^"]*\bfinding\b|<h[1-6]\b[^>]*>[^<]*\bfinding\b/.test(source.slice(source.indexOf('<template'))); };
    for (const file of [...under(JS, /\.(vue|js)$/).filter((one) => !/\/(i18n|testing)\/|\.test\./.test(one)), ...under(join(root, 'backend/resources/css'), /app\.css$/)]) {
        const source = readFileSync(file, 'utf8');
        const name = relative(root, file).replace('backend/resources/js/', '');
        keep(name, name, file.endsWith('.css') ? ruledIn(source).map((one) => ({ what: 'paper', ...one })) : carriedByVue(source, words, /^components\/charts\//.test(name), givesIt));
        // Of a file of functions a part has only what it takes from it by name.
        uses.set(name, [...source.matchAll(/(?:import\s*\{([^}]*)\}\s*from|from|import)\s*\(?\s*'(\.[^']+\.(?:vue|js))'/g)].map(([, taken, way]) => ({ to: relative(root, resolve(dirname(file), way)).replace('backend/resources/js/', ''), taken: taken?.split(',').map((one) => one.trim().split(/\s+as\s+/)[0]).filter(Boolean) ?? null })).filter(({ to }) => !/^(?:i18n|testing|router\.js)/.test(to)));
    }

    const classes = [];
    for (const file of under(join(LIB, 'ui'), /\.dart$/)) {
        const source = readFileSync(file, 'utf8');
        const name = relative(root, file).replace('mobile/lib/ui/', '');
        const begins = [...source.matchAll(/^(?:(?:abstract|final|sealed|base) )*(?:class|mixin|extension|enum) (\w+)|^(?:[A-Z][\w<>?, ]*|void) (\w+)(?:<[^>]*>)?\(/gm)];
        begins.forEach((found, at) => classes.push({ file: name, name: found[1] ?? found[2], source: source.slice(found.index, begins[at + 1]?.index), line: source.slice(0, found.index).split('\n').length }));
    }
    const named = Map.groupBy(classes, ({ name }) => name);
    for (const one of classes) {
        const id = `${one.file}#${one.name}`;
        keep(id, one.file, [...carriedByClass(one.source, one.line), ...headingsOfClass(one.source, one.line, words)]);
        // The state of a widget is named in it, and a private class is the one of the same file.
        uses.set(id, [...new Set(one.source.match(/\b_?[A-Z]\w+/g) ?? [])].flatMap((name) => { const all = named.get(name) ?? []; const near = all.filter(({ file }) => file === one.file); return (near.length > 0 ? near : name.startsWith('_') ? [] : all).map((other) => ({ to: `${other.file}#${other.name}`, taken: null })); }).filter(({ to }) => to !== id && !/(?:Screen|Page)$/.test(to)));
    }

    const reached = new Map();
    const from = (id) => {
        if (!reached.has(id)) {
            const seen = new Set([id]);
            const taken = new Map([[id, null]]);
            for (const next of seen) for (const one of uses.get(next) ?? []) {
                seen.add(one.to);
                if (one.taken === null || taken.get(one.to) === null) taken.set(one.to, null); else taken.set(one.to, [...(taken.get(one.to) ?? []), ...one.taken]);
            }
            reached.set(id, [...seen].flatMap((one) => (own.get(one) ?? []).filter(({ by }) => !by || (taken.get(one)?.includes(by) ?? true))));
        }

        return reached.get(id);
    };

    return {
        own,
        /** Whether it is built of the parts of the new system, by its own hand: whoever sees it takes it for finished. */
        isRebuilt: ({ id, file }) => (/^phone/.test(id) ? /^kit\//.test(file) || /ui\/kit\/|\/kit\/(?:kit|page\/\w+)\.dart'/.test(existsSync(join(LIB, 'ui', file)) ? readFileSync(join(LIB, 'ui', file), 'utf8') : '') : /^components\/(?:layout|charts)\//.test(file) || (uses.get(file) ?? []).some(({ to }) => to.startsWith('components/layout/'))),
        of(line) {
            if (!line.file || line.gone) return [];
            if (!/^phone/.test(line.id)) return /\.(vue|js)$/.test(line.file) ? from(line.file) : [];
            const mine = classes.filter(({ file }) => file === line.file);
            const wanted = /^(?:screen|sheet|part|drawing)$/.test(line.kind) ? mine.filter(({ name }) => name === line.name.split('/').at(-1)) : [];

            return [...new Map((wanted.length > 0 ? wanted : mine).flatMap(({ file, name }) => from(`${file}#${name}`)).map((one) => [`${one.what} ${one.at}`, one])).values()];
        },
    };
}
