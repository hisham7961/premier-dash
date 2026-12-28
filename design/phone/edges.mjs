// A name in the other script stands at the edge where the reader begins, with its own direction kept.
// node design/phone/edges.mjs   (may be run again: what is turned already is left alone)
import { readFileSync, writeFileSync, readdirSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '../../mobile/lib');
const files = readdirSync(root, { recursive: true }).filter((name) => name.endsWith('.dart'));
let turned = 0;

for (const name of files) {
  const path = join(root, name);
  const before = readFileSync(path, 'utf8');
  let text = before;
  let from = 0;
  for (;;) {
    const at = text.indexOf('textDirection: directionOf(', from);
    if (at < 0) break;
    from = at + 10;
    let open = at;
    for (let depth = 0; open > 0; ) {
      open -= 1;
      if (text[open] === ')') depth += 1;
      else if (text[open] === '(' && depth-- === 0) break;
    }
    if (!/\bText$/.test(text.slice(0, open))) continue;
    let end = open;
    for (let depth = 0; end < text.length; end += 1) {
      if (text[end] === '(') depth += 1;
      else if (text[end] === ')' && --depth === 0) break;
    }
    const body = text.slice(open, end);
    // Sentences keep the edge of their own script; only a name of one or two lines is moved.
    if (body.includes('textAlign') || !/maxLines: [12]\b/.test(body)) continue;
    text = `${text.slice(0, at)}textAlign: readersEdge(context),\n${text.slice(at)}`;
    from = at + 60;
  }
  if (text !== before) {
    writeFileSync(path, text);
    turned += 1;
  }
}

console.log(`${turned} files turned`);
