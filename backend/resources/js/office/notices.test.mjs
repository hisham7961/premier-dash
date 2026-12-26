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

test('the build writes the notices of the office beside the licences of the code, on one page that goes with every copy', () => {
    const build = readFileSync(new URL('../../../vite.config.js', import.meta.url), 'utf8');
    assert.match(build, /license: \{ fileName: LICENCES \}/);
    assert.match(build, /noticesOfTheOffice\(\),/);
    assert.match(readFileSync(new URL('../pages/SettingsPage.vue', import.meta.url), 'utf8'), /licences\.txt/);
});
