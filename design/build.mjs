// Writes the tokens for the web (a style sheet, and the same for a canvas) and for the phone out of design/tokens.json.
//   node design/build.mjs           write them
//   node design/build.mjs --check   end with 1 when a written file is not what the source says, or a contrast is too low
import { readFileSync, writeFileSync, existsSync } from 'node:fs'; import { fileURLToPath } from 'node:url';
const at = (p) => fileURLToPath(new URL(p, import.meta.url)), t = JSON.parse(readFileSync(at('tokens.json'), 'utf8'));
const names = Object.keys(t.colour), hues = Object.entries(t.hue), centers = Object.entries(t.center), wrong = [];

const part = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
const light = (h) => { const [r, g, b] = part(h); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
export const contrast = (a, b) => { const [x, y] = [light(a), light(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
const holds = (says, ink, ground, least) => { const c = contrast(ink, ground); if (c < least) wrong.push(`${says}: ${c.toFixed(2)}, asked ${least}`); };
/** Two colours in one, as `color-mix(in srgb, …)` mixes them. */
const mixed = (a, b, share) => `#${[1, 3, 5].map((i) => Math.round(parseInt(a.slice(i, i + 2), 16) * share + parseInt(b.slice(i, i + 2), 16) * (1 - share)).toString(16).padStart(2, '0')).join('')}`;
/** How much of its ink the second and the third words on a block of colour have. */
const QUIET = [0.93, 0.87];
for (const theme of ['dark', 'light']) {
  for (const [ink, ground, least] of t.contrast) holds(`${ink} on ${ground} in ${theme}`, t.colour[ink][theme], t.colour[ground][theme], least);
  // The ink of a hue is a word or a line on any ground; it is also the edge a light mark takes where it stands on a white piece.
  for (const [name, hue] of hues) for (const ground of ['page', 'tile', 'up', 'float']) holds(`${name}-ink on ${ground} in ${theme}`, hue.ink[theme], t.colour[ground][theme], 4.5);
}
// A block of colour is the ground of words: its ink reads on both of its ends, and so do the quieter words.
for (const [name, { block, on }] of hues) for (const [end, ground] of block.entries()) {
  holds(`the ink of a ${name} block on its ${end ? 'deep' : 'lit'} end`, on, ground, 4.5);
  for (const share of QUIET) holds(`the quiet words (${share}) of a ${name} block on its ${end ? 'deep' : 'lit'} end`, mixed(on, ground, share), ground, 4.5);
}
for (const [name, { a, b }] of centers) for (const hue of [a, b]) if (!t.hue[hue]) wrong.push(`${name} has a hue there is none of: ${hue}`);
if (new Set(centers.map(([, { a, b }]) => `${a} ${b}`)).size !== centers.length) wrong.push('two centers have the same pair of hues');
if (new Set(centers.map(([, { pattern }]) => pattern)).size !== centers.length) wrong.push('two centers have the same pattern');

const of = (theme) => names.map((n) => `    --${n}: ${t.colour[n][theme]};`).join('\n');
const scale = (prefix, set, unit) => Object.entries(set).map(([k, v]) => `    --${prefix}-${k}: ${v}${unit};`).join('\n');
/* A mark runs from its lit step over its hue to its deep one. `-a` and `-b` are the lit step and the hue by their short names. */
const hueOf = (theme) => hues.map(([n, h]) => `    --${n}: ${h[theme][1]}; --${n}-lit: ${h[theme][0]}; --${n}-hue: var(--${n}); --${n}-deep: ${h[theme][2]}; --${n}-a: var(--${n}-lit); --${n}-b: var(--${n}-hue);`).join('\n');
const inkOf = (theme) => hues.map(([n, h]) => `    --${n}-ink: ${h.ink[theme]};`).join('\n');
const aliases = Object.entries(t.alias);
const lightOf = (theme) => Object.entries(t.light).filter(([, l]) => l[theme]).map(([n, l]) => `    --${n}: ${l[theme]};`).join('\n');
const css = `/* Written by design/build.mjs out of design/tokens.json. Change it there. */
:root {
    --face: '${t.font.latin}', '${t.font.face}', 'IBM Plex Sans Arabic', system-ui, sans-serif;
${scale('type', t.type, 'px')}
${scale('figure', t.figure, 'px')}
${scale('weight', t.weight, '')}
${scale('leading', t.leading, '')}
${scale('space', t.space, 'px')}
${scale('corner', t.corner, 'px')}
${scale('frame', t.frame, 'px')}
${scale('time', t.time, 'ms')}
    --spring: ${t.spring};
    /* A hue as a block, the ground of words: from its lit end to its deep one, and what is written on it. The same in both themes. */
${hues.map(([n, h]) => `    --${n}-from: ${h.block[0]}; --${n}-to: ${h.block[1]}; --${n}-on: ${h.on}; --${n}-fill: linear-gradient(165deg, var(--${n}-from), var(--${n}-to));`).join('\n')}
    /* Hues by their former names. */
${aliases.map(([n, of]) => ['', '-a', '-b', '-lit', '-hue', '-deep', '-ink', '-from', '-to', '-on', '-fill'].map((x) => `--${n}${x}: var(--${of}${x});`).join(' ')).map((x) => `    ${x}`).join('\n')}
}

/* The dark ground is home. A tile that leads keeps it in the light theme as well: .ink */
:root,
:root[data-theme='dark'],
.ink {
${of('dark')}
${inkOf('dark')}
${hueOf('dark')}
}

:root {
${lightOf('dark')}
}

:root[data-theme='light'] {
${of('light')}
${inkOf('light')}
${hueOf('light')}
${lightOf('light')}
}

:root[data-theme='light'] .ink {
${of('dark')}
${inkOf('dark')}
${hueOf('dark')}
}

.ink {
${lightOf('ink')}
}

/*
 * A piece that is a whole block of one colour. All that stands on it takes its one ink, quieter by its share, and a drawing on it
 * is drawn in that ink as well: \`--off\` is what is written on a round button or a mark that is itself in the ink.
 */
${hues.map(([n]) => `.block--${n}${n === 'lime' ? ',\n.on-signal' : ''} { --fill-a: var(--${n}-from); --fill-b: var(--${n}-to); --on: var(--${n}-on); --off: var(--${n}-to); }`).join('\n')}
.block,
.on-signal {
    --lit-a: rgb(255 255 255 / 0.5); --lit-b: rgb(255 255 255 / 0.08);
    --text: var(--on); --text-2: color-mix(in srgb, var(--on) ${QUIET[0] * 100}%, var(--fill-b)); --text-3: color-mix(in srgb, var(--on) ${QUIET[1] * 100}%, var(--fill-b));
    --page: var(--fill-b); --tile: var(--fill-b); --up: color-mix(in srgb, var(--on) 14%, var(--fill-b)); --float: var(--fill-b);
    --bone: var(--on); --on-bone: var(--off); --signal: var(--on); --on-signal: var(--off); --signal-ink: var(--on); --accent: var(--on); --on-accent: var(--off); --accent-ink: var(--on);
    --in: var(--on); --out: var(--on); --third: var(--on); --fourth: var(--on); --good: var(--on); --watch: var(--on); --critical: var(--on); --edge: var(--on);
    --now: var(--on); --now-fill: var(--on); --on-now: var(--off); --hatch: var(--on); --shine: var(--off); --stream: color-mix(in srgb, var(--on) 40%, transparent);
    --line: color-mix(in srgb, var(--on) 24%, transparent); --body: color-mix(in srgb, var(--on) 40%, transparent); --rest: color-mix(in srgb, var(--on) 26%, transparent); --rest-lit: color-mix(in srgb, var(--on) 42%, transparent); --ring-rest: color-mix(in srgb, var(--on) 18%, transparent);
}

/* The hue a part is drawn in, for a mark that is told its matter by a class. */
${[...hues.map(([n]) => [n, n]), ...aliases].map(([n, of]) => `.hue-${n} { --hue: var(--${of}-hue); --hue-lit: var(--${of}-lit); --hue-deep: var(--${of}-deep); --hue-ink: var(--${of}-ink); }`).join('\n')}

/* A center has two hues. The page says which it is of (\`data-center\`), and every part of it reads them here. */
${centers.map(([name, { a, b }], n) => `${n === 0 ? ':root,\n' : ''}[data-center='${name}'],\n[data-center='${name}'] .ink {
    --center-a: var(--${a}-lit); --center-b: var(--${a}-hue); --center-ink: var(--${a}-ink); --center-on: var(--${a}-on); --center-fill: var(--${a}-fill);
    --center-c: var(--${b}-lit); --center-d: var(--${b}-hue); --center-ink-2: var(--${b}-ink); --center-on-2: var(--${b}-on); --center-fill-2: var(--${b}-fill);
}`).join('\n')}
`;
const js = `/* Written by design/build.mjs out of design/tokens.json. Change it there. For a canvas, which reads no custom property. */
export const FACE = ${JSON.stringify(t.font.face)};

export const TYPE = { ${Object.entries(t.type).map(([k, v]) => `${k}: ${v}`).join(', ')} };

/** Each colour as \`{ dark, light }\`. */
export const COLOUR = {
${names.map((n) => `    ${/-/.test(n) ? `'${n}'` : n}: { dark: '${t.colour[n].dark}', light: '${t.colour[n].light}' },`).join('\n')}
};

/** Each hue of the drawings: its lit step, the hue, its deep step, and its ink as a word or a line, by theme. */
export const HUE = {
${hues.map(([n, h]) => `    ${n}: { dark: ['${h.dark.join("', '")}'], light: ['${h.light.join("', '")}'], ink: { dark: '${h.ink.dark}', light: '${h.ink.light}' } },`).join('\n')}
};

/** The hues of the parts of one whole, in the order they are taken: neighbours are told apart by whoever sees no red or no green. */
export const ORDER = [${t.order.map((n) => `'${n}'`).join(', ')}];

/** The two hues of a center, and the pattern its light has. */
export const CENTER = {
${centers.map(([n, c]) => `    ${n}: { a: '${c.a}', b: '${c.b}', pattern: '${c.pattern}' },`).join('\n')}
};
`;
const camel = (n) => n.replace(/-(\w)/g, (_, c) => c.toUpperCase()), dartName = (n) => ({ in: 'inflow', out: 'outflow', float: 'floating' })[n] || camel(n);
const argb = (h) => `0x${(h.slice(7) || 'ff').toUpperCase()}${h.slice(1, 7).toUpperCase()}`;
const word = { 0: 'zero', 1: 'one', 2: 'two', 3: 'three', 4: 'four', 5: 'five', 6: 'six', 7: 'seven', 8: 'eight' };
const consts = (cls, says, set, type, write) => `/// ${says}\nabstract final class ${cls} {\n${Object.entries(set).map(([k, v]) => `  static const ${type} ${word[k] || k} = ${write(v)};`).join('\n')}\n}\n`;
const dart = `// Written by design/build.mjs out of design/tokens.json. Change it there.
import 'package:flutter/widgets.dart';

${consts('TypeStep', 'Sizes of type.', t.type, 'double', (v) => `${v}`)}
${consts('FigureStep', 'Sizes of a figure that leads.', t.figure, 'double', (v) => `${v}`)}
${consts('Heft', 'How heavy a word or a figure is.', t.weight, 'double', (v) => `${v}`)}
${consts('Space', 'Spaces.', t.space, 'double', (v) => `${v}`)}
${consts('Corner', 'Corners.', t.corner, 'double', (v) => `${v}`)}
${consts('Time', 'How long a movement lasts.', t.time, 'Duration', (v) => `Duration(milliseconds: ${v})`)}
/// The colours of one theme.
class Shades {
  const Shades({
${names.map((n) => `    required this.${dartName(n)},`).join('\n')}
  });

${names.map((n) => `  /// ${t.colour[n].says[0].toUpperCase()}${t.colour[n].says.slice(1)}.\n  final Color ${dartName(n)};`).join('\n\n')}

${['dark', 'light'].map((theme) => `  static const ${theme} = Shades(\n${names.map((n) => `    ${dartName(n)}: Color(${argb(t.colour[n][theme])}),`).join('\n')}\n  );`).join('\n\n')}
}

/// A hue of the drawings: a mark runs from its lit step over the hue to its deep one, and its ink is the hue as a word or a line
/// on a piece. As a block of colour it runs [from] its lit end [to] its deep one, and all that stands on it is [on].
class HueStep {
  const HueStep(
    this.lit,
    this.hue,
    this.deep,
    this.ink, {
    required this.from,
    required this.to,
    required this.on,
  });

  final Color lit;
  final Color hue;
  final Color deep;
  final Color ink;
  final Color from;
  final Color to;
  final Color on;
}

/// The hues of one theme.
class Hues {
  const Hues({
${hues.map(([n]) => `    required this.${n},`).join('\n')}
  });

${hues.map(([n, h]) => `  /// ${h.says[0].toUpperCase()}${h.says.slice(1)}.\n  final HueStep ${n};`).join('\n\n')}

${['dark', 'light'].map((theme) => `  static const ${theme === 'dark' ? 'night' : 'day'} = Hues(\n${hues.map(([n, h]) => `    ${n}: HueStep(\n      Color(${argb(h[theme][0])}),\n      Color(${argb(h[theme][1])}),\n      Color(${argb(h[theme][2])}),\n      Color(${argb(h.ink[theme])}),\n      from: Color(${argb(h.block[0])}),\n      to: Color(${argb(h.block[1])}),\n      on: Color(${argb(h.on)}),\n    ),`).join('\n')}\n  );`).join('\n\n')}
}

/// The centers of the house. Each has two hues of its own and a pattern of light.
enum HouseCenter {
${centers.map(([n, c], i) => `  /// ${c.says[0].toUpperCase()}${c.says.slice(1)}.\n  ${n}('${c.a}', '${c.b}', '${c.pattern}')${i === centers.length - 1 ? ';' : ','}`).join('\n\n')}

  const HouseCenter(this.first, this.second, this.pattern);

  /// The names of its hues, as [Hues] has them.
  final String first;
  final String second;
  final String pattern;
}
`;
const check = process.argv.includes('--check');
for (const [path, text] of [['../backend/resources/css/tokens.css', css], ['../backend/resources/js/lib/designTokens.js', js], ['../mobile/lib/theme/tokens.dart', dart]]) {
  if (!check) writeFileSync(at(path), text); else if (!existsSync(at(path)) || readFileSync(at(path), 'utf8') !== text) wrong.push(`${path.slice(3)} is not what design/tokens.json says: run node design/build.mjs`);
}
console.log(wrong.length ? wrong.join('\n') : 'the tokens hold'); process.exitCode = wrong.length ? 1 : 0;
