// Turns sizes, spaces, corners, times and leadings written as numbers in the pages of the web into the nearest token.
//   node design/rewrite.mjs           rewrite, and keep the count of what is left if it fell
//   node design/rewrite.mjs PATH…     only these, named from resources/js
//   node design/rewrite.mjs --list    say what is left and why
// Run it again whenever pages come in that were written in numbers: what is a token already stays as it is.
import { readFileSync, readdirSync, writeFileSync, existsSync } from 'node:fs'; import { fileURLToPath, pathToFileURL } from 'node:url';

const root = new URL('../backend/resources/js/', import.meta.url), left = new URL('literals.json', import.meta.url);
const tokens = JSON.parse(readFileSync(new URL('tokens.json', import.meta.url), 'utf8'));

/** What stays a number, and why. `at` is said of the path, `is` of the declaration. */
export const EXCEPTIONS = [
  { is: /^(gap|row-gap|column-gap):\s*1px$/, why: 'a gap of one pixel over a coloured ground is a line and not a space' },
  { is: /^margin[a-z-]*:.*-1px/, why: 'one pixel back lays a line over the line beside it' },
  { is: /^(font-size|padding|margin|gap)[a-z-]*:.*\d(em|cqi|cqw|vw|ch|%)/, why: 'it follows the letters or the box it stands in' },
  { is: /^animation:.*infinite/, why: 'a sign of waiting turns for as long as somebody waits, and has no way to go' },
  { at: /components\/(charts|marks|current)\/\w+\.vue$/, is: /^(border-[a-z-]*radius|margin[a-z-]*|padding[a-z-]*|(row-|column-)?gap):/, why: 'inside a drawing it is measured on the marks and not on the page' },
  { at: /strategy\/(BesideLanes|office\/GroupTower|plans\/ResultsRun|board\/(AlongDays|BoardMatrix|OptionsDrawn|OptionsScale|CameOf|CarriedOut|HeldTrue)|fetch\/WebRoads|know\/(KnownParts|RowCounts|VersionLine)|look\/(FitField|HeldOut|ListBoard|MovedField|RunColumns|RunFlow|SeenLanes|StandColumns|UseScales)|markets\/(GapShelves|OpenPlace)|presence\/(ChannelVoices|SiteLights|SitePages|SiteSpeed|VisitDays)|rivals\/(BesideOurs|MoveLine|PriceMove|PriceTrack)|spend\/(CompaniesBeside|ModelAdvice|MonthRoom))\.vue$/, is: /^(border-[a-z-]*radius|margin[a-z-]*|padding[a-z-]*|(row-|column-)?gap):.*\dpx/, why: 'the drawings of the strategy centre are measured on their marks and not on the page' },
  { at: /components\/current\/(Falls|River)\.vue$/, is: /^font-size:.*(--wide|--big)/, why: 'the share at the end of a current is as large as the block it stands in' },
  { at: /workforce\/office\/(FlatPlan|OfficeStage|RoomPlate)\.vue$/, is: /./, why: 'the plates over the model of the Virtual Office are measured on the model' },
];

/* Halfway between two steps the words of a row go to the smaller one, so that a table stays as dense as it is, and the space inside a box goes to the larger. */
const step = (scale, px, up) => Object.entries(scale).map(([name, size]) => [Number(name), Math.abs(size - px), size]).sort((a, b) => a[1] - b[1] || (up ? b[2] - a[2] : a[2] - b[2]))[0][0];
const TYPES = { ...tokens.type };
export const type = (px) => `var(--type-${px === 14 || px === 13.5 ? 1 : px >= 30 && px < 40 ? 5 : px >= 40 && px < 60 ? 6 : step(TYPES, px, false)})`;
const SPACE = Object.fromEntries(Object.entries(tokens.space));
/** 10 between two things is 8 and inside a box 12; 6 is 8, 14 is 12 and 16, 20 is 16 and 24. */
export const space = (px, inside) => (px < 0.5 ? '0' : `var(--space-${px === 6 ? 2 : step(SPACE, px, inside)})`);
const corner = (px) => (px >= 50 ? 'var(--corner-pill)' : px <= 6 ? 'var(--corner-mark)' : px <= 19 ? 'var(--corner-inner)' : 'var(--corner-tile)');
const time = (ms) => `var(--time-${ms <= 210 ? 'quick' : ms <= 280 ? 'base' : 'slow'})`;
const leading = (n) => (n <= 1.22 ? 'tight' : n <= 1.47 ? 'head' : n <= 1.72 ? 'body' : 'read');

