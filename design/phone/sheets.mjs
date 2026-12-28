/**
 * A sheet that a page opens by itself stands on the ground of a sheet, so that its choices, buttons and search
 * are one step higher than it.
 *
 *   node design/phone/sheets.mjs           rewrites mobile/lib
 *   node design/phone/sheets.mjs --check   says what it would rewrite, and fails if there is anything
 */
import { writeFileSync } from 'node:fs';
import { dirname, join, posix } from 'node:path';
import { MOBILE, filesOf, read } from './dart.mjs';

const check = process.argv.includes('--check');
let turned = 0;

for (const file of filesOf('lib').filter((one) => !one.startsWith('lib/ui/kit/'))) {
    const text = read(file);
    let next = text.replace(/\bshowModalBottomSheet(?=[<(])/g, 'openBareSheet');
    if (next === text) continue;
    turned++;
    const from = posix.relative(dirname(file), 'lib/ui/kit');
    if (!new RegExp(`import '${from}/(?:kit|sheet)\\.dart'(?:;| hide)`).test(next)) {
        const last = [...next.matchAll(/^import [^;]*;\n/gm)].at(-1);
        const at = last.index + last[0].length;
        next = `${next.slice(0, at)}import '${from}/sheet.dart' show openBareSheet;\n${next.slice(at)}`;
    }
    if (check) console.log(file);
    else writeFileSync(join(MOBILE, file), next);
}
console.log(`${turned} files ${check ? 'would turn' : 'turned'}.`);
process.exitCode = check && turned ? 1 : 0;
