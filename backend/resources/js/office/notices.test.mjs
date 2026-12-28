/* What others made of the pictures and shapes of the office is written down, file by file, and its licence goes with it. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const at = new URL('../../office/', import.meta.url);
const notices = readFileSync(new URL('NOTICES.md', at), 'utf8');
const files = readdirSync(at, { recursive: true, withFileTypes: true }).filter((one) => one.isFile())
    .map((one) => `${one.parentPath}/${one.name}`.replaceAll('\\', '/').split('/resources/office/')[1].replace(/^\/+/, ''));
/** What we wrote ourselves in words and numbers: the lists of furniture, rooms and people, and where the shade of a piece lies in its picture. */
const OURS = ['NOTICES.md', 'cast.json', 'furniture.json', 'roomsets.json', 'rooms/shade.json'];

test('every shape, movement and picture of the office stands in the notices, by its name or by the figure it belongs to', () => {
    const rest = files.filter((file) => !OURS.includes(file) && !file.startsWith('licences/'));
    assert.ok(rest.length > 100, String(rest.length));
    const unnamed = rest.filter((file) => {
        const [folder, name] = file.split('/');
        const figure = name.split('.')[0];
        return !(notices.includes(`\`${name}\``) || notices.includes(`\`${file}\``) || (['people', 'faces'].includes(folder) && new RegExp(`^\\| \`${figure}(\\.\\*)?\` \\|`, 'm').test(notices)) || notices.includes(`\`${folder}/*\``));
    });
    assert.deepEqual(unnamed, []);
});

test('each source is named with its exact revision and its licence, whose whole text is there', () => {
    for (const [source, licence, words] of [['Microsoft Rocketbox', 'microsoft-rocketbox.txt', /Permission is hereby granted[\s\S]*Copyright|Copyright[\s\S]*Permission is hereby granted/], ['Poly Haven', 'cc0-1.0.txt', /CC0 1\.0|Creative Commons/]]) {
        assert.ok(notices.includes(source) && notices.includes(`licences/${licence}`), source);
        assert.match(readFileSync(new URL(`licences/${licence}`, at), 'utf8'), words);
    }
    assert.match(notices, /revision `[0-9a-f]{40}`/);
    for (const line of notices.split('\n').filter((one) => /^\| `\w+\.webp` \|/.test(one))) assert.match(line, /[0-9a-f]{40}/, line);
    for (const code of ['three.txt', 'yuka.txt']) assert.match(readFileSync(new URL(`licences/${code}`, at), 'utf8'), /The MIT License/);
});

test('every reference of the specification was examined at an exact revision, with its licence and what became of it', () => {
    const read = (path) => readFileSync(new URL(`../../../../docs/${path}`, import.meta.url), 'utf8');
    const cells = (line) => line.split('|').slice(1, -1).map((cell) => cell.trim());
    const asked = read('specifications/MASTER_V6.md').split('| Approved candidate reference |')[1].split('\n').slice(2);
    const names = asked.slice(0, asked.findIndex((line) => !line.startsWith('|'))).map((line) => cells(line)[0].toLowerCase());
    assert.equal(names.length, 10);

    const register = read('v6/VIRTUAL_OFFICE_COMPONENT_AND_ASSET_REGISTER.md');
    const rows = Object.fromEntries(register.split('\n').filter((line) => /^\| \d+ \|/.test(line)).map((line) => [cells(line)[1].toLowerCase(), cells(line)]));
    for (const name of names) {
        const first = name.split(' ')[0];
        const [, , revision, code, assets, fits, verdict] = rows[Object.keys(rows).find((one) => one.split(' ')[0] === first)] ?? [];
        assert.ok(verdict, name);
        assert.match(revision, /[0-9a-f]{8}|\d+\.\d+\.\d+|20\d\d|hash|unknown: page answers 403/, name);
        for (const cell of [code, assets, fits]) assert.ok(cell.length > 2, name);
        assert.match(verdict, /^\*\*(used|adapted|idea only|refused)/, name);
        assert.match(register, new RegExp(`^## \\d+\\. ${first}`, 'im'), name);
    }
    for (const [, licence] of register.matchAll(/`backend\/resources\/office\/(licences\/[\w.-]+)`/g)) assert.ok(files.includes(licence), licence);
});

test('the build writes the notices of the office and of the letters beside the licences of the code, on one page that goes with every copy', () => {
    const build = readFileSync(new URL('../../../vite.config.js', import.meta.url), 'utf8');
    assert.match(build, /license: \{ fileName: LICENCES \}/);
    assert.match(build, /noticesOfOthers\(\),/);
    assert.match(readFileSync(new URL('../pages/SettingsPage.vue', import.meta.url), 'utf8'), /licences\.txt/);
});