const LENGTH = /(?<![\w.(-])(-?)(\d*\.?\d+)(px|rem)\b/g;
const px = (n, unit) => Number(n) * (unit === 'rem' ? 16 : 1);
/** Every length of a value, outside of any function. */
function lengths(value, give) {
  let depth = 0, out = '', word = '';
  const flush = () => { out += word.replace(LENGTH, (_, sign, n, unit) => give(sign, px(n, unit))); word = ''; };
  for (const c of value) { if (c === '(') { if (!depth) flush(); depth++; } if (depth) out += c; else word += c; if (c === ')') depth--; }
  flush();
  return out;
}
const words = { '--motion-quick': '--time-quick', '--motion-base': '--time-quick', '--motion-settle': '--time-base', '--motion-reveal': '--time-slow', '--enter': '--spring' };

function declaration(prop, value, rule) {
  if (prop === 'font-size') return /\(/.test(value) ? value : lengths(value, (_, n) => type(n));
  if (/^(row-|column-)?gap$/.test(prop)) return lengths(value, (sign, n) => (n === 1 ? (rule.some(([p, v]) => /^background/.test(p) && /--(border|line|edge)/.test(v)) ? '1px' : '0') : space(n, false)));
  if (/^(scroll-)?padding/.test(prop)) return lengths(value, (_, n) => space(n, true));
  if (/^margin/.test(prop)) return lengths(value, (sign, n) => (sign ? (n <= 1 ? `-${n}px` : `calc(-1 * ${space(n, true)})`) : space(n, false)));
  if (/^border(-[a-z]+)*-radius$/.test(prop)) return value.trim() === '50%' ? 'var(--corner-pill)' : lengths(value.replace(/var\((--radius-[a-z0-9]+),[^)]*\)/g, 'var($1)'), (_, n) => corner(n));
  if (/^(transition|animation)(-duration)?$/.test(prop)) {
    if (/infinite/.test(value)) return value;
    // The first time of each part is how long it takes; a second one is how long it waits.
    return value.split(/,(?![^(]*\))/).map((part) => { let first = true; return part.replace(/(?<![\w.-])(\d*\.?\d+)(ms|s)\b/g, (all, n, unit) => { const ms = Number(n) * (unit === 's' ? 1000 : 1); if (!first || !ms) return all; first = false; return time(ms); }); }).join(',').replace(/var\((--(?:motion-[a-z]+|enter))\)/g, (_, name) => `var(${words[name]})`);
  }
  if (prop === 'line-height') {
    if (/^\d*\.?\d+$/.test(value.trim())) return Number(value) === 0 ? value : `var(--leading-${leading(Number(value))})`;
    const own = /^(\d*\.?\d+)(px|rem)$/.exec(value.trim());
    if (!own) return value;
    // A line as high as its box holds one word in the middle of it.
    if (rule.some(([p, v]) => /^(min-)?(height|block-size)$/.test(p) && v.trim() === value.trim())) return value;
    const size = /^(\d*\.?\d+)(px|rem)$/.exec(rule.find(([p]) => p === 'font-size')?.[1].trim() ?? '');
    return `var(--leading-${size ? leading(px(own[1], own[2]) / px(size[1], size[2])) : 'body'})`;
  }
  if (prop === 'font-weight' && /^\d+$/.test(value.trim())) { const n = Number(value); return n >= 700 ? 'var(--weight-lead)' : n >= 630 ? 'var(--weight-figure)' : n >= 600 ? 'var(--weight-name)' : n > 400 && n < 500 ? '400' : value; }
  if (prop === 'outline') return value.replace('var(--brand-500)', 'var(--signal-ink)');
  if (/^--/.test(prop)) return value;
  return value.replace(/var\((--(?:motion-[a-z]+|enter))\)/g, (_, name) => `var(${words[name]})`);
}

/** One rule: its selector, and what is between its braces. */
function rule(selector, body, path, links = new Set()) {
  const kept = []; // comments and texts hold signs of their own
  const bare = body.replace(/\/\*[\s\S]*?\*\/|'[^'\n]*'|"[^"\n]*"/g, (all) => `\u0001${kept.push(all) - 1}\u0002`);
  const parts = bare.split(/;(?![^(]*\))/), own = parts.map((part) => /^([\s\S]*?)([a-z-]+)(\s*:\s*)([\s\S]+?)(\s*)$/.exec(part.replace(/\u0001\d+\u0002/g, '')) ?? []).map((m) => [m[2], m[4] ?? '']);
  const has = (prop, value) => own.some(([p, v]) => p === prop && value.test(v));
  // A tile lies on its page by its own tone and has no line around it.
  const tile = /^var\(--surface\)$/, isTile = (has('background', tile) || has('background-color', tile)) && own.some(([p]) => p === 'border-radius');
  // The hue of the brand is gone, so a word that leads on is told by the line under it.
  const last = selector.replace(/\/\*[\s\S]*?\*\//g, '').split(',').at(-1).trim(), leads = (/(^|\s)a$/.test(last) || links.has(/\.([\w-]+)$/.exec(last)?.[1])) && has('color', /^var\(--brand-(ink|[568]00)\)$/), underlined = 'text-decoration-line: underline';
  const out = parts.map((part) => {
    const m = /^((?:\s|\u0001\d+\u0002)*)([a-z-]+)(\s*:\s*)([\s\S]+?)(\s*)$/.exec(part);
    if (!m) return part;
    const [, before, prop, colon, value, after] = m;
    if (prop === 'letter-spacing' || (prop === 'text-transform' && value !== 'none') || (prop === 'text-transform' && value === 'none')) return /\u0001/.test(before) ? before : null;
    if (isTile && prop === 'border' && /^1px solid var\(--border\)$/.test(value)) return /\u0001/.test(before) ? before : null;
    const line = /^(row-|column-)?gap: 1px$/.test(`${prop}: ${value}`);
    if (!line && EXCEPTIONS.some((one) => (!one.at || one.at.test(path)) && one.is.test(`${prop}: ${value}`))) return part;
    if (leads && prop === 'text-decoration' && /^(none|underline)$/.test(value)) return `${before}${underlined}${after}`;
    const now = before + prop + colon + declaration(prop, value, own) + after;
    return leads && prop === 'color' && !own.some(([p]) => /^text-decoration(-line)?$/.test(p)) ? `${now.trimEnd()};${/^\s*/.exec(before)[0] || ' '}${underlined}${after}` : now;
  }).filter((part) => part !== null);
  return `${selector}{${out.join(';')}}`.replace(/\u0001(\d+)\u0002/g, (_, at) => kept[at]);
}
const inside = (css, path, links) => css.replace(/([^{}]*)\{([^{}]*)\}/g, (_, selector, body) => rule(selector, body, path, links));
const styles = (text, give) => text.replace(/(<style[^>]*>)([\s\S]*?)(<\/style>)/g, (_, open, css, close) => open + give(css) + close);
/** The classes a page gives to what leads to another. */
const linksOf = (text) => new Set([...text.matchAll(/<(?:router-link|RouterLink|a)\b((?:[^>"']|"[^"]*"|'[^']*')*)>/g)].flatMap(([, given]) => /(?<!:)\bclass="([^"]*)"/.exec(given)?.[1].split(/\s+/) ?? []));
export const rewrite = (text, path) => styles(text, (css) => inside(css, path, linksOf(text))).replace(/(?<![:\w-])style="([^"{}]*)"/g, (_, css) => `style="${rule('', css, path).slice(1, -1)}"`);

const KINDS = { size: /^font-size$/, space: /^(row-|column-)?gap$|^(scroll-)?padding|^margin/, corner: /radius$/, time: /^(transition|animation)(-duration)?$/, leading: /^line-height$/ };
/** Every declaration of these kinds that still holds a number: `[kind, declaration, why]`, `why` empty where nobody said. */
export function literalsOf(text, path) {
  const found = [], see = (css) => { for (const [, prop, value] of css.replace(/\/\*[\s\S]*?\*\//g, '').matchAll(/(?<=^|[{;\s])([a-z-]+)\s*:\s*([^;{}]+)(?=[;}]|$)/g)) {
    const kind = Object.keys(KINDS).find((name) => KINDS[name].test(prop));
    if (!kind) continue;
    const number = kind === 'time' ? /(?<![\w.-])[1-9]\d*\.?\d*m?s\b/.test(value.replace(/(var\(--time-[^)]*\).*?)\scalc\((?:[^()]|\([^()]*\))*\)/g, '$1').replace(/(var\([^)]*\)[^,]*?)\s\d*\.?\d+m?s/g, '$1')) : kind === 'leading' ? /^\d*\.?\d+(px|rem)?$/.test(value.trim()) && Number.parseFloat(value) > 0 : /(?<!\w)\d*\.?\d+(px|rem|em|cqi|vw)\b/.test(value);
    if (number) { const one = `${prop}: ${value.trim().replace(/\s+/g, ' ')}`; found.push([kind, one, EXCEPTIONS.find((e) => (!e.at || e.at.test(path)) && e.is.test(one))?.why ?? '']); }
  } };
  styles(text, (css) => { see(css); return css; });
  for (const [, css] of text.matchAll(/(?<![:\w-])style="([^"{}]*)"/g)) see(css);
  return found;
}
/** Every page and part of the web. The drawings of the kit keep sizes of their own, in pixels of their canvas. */
export const pages = () => readdirSync(root, { recursive: true }).map(String).filter((name) => name.endsWith('.vue')).sort();
export function count() {
  const found = pages().flatMap((path) => literalsOf(readFileSync(new URL(path, root), 'utf8'), path).map((one) => [path, ...one]));
  return { found, open: found.filter((one) => !one[3]).length, said: found.filter((one) => one[3]).length };
}
export const kept = () => JSON.parse(readFileSync(left, 'utf8'));

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  if (process.argv.includes('--list')) for (const [path, , one, why] of count().found) console.log(`${path}  ${one}  ${why || '(nobody says why)'}`);
  else {
    const named = process.argv.slice(2);
    let changed = 0;
    for (const path of named.length > 0 ? named : pages()) { const at = new URL(path, root), before = readFileSync(at, 'utf8'), after = rewrite(before, path); if (after !== before) { writeFileSync(at, after); changed++; } }
    const { open, said } = count(), was = existsSync(left) ? kept() : { open: Infinity, said: Infinity };
    writeFileSync(left, `${JSON.stringify({ open: Math.min(open, was.open), said: Math.min(said, was.said) }, null, 2)}\n`);
    console.log(`${changed} files rewritten, ${open} numbers left without a reason and ${said} with one`);
  }
}
