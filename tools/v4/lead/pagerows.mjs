// Holds the table of pages in LEGAL_NAVIGATION_AND_PARITY.md against the router: which page is
// missing, which row names another component or another permission than the page asks for.
//
//   node tools/v4/lead/pagerows.mjs BACKEND            says what differs
//   node tools/v4/lead/pagerows.mjs BACKEND --write    puts the component and the permissions right
//
// A page that is missing is only printed, because what stands for it on the phone is for a person
// to say.
import { readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

const base = resolve(process.argv[2]);
const writes = process.argv.includes('--write');
await import(`${base}/resources/js/testing/openPage.mjs`);
const { routes } = await import(`${base}/resources/js/router.js`);
const { asksOf } = await import(`${base}/resources/js/testing/pages.mjs`);

const file = `${base}/../docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`;
const lines = readFileSync(file, 'utf8').split('\n');
const start = lines.indexOf('## Every page');
const rows = new Map();
for (let at = start + 1; at < lines.length && !lines[at].startsWith('## '); at++) {
    if (!lines[at].startsWith('| `')) continue;
    const cells = lines[at].split('|').slice(1, -1).map((cell) => cell.trim());
    rows.set(cells[0].replaceAll('`', ''), { at, cells });
}

const center = routes.find(({ path }) => path === '/legal').children.filter(({ component }) => component);
let last = '';
for (const route of center) {
    const address = route.path.replace(/\([^)]*\)/g, '');
    const web = `\`${/pages\/legal\/([^']+)'/.exec(String(route.component))?.[1]}\``;
    const asks = asksOf(route.name).map((key) => `\`${key}\``).join(', ');
    const row = rows.get(address);

    if (!row) {
        console.log(`MISSING after ${last}\n| \`${address}\` | ${web} | ? | ${asks} |`);
    } else if (row.cells[1] !== web || row.cells[3] !== asks) {
        console.log(`${address}: ${row.cells[1]} asks ${row.cells[3]}  ->  ${web} asks ${asks}`);
        lines[row.at] = `| ${[row.cells[0], web, row.cells[2], asks].join(' | ')} |`;
    }
    rows.delete(address);
    last = address;
}
for (const gone of rows.keys()) console.log('NOT IN THE ROUTER', gone);
if (writes) writeFileSync(file, lines.join('\n'));
console.log(`${center.length} pages in the router`);
process.exit(0);
