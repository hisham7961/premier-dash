/*
 * `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md` says where every page of the center stands on each client,
 * and why where it stands on one alone. A page that is added, moved or taken away is said there too.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import '../../testing/openPage.mjs';
import { LEGAL_MODULES } from '../../lib/legalModules.js';
import en from '../../i18n/en.js';

const { asksOf } = await import('../../testing/pages.mjs');
const { routes } = await import('../../router.js');

const ROOT = new URL('../../../../../', import.meta.url);
const read = (path) => readFileSync(new URL(path, ROOT), 'utf8');
const SCREENS = 'mobile/lib/ui/screens/legal/';

const said = read('docs/v4/LEGAL_NAVIGATION_AND_PARITY.md');
const codes = (cell) => [...cell.matchAll(/`([^`]+)`/g)].map(([, code]) => code);
const names = (cell) => cell.split(', ').filter(Boolean);

/** The rows of the tables under one heading, a cell to each column. */
function rows(heading) {
    const from = said.indexOf(`\n## ${heading}\n`);
    assert.notEqual(from, -1, `there is no part called "${heading}"`);

    return said.slice(from + 4).split('\n## ')[0].split('\n')
        .filter((line) => line.startsWith('|') && !line.startsWith('|--'))
        .map((line) => line.split('|').slice(1, -1).map((cell) => cell.trim()))
        .filter(([first]) => !['§', 'Address', 'Name'].includes(first));
}

const pages = rows('Every page').map(([address, web, phone, asks]) => ({ address: codes(address)[0], web: codes(web)[0], phone, asks: codes(asks) }));
const sections = rows('The owner\'s sections').map(([number, , entry, where, web, phone, only]) => ({ number: Number(number), entries: names(entry), where: codes(where), web, phone, only: names(only) }));
const reasons = rows('Only on the web').map(([name, named, what, why, instead]) => ({ name, named: codes(named)[0], what, why, instead }));

/** The router's own pages, an address without the pattern a number has to fit. */
const center = routes.find(({ path }) => path === '/legal').children.filter(({ component }) => component).map((route) => ({
    address: route.path.replace(/\([^)]*\)/g, ''),
    web: /pages\/legal\/([^']+)'/.exec(String(route.component))?.[1],
    asks: asksOf(route.name),
}));

test('every page of the center stands in the table once, and the table names no other', () => {
    assert.ok(center.length > 100, `read ${center.length} pages`);
    assert.deepEqual(center.map(({ address }) => address).filter((one) => !pages.some(({ address }) => address === one)), [], 'add these to the table');
    assert.deepEqual(pages.map(({ address }) => address).filter((one) => !center.some(({ address }) => address === one)), [], 'these are no pages any more');
    assert.equal(new Set(pages.map(({ address }) => address)).size, pages.length, 'one stands there twice');
});

test('each row says which page opens and what it asks for', () => {
    for (const { address, web, asks } of center) {
        const row = pages.find((one) => one.address === address);

        assert.deepEqual([row?.web, row?.asks], [web, asks], address);
    }
});

test('each page is on the phone as well, or the reason why not is given', () => {
    const phone = readdirSync(new URL('mobile/lib/', ROOT), { recursive: true }).filter((name) => name.endsWith('.dart')).map((name) => ({ name, text: read(`mobile/lib/${name}`) }));
    const problems = [];

    for (const { address, phone: cell } of pages) {
        const [, reason] = /^web only: (.+)$/.exec(cell) ?? [];

        if (reason) {
            if (!reasons.some(({ name }) => name === reason)) problems.push(`${address}: no reason is called "${reason}"`);
            continue;
        }
        if (codes(cell).length === 0) problems.push(`${address}: neither a screen nor a reason`);

        for (const file of codes(cell)) {
            if (!existsSync(new URL(SCREENS + file, ROOT))) { problems.push(`${address}: ${file} is not there`); continue; }

            // A screen nothing opens is not on the phone.
            const drawn = [...read(SCREENS + file).matchAll(/^class (\w+) extends/gm)].map(([, name]) => name);
            const opens = new RegExp(`\\b(?:${drawn.join('|')})(?:\\.\\w+)?\\(`);
            if (!phone.some(({ name, text }) => !name.endsWith(`/${file}`) && opens.test(text))) problems.push(`${address}: nothing opens ${file}`);
        }
    }

    assert.deepEqual(problems, []);
});

test('a link to a record opens the screen that is named here', () => {
    const links = read(`${SCREENS}legal_records.dart`);
    const wrong = [];
    let compared = 0;

    // `'/legal/status' => DutyScreen(…)`, where the number of the record has been taken off.
    for (const [, written, arm] of links.matchAll(/^ {4}((?:'\/legal[^']*'(?: \|\| )?)+)[^=]*=>([\s\S]*?)(?=^ {4}(?:'|_))/gm)) {
        const screen = /\b(\w+Screen)\(/.exec(arm)[1];

        for (const [, link] of written.matchAll(/'([^']+)'/g)) {
            // The record's page, or the page itself where the link is to no record.
            const files = pages.filter(({ address }) => address === link || (address.startsWith(`${link}/:`) && !address.slice(link.length + 2).includes('/'))).flatMap(({ phone }) => codes(phone));
            compared += 1;
            if (!files.some((file) => read(SCREENS + file).includes(`class ${screen} extends`))) wrong.push(`${link} opens ${screen}`);
        }
    }

    assert.ok(compared > 35, `compared ${compared} links`);
    assert.deepEqual(wrong, []);
});

