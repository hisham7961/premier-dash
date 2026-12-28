/**
 * Puts the steps of the design in the place of sizes, weights and corners written by hand.
 *
 *   node design/phone/measures.mjs           rewrites mobile/lib
 *   node design/phone/measures.mjs --check   says what it would rewrite, and fails if there is anything
 *
 * What is drawn to a measure of its own (the kit, the office of figures and rooms) is left as it is.
 */
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { MOBILE, argumentsOf, closes, filesOf, importing, read } from './dart.mjs';

const check = process.argv.includes('--check');

const step = (size) =>
    [
        [12.4, 'zero'],
        [13.6, 'one'],
        [15.6, 'two'],
        [18.5, 'three'],
        [23, 'four'],
        [33, 'five'],
        [56, 'six'],
        [999, 'seven'],
    ].find(([most]) => size <= most)[1];

const corner = (size) => (size >= 40 ? 'pill' : size >= 19 ? 'tile' : size >= 9 ? 'inner' : 'mark');

/** A box tinted and framed in the colour of what it says stands on the quiet ground instead: its words and its shape say it. */
function plainBoxes(text) {
    const at = /BoxDecoration\(/g;
    let out = '';
    let from = 0;
    for (let found; (found = at.exec(text)); ) {
        const open = found.index + found[0].length - 1;
        const end = closes(text, open);
        const all = argumentsOf(text.slice(open + 1, end));
        const ground = all.findIndex((one) => /^color:[^;]*\.withValues\(alpha: 0?\.(0\d*|1\d*|2)\)$/s.test(one));
        const frame = all.findIndex((one) => /^border: Border\.all\((?:(?!\?).)*\.withValues\(alpha: 0?\.\d+\)[^?]*\)$/s.test(one));
        if (frame < 0 || (ground < 0 && all.some((one) => one.startsWith('color:')))) continue;
        const next = all.filter((_, index) => index !== frame && index !== ground);
        next.unshift('color: context.shades.up');
        out += text.slice(from, open + 1) + next.join(', ') + ',';
        from = end;
        at.lastIndex = end;
    }
    return out + text.slice(from);
}

let turned = 0;
for (const file of filesOf('lib')) {
    if (/^lib\/(theme|ui\/kit|ui\/office)\//.test(file)) continue;
    const text = read(file);
    let next = text
        .replace(/fontSize: (\d+(?:\.\d+)?)(?=[,)\s])/g, (_, size) => `fontSize: TypeStep.${step(+size)}`)
        .replace(/FontWeight\.(w600|w700|w800|w900|bold)\b/g, 'FontWeight.w500')
        .replace(/Radius\.circular\((\d+(?:\.\d+)?)\)/g, (whole, size) => (+size <= 3 ? whole : `Radius.circular(Corner.${corner(+size)})`))
        .replace(/\bspacing: 14,(?=\s*(\n|children))/g, 'spacing: Space.two,');
    next = plainBoxes(next);
    if (next === text) continue;
    if (/\b(TypeStep|Corner|Space)\.|\.shades\b/.test(next)) next = importing(next, file, 'lib/theme/app_theme.dart');
    turned++;
    if (check) console.log(file);
    else writeFileSync(join(MOBILE, file), next);
}
console.log(`${turned} files ${check ? 'would turn' : 'turned'}.`);
process.exitCode = check && turned ? 1 : 0;
