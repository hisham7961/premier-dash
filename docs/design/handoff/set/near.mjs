// near.mjs — the web's tests that take in what you have changed, and no others: seconds instead of the minutes all 313 files take.
//   cd /tmp/premier-v4/wt/KEY; node /tmp/premier-v4/tools/near.mjs            what this tree has changed since it last took in the design branch, committed or not
//   node …/near.mjs FILE…                                                     what takes in these files (components/marks/GateLine.vue, pages/legal/RisksPage.vue)
//   … --list                                                                  only says which they are
// A part that stands on many pages (a tile, the table, the words of both languages) is in too many tests: its own and the eight that take in the fewest
// other things are run here, and all others on GitHub's machines over every joined head (what fails there is told to whoever wrote it).
import { execFileSync, spawnSync } from 'node:child_process'; import { existsSync, readFileSync, readdirSync } from 'node:fs'; import { basename, resolve } from 'node:path';
const args = process.argv.slice(2), S = '/tmp/premier-v4', READ = `${S}/tmp/machine/tests/read`, NEAREST = 8, EVERYTHING = 1000;
const root = execFileSync('git', ['rev-parse', '--show-toplevel'], { encoding: 'utf8' }).trim(), git = (...a) => execFileSync('git', ['-C', root, '-c', 'core.quotepath=off', ...a], { encoding: 'utf8' }).split('\n').filter(Boolean);
const guards = new Set(readFileSync(`${S}/tmp/guards.txt`, 'utf8').split(/\s+/).filter(Boolean).map((one) => `backend/${one}`));
const read = readdirSync(READ).map((name) => JSON.parse(readFileSync(`${READ}/${name}`, 'utf8'))).filter(({ test }) => existsSync(`${root}/${test}`) && !guards.has(test));
/** A test that takes in half of the program is about something else than the part that was changed. */
const wide = new Map(read.map(({ test, files }) => [test, files.length]));
const named = args.filter((one) => !one.startsWith('--'));
const all = git('ls-files', 'backend/resources/js', 'backend/lang');
const changed = named.length ? named.flatMap((one) => { const at = resolve(one).startsWith(`${root}/`) && existsSync(one) ? [resolve(one).slice(root.length + 1)] : all.filter((file) => file.endsWith(one.replace(/^.*resources\/js\//, '/').replace(/^(?!\/)/, '/'))); if (!at.length) console.log(`there is no ${one}`); return at; })
    : [...new Set([...git('diff', '--name-only', git('merge-base', 'HEAD', 'claude/premier-design-system')[0]), ...git('ls-files', '--others', '--exclude-standard')])];
const web = changed.filter((file) => file.startsWith('backend/') && !/\.(php|md|css)$/.test(file) && !/i18n\/(.*\/)?(ar|en|words|enterprise)\.js$|locale-keys|literals\.json/.test(file));
const mine = new Map(), why = (test, file) => mine.set(test, [...(mine.get(test) ?? []), file]);
for (const file of web) {
    if (file.endsWith('.test.mjs')) { if (existsSync(`${root}/${file}`) && !guards.has(file)) why(file, 'itself'); continue; }
    const holds = read.filter(({ files }) => files.includes(file)).sort((one, other) => one.files.length - other.files.length).map(({ test }) => test), name = basename(file).replace(/\.\w+$/, '');
    if (!holds.length && /\.(vue|m?js)$/.test(file)) console.log(`no test takes in ${file.replace('backend/resources/js/', '')}`);
    const own = holds.filter((test) => basename(test).toLowerCase().startsWith(name.toLowerCase()) || test.startsWith(file.replace(/[^/]+$/, '')) && readFileSync(`${root}/${test}`, 'utf8').includes(name));
    const near = new Set([...own, ...holds.slice(0, NEAREST).filter((test) => wide.get(test) <= EVERYTHING)]);
    for (const test of near) why(test, file);
    if (near.size < holds.length) console.log(`${file.replace('backend/resources/js/', '')} is in ${holds.length} tests: the nearest ${near.size} are run here, the others on GitHub`);
}
// Words that are no longer said as they were: a test that asks for the old ones is named.
if (!named.length) {
    const since = git('merge-base', 'HEAD', 'claude/premier-design-system')[0], gone = new Set();
    for (const line of git('diff', '-U0', since, '--', 'backend/resources/js/i18n', 'backend/lang')) { const said = /^-(?!--).*?[:=>]\s*(['"`])(.{8,}?)\1,?\s*$/.exec(line)?.[2]; if (said && !said.includes('{')) gone.add(said.replaceAll("\\'", "'")); }
    if (gone.size && gone.size < 400) for (const test of all.filter((file) => file.endsWith('.test.mjs') && !guards.has(file) && existsSync(`${root}/${file}`))) { const text = readFileSync(`${root}/${test}`, 'utf8'); const said = [...gone].find((one) => text.includes(one)); if (said) why(test, `“${said.slice(0, 40)}”`); }
}
const tests = [...mine.keys()].sort(); console.log(`${tests.length} files of tests for ${web.length} changed`);
if (args.includes('--list')) { for (const [test, files] of mine) console.log(`  ${test.replace('backend/resources/js/', '')}  ← ${files.slice(0, 3).map((one) => one.replace('backend/resources/js/', '')).join(', ')}`); process.exit(0); }
if (!tests.length) process.exit(0);
const run = spawnSync(process.execPath, ['--test', '--test-concurrency=2', '--test-reporter=tap', '--import', `${S}/tools/near-read.mjs`, ...tests.map((one) => `${root}/${one}`)], { cwd: `${root}/backend`, encoding: 'utf8', maxBuffer: 1 << 28, timeout: 540_000 });
const lines = run.stdout.split('\n'); let on = 0;
for (const line of lines) { if (/^\s*not ok/.test(line)) on = 34; if (/^\s*(ok \d|# Subtest)/.test(line)) on = 0; if (on > 0 && !/^\s*(---|type:|failureType|code:|name:|duration_ms|stack:|\.\.\.$|at |async )|node:internal/.test(line)) { console.log(line.slice(0, 200)); on -= 1; } }
console.log(lines.filter((line) => /^# (pass|fail|cancelled [1-9])/.test(line)).join('  ') || run.stderr.slice(-600)); if (run.status) console.log('Not all of it passed. A test that was cancelled never ran to its end: its file waits for something that does not come.'); process.exit(run.status ?? 1);