test('the pages in the navigation of the phone are the ones named here', () => {
    const list = read(`${SCREENS}legal_modules.dart`);
    const [, modules] = /enum LegalModule implements CenterPage<LegalGroup> \{([\s\S]*?);\n/.exec(list);
    const offered = [...modules.matchAll(/^ {2}(\w+)\(LegalGroup\.\w+\)/gm)].map(([, name]) => name);
    const kept = [.../legalWebOnly = <String, String>\{([\s\S]*?)\n\};/.exec(list)[1].matchAll(/^ {2}'(\w+)':/gm)].map(([, name]) => name);

    assert.ok(offered.length > 25 && kept.length > 0);
    // Whatever the phone leaves out of its navigation is explained here, and nothing else is.
    assert.deepEqual(reasons.map(({ named }) => named).filter(Boolean).sort(), kept.sort());

    for (const { key, to } of LEGAL_MODULES) {
        const { phone } = pages.find(({ address }) => address === to);

        if (kept.includes(key)) {
            assert.equal(phone, `web only: ${reasons.find(({ named }) => named === key).name}`, to);
            continue;
        }

        assert.ok(offered.includes(key), `${key} is not in the phone's navigation`);
        const drawn = new RegExp(`^ {4}(?:\\w+ \\|\\| )*${key}(?: \\|\\| \\w+)* => (\\w+)\\(`, 'm').exec(list)?.[1];
        assert.ok(codes(phone).some((file) => read(SCREENS + file).includes(`class ${drawn} extends`)), `${to} opens ${drawn} on the phone, and not ${phone}`);
    }
});

test('each section of the owner says where it is, and every entry of the navigation belongs to one', () => {
    assert.deepEqual(sections.map(({ number }) => number), Array.from({ length: 34 }, (_, at) => at + 1));

    const called = new Map(LEGAL_MODULES.map(({ key, to }) => [en.legal.modules[key], to]));
    for (const { number, entries, where, web, phone, only } of sections) {
        const addresses = where.filter((one) => one.startsWith('/legal'));

        assert.deepEqual(addresses.filter((one) => !pages.some(({ address }) => address === one)), [], `section ${number} names no page`);
        for (const entry of entries) {
            const at = called.get(entry);
            assert.ok(at && addresses.some((one) => one === at || one.startsWith(`${at}/`)), `section ${number}: "${entry}" is not at an address it names`);
        }
        for (const status of [web, phone]) assert.ok(['yes', 'reads', 'not yet', 'no page'].includes(status), `section ${number} says "${status}"`);
        assert.deepEqual(only.filter((name) => !reasons.some((one) => one.name === name)), [], `section ${number}`);
        // What the pages of a section leave out on the phone is said beside the section.
        for (const { phone: cell } of pages.filter(({ address }) => addresses.includes(address))) {
            const [, reason] = /^web only: (.+)$/.exec(cell) ?? [];
            if (reason) assert.ok(only.includes(reason), `section ${number} does not say "${reason}"`);
        }
    }

    assert.deepEqual([...called.keys()].filter((name) => !sections.some(({ entries }) => entries.includes(name))), [], 'these belong to no section');
    assert.deepEqual(pages.map(({ address }) => address).filter((one) => !sections.some(({ where }) => where.includes(one))), [], 'no section names these pages');
    assert.deepEqual(reasons.filter(({ what, why, instead }) => !what || !why || !instead).map(({ name }) => name), []);
});
