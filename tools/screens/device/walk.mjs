/*
 * Goes through the app on a telephone that stands on this machine, as a person would, and looks at its screen from outside: with the
 * clock and the line to swipe that the telephone draws, its keyboard, its letters made larger in its settings, its own way back.
 *
 *   node tools/screens/device/walk.mjs android|ios HOME
 *
 * `server.sh` and `phone.sh` made ready what it needs in HOME. The hand is `mobile/test/device.dart`: it asks here what to do next and
 * says what came of it. HOME/pictures takes the pictures and HOME/walk.md what was found. It ends with 1 where something broke, could
 * not be opened, or came out empty.
 */
import { execFileSync, spawnSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { join, resolve } from 'node:path';
import { setTimeout as rest } from 'node:timers/promises';

const [system, folder] = process.argv.slice(2);
const HOME = resolve(folder);
const APP = { android: 'com.premiercare.premier_dashboard', ios: 'com.premiercare.premierDashboard' }[system];
const run = (words, how = {}) => execFileSync(words[0], words.slice(1), { maxBuffer: 1 << 28, ...how });
const adb = (...words) => run(['adb', ...words]);
const sim = (...words) => run(['xcrun', 'simctl', ...words]);

/** What only the telephone itself can do. */
const PHONE = {
    android: {
        start: () => adb('shell', 'am', 'start', '-n', `${APP}/.MainActivity`),
        look: (to) => writeFileSync(to, adb('exec-out', 'screencap', '-p')),
        letters: (size) => adb('shell', 'settings', 'put', 'system', 'font_scale', `${size}`),
        night: (on) => adb('shell', 'cmd', 'uimode', 'night', on ? 'yes' : 'no'),
        back: () => adb('shell', 'input', 'keyevent', 'KEYCODE_BACK'),
        leave: () => adb('shell', 'input', 'keyevent', 'KEYCODE_HOME'),
        said: () => adb('logcat', '-d', '-s', 'flutter:*', 'AndroidRuntime:E', 'DEBUG:F').toString(),
    },
    ios: {
        start: () => sim('launch', 'booted', APP),
        look: (to) => sim('io', 'booted', 'screenshot', to),
        letters: (size) => sim('ui', 'booted', 'content_size', size > 1.5 ? 'accessibility-large' : size > 1 ? 'extra-extra-large' : 'large'),
        night: (on) => sim('ui', 'booted', 'appearance', on ? 'dark' : 'light'),
        // Apple's telephones have no such key: a person draws the page away from the edge it came from.
        back: null,
        leave: () => sim('launch', 'booted', 'com.apple.Preferences'),
        said: () => '',
    },
}[system];

/** The hand waits here for the next thing to do. */
let ask = null; let waits = null;
const server = createServer((question, answer) => {
    let said = '';
    question.on('data', (part) => { said += part; }).on('end', () => {
        const came = JSON.parse(said);
        waits = (next) => { waits = null; answer.setHeader('Content-Type', 'application/json').end(JSON.stringify(next)); };
        const taken = ask; ask = null; taken?.(came);
    });
}).listen(8401, '0.0.0.0');
const came = () => new Promise((on, off) => {
    const late = setTimeout(() => off(new Error('the hand says nothing any more')), 90_000);
    ask = (what) => { clearTimeout(late); on(what); };
});
const tell = (next) => { const answer = came(); waits(next); return answer; };

const rows = []; let wrong = 0;
const shown = (some) => (some?.length ? `${some[0]} / ${some[1]}` : '');
/** One thing done, looked at and written down. */
async function step(name, next, { looks = true, may = [] } = {}) {
    const said = await tell(next);
    if (looks) { mkdirSync(join(HOME, 'pictures'), { recursive: true }); PHONE.look(join(HOME, 'pictures', `${String(rows.length).padStart(3, '0')}-${name}.png`)); }
    const faults = [said.cannot, ...(said.broke ?? []), ...(said.refused ?? [])].filter((one) => one && !may.some((fine) => fine.test(one)));
    if (said.words < 3) faults.push(`only ${said.words} texts on the screen`);
    if (faults.length > 0) wrong += 1;
    rows.push(`| ${name} | ${next.to ?? next.words ?? next.do} | ${said.words} | ${said.frames ?? ''} | ${shown(said.built)} | ${shown(said.drawn)} | ${faults.join('; ').replaceAll('|', '\\|')} |`);
    console.log(rows.at(-1));

    return said;
}

const who = JSON.parse(readFileSync(join(HOME, 'who.json'), 'utf8'));
const PAGES = [
    '/legal/status', '/legal/calendar', '/legal/risks', '/legal/documents', '/legal/closing', '/legal/closing/2', '/legal/filings', '/legal/tax-position/workings', '/legal/entities', '/legal/simulator',
    '/strategy', '/strategy/competitors', '/strategy/brand-score', '/strategy/portfolio', '/strategy/forecasts', '/strategy/war-room',
    '/workforce/tower', '/workforce/rooms', '/workforce/organisation', '/workforce/day', '/workforce/costs', '/workforce/work',
    '/enterprise/money', '/enterprise/integrations/files', '/finance', '/finance/consolidation', '/finance/account-kinds', '/cash-flow', '/insights',
    `/orders/${who.order}`, `/invoices/${who.invoice}`, '/products/1', '/admin/odoo', '/admin/sync', '/admin/errors',
];
const plain = (address) => address.replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

const first = came();
PHONE.letters(1); PHONE.night(true); PHONE.start();
const start = await first;
console.log(readFileSync(join(HOME, 'phone.txt'), 'utf8').trim(), JSON.stringify(start));

// The way in, as a person takes it.
await step('door', { do: 'wait', for: 500 });
await step('door-name', { do: 'write', at: 0, words: who.name });
await step('door-word', { do: 'write', at: 1, words: who.word });
await step('home', { do: 'press', kind: 'FilledButton' });
await step('home-further', { do: 'drag', by: 620 });
for (const at of [1, 2, 3, 4]) await step(`place-${at}`, { do: 'place', at });
await step('place-0', { do: 'place', at: 0 });

/**
 * A page opened by its address. The server here is PHP's own, which hangs up on a line that has rested a while; what is asked in that
 * very moment breaks off, and the page says that nothing answers. It is looked at as it says so, and opened once more.
 */
async function open(name, address) {
    const said = await step(name, { do: 'go', to: address }, { may: [/^ClientException/] });
    if (!said.refused?.some((one) => one.startsWith('ClientException'))) return;
    await tell({ do: 'home' });
    await step(`${name}-again`, { do: 'go', to: address });
}

for (const address of PAGES) {
    await open(plain(address), address);
    await step(`${plain(address)}-further`, { do: 'drag', by: 620 });
    await tell({ do: 'home' });
}

// The same in the other language and on white, and with the letters a telephone is set to for tired eyes.
await tell({ do: 'dress', language: 'en', theme: 'light' });
await step('en-light-home', { do: 'place', at: 0 });
for (const address of PAGES.filter((_, at) => at % 5 === 0)) { await open(`en-light-${plain(address)}`, address); await tell({ do: 'home' }); }
await tell({ do: 'dress', language: 'ar', theme: 'system' });
PHONE.letters(1.6);
await step('large-home', { do: 'place', at: 0 });
for (const address of PAGES.filter((_, at) => at % 5 === 2)) { await open(`large-${plain(address)}`, address); await tell({ do: 'home' }); }
PHONE.letters(1); PHONE.night(false);
await step('system-light', { do: 'place', at: 0 });
PHONE.night(true);
await step('system-dark', { do: 'wait', for: 400 });

// The telephone's own way back, and coming back to the app after another.
await tell({ do: 'go', to: '/legal/risks' });
if (PHONE.back) { PHONE.back(); await rest(900); } else await tell({ do: 'drag', from: 0.995, across: -330 });
await step('after-back', { do: 'wait', for: 400 });
await tell({ do: 'go', to: '/strategy' });
PHONE.leave(); await rest(2500); PHONE.start(); await rest(1500);
await step('come-back', { do: 'wait', for: 400 });
await tell({ do: 'home' });

// No server: the page says so and offers to try again, and is there again once it is.
const pid = Number(readFileSync(join(HOME, 'server.pid'), 'utf8'));
spawnSync('pkill', ['-STOP', '-f', 'tour/serve.php']); process.kill(pid, 0);
const lost = tell({ do: 'go', to: '/legal/calendar' });
await rest(4000);
PHONE.look(join(HOME, 'pictures', '900-while-no-answer-comes.png'));
spawnSync('pkill', ['-CONT', '-f', 'tour/serve.php']);
await lost;
await step('answer-came', { do: 'wait', for: 1500 });
waits({ do: 'end' });

const log = PHONE.said().split('\n').filter((line) => /EXCEPTION|Error|FATAL|overflow/.test(line)).slice(0, 40);
writeFileSync(join(HOME, 'walk.md'), [
    `# The app on ${system === 'android' ? "Android's emulator" : "Apple's simulator"}`, '', readFileSync(join(HOME, 'phone.txt'), 'utf8').trim(), '',
    `Size ${start.size}, ${start.ratio} points to one; ${start.above} above and ${start.below} below are the telephone's own.`, '',
    `${rows.length} things done, ${wrong} of them with something to say.`, '',
    '| Step | What | Texts | Frames | Built: middle / longest, ms | Drawn | What is wrong |', '|---|---|---|---|---|---|---|', ...rows, '',
    ...(log.length > 0 ? ['## What the telephone wrote down', '', '```', ...log, '```'] : []),
].join('\n'));
console.log(`${rows.length} things done, ${wrong} with something to say.`);
server.close(); server.closeAllConnections();
process.exit(wrong > 0 ? 1 : 0);
