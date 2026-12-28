// Writes the tokens for the web (a style sheet, and the same for a canvas) and for the phone out of design/tokens.json.
//   node design/build.mjs           write them
//   node design/build.mjs --check   end with 1 when a written file is not what the source says, or a contrast is too low
import { readFileSync, writeFileSync, existsSync } from 'node:fs'; import { fileURLToPath } from 'node:url';
const at = (p) => fileURLToPath(new URL(p, import.meta.url)), t = JSON.parse(readFileSync(at('tokens.json'), 'utf8'));
const names = Object.keys(t.colour), wrong = [];

const part = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16) / 255).map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
const light = (h) => { const [r, g, b] = part(h); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
export const contrast = (a, b) => { const [x, y] = [light(a), light(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };
for (const theme of ['dark', 'light']) for (const [ink, ground, least] of t.contrast) {
  const c = contrast(t.colour[ink][theme], t.colour[ground][theme]); if (c < least) wrong.push(`${ink} on ${ground} in ${theme}: ${c.toFixed(2)}, asked ${least}`);
}

const of = (theme) => names.map((n) => `    --${n}: ${t.colour[n][theme]};`).join('\n');
const scale = (prefix, set, unit) => Object.entries(set).map(([k, v]) => `    --${prefix}-${k}: ${v}${unit};`).join('\n');
const css = `/* Written by design/build.mjs out of design/tokens.json. Change it there. */
:root {
    --face: 'Geist', '${t.font.face}', 'IBM Plex Sans Arabic', system-ui, sans-serif;
${scale('type', t.type, 'px')}
${scale('leading', t.leading, '')}
${scale('space', t.space, 'px')}
${scale('corner', t.corner, 'px')}
${scale('time', t.time, 'ms')}
    --spring: ${t.spring};
}

/* The dark ground is home. A tile that leads keeps it in the light theme as well: .ink */
:root,
:root[data-theme='dark'],
.ink {
${of('dark')}
}

:root[data-theme='light'] {
${of('light')}
}

:root[data-theme='light'] .ink {
${of('dark')}
}
`;
const js = `/* Written by design/build.mjs out of design/tokens.json. Change it there. For a canvas, which reads no custom property. */
export const FACE = ${JSON.stringify(t.font.face)};

export const TYPE = { ${Object.entries(t.type).map(([k, v]) => `${k}: ${v}`).join(', ')} };

/** Each colour as \`{ dark, light }\`. */
export const COLOUR = {
${names.map((n) => `    ${/-/.test(n) ? `'${n}'` : n}: { dark: '${t.colour[n].dark}', light: '${t.colour[n].light}' },`).join('\n')}
};
`;
const camel = (n) => n.replace(/-(\w)/g, (_, c) => c.toUpperCase()), dartName = (n) => ({ in: 'inflow', out: 'outflow', float: 'floating' })[n] || camel(n);
const argb = (h) => `0x${(h.slice(7) || 'ff').toUpperCase()}${h.slice(1, 7).toUpperCase()}`;
const word = { 0: 'zero', 1: 'one', 2: 'two', 3: 'three', 4: 'four', 5: 'five', 6: 'six', 7: 'seven', 8: 'eight' };
const consts = (cls, says, set, type, write) => `/// ${says}\nabstract final class ${cls} {\n${Object.entries(set).map(([k, v]) => `  static const ${type} ${word[k] || k} = ${write(v)};`).join('\n')}\n}\n`;
const dart = `// Written by design/build.mjs out of design/tokens.json. Change it there.
import 'package:flutter/widgets.dart';

${consts('TypeStep', 'Sizes of type.', t.type, 'double', (v) => `${v}`)}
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
`;
const check = process.argv.includes('--check');
for (const [path, text] of [['../backend/resources/css/tokens.css', css], ['../backend/resources/js/lib/designTokens.js', js], ['../mobile/lib/theme/tokens.dart', dart]]) {
  if (!check) writeFileSync(at(path), text); else if (!existsSync(at(path)) || readFileSync(at(path), 'utf8') !== text) wrong.push(`${path.slice(3)} is not what design/tokens.json says: run node design/build.mjs`);
}
console.log(wrong.length ? wrong.join('\n') : 'the tokens hold'); process.exitCode = wrong.length ? 1 : 0;
