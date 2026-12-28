/**
 * Puts names that the kit has taken, or that a shared part no longer needs, where files of others still use
 * the earlier ones.
 *
 *   node design/phone/covers.mjs           rewrites mobile/lib and mobile/test
 *   node design/phone/covers.mjs --check   says what it would rewrite, and fails if there is anything
 */
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { MOBILE, filesOf, read } from './dart.mjs';

const check = process.argv.includes('--check');

/** `Figure` is the part that writes one; what a strip is given is a figure under its name. */
const named = /\bfigures\.dart'(;| show [^;]*;)/;
const rules = [
    {
        when: (text, file) => (named.test(text) || file.endsWith('widgets/figures.dart')) && !/kit\/kit\.dart';/.test(text),
        from: /(?<![\w.])Figure(?=[(>?,]| [a-z]\w*[ ,;()]| \{)/g,
        to: 'StripFigure',
    },
];

let turned = 0;
for (const file of [...filesOf('lib'), ...filesOf('test')].filter((one) => !one.startsWith('lib/ui/kit/'))) {
    const text = read(file);
    let next = text;
    for (const { when, from, to } of rules) if (when(next, file)) next = next.replace(from, to);
    if (next === text) continue;
    turned++;
    if (check) console.log(file);
    else writeFileSync(join(MOBILE, file), next);
}
console.log(`${turned} files ${check ? 'would turn' : 'turned'}.`);
process.exitCode = check && turned ? 1 : 0;
