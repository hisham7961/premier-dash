/*
 * There is one Legal & Compliance Center, and other sections open it: they never do its work.
 *
 * A dashboard may say how the companies stand, a cash statement may name a legal cost, an answer may
 * offer a draft. What changes a legal record is sent from the centre's own pages and from nowhere
 * else, so there is one place that asks for the reasons, the papers and the second person.
 *
 * Held over the sources, so that a page written tomorrow is held by having been written. The server
 * is held to the same by `LegalBoundaryTest`.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join, normalize, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = fileURLToPath(new URL('.', import.meta.url));
const read = (file) => readFileSync(join(HERE, file), 'utf8');
const ADDRESSES = 'api/endpoints.js';

const sources = readdirSync(HERE, { recursive: true, withFileTypes: true })
    .filter((entry) => entry.isFile() && /\.(vue|js)$/.test(entry.name))
    .map((entry) => relative(HERE, join(entry.parentPath, entry.name)))
    .filter((file) => !file.startsWith('testing/'));

const isInTheCentre = (file) => /^(pages|components)\/legal\//.test(file);

/** What may be begun from outside, and why. Each ends on a page of the centre or in a file of the reader's own. */
const BEGUN_OUTSIDE = {
    'components/AnswerOffer.vue': {
        acts: ['contractTexts.begin', 'legalWorkspace.advisorPack'],
        because: 'an answer of the assistant offers it, the reader presses, and a draft opens in the centre',
    },
};

/**
 * Every function that sends something to an address of the centre, as `group.function`.
 *
 * An address is written out, or made by one of the short functions at the top of a group.
 */
function legalActs() {
    const source = read(ADDRESSES);
    const makers = [...source.matchAll(/^const (\w+) = (?:.|\n)*?;$/gm)].filter(([text]) => text.includes('/legal/')).map(([, name]) => name);
    const ofTheCentre = new RegExp(`/legal/|\\b(?:${makers.join('|')})\\(`);
    const acts = new Set();

    for (const group of source.split(/^export const /m).slice(1)) {
        const [, name] = /^(\w+)/.exec(group);

        for (const one of group.split(/^    (?=\w+\s*[:(])/m).slice(1)) {
            if (/\bapi\s*\.(post|put|patch|delete)\(/.test(one) && ofTheCentre.test(one)) acts.add(`${name}.${/^(\w+)/.exec(one)[1]}`);
        }
    }

    return acts;
}

/** What a file takes from the list of addresses: the name it has there, by the name it is given here. */
function groupsIn(file, text) {
    const groups = {};

    for (const [, names, from] of text.matchAll(/import\s*\{([^}]*)\}\s*from\s*'([^']+)'/g)) {
        if (!from.startsWith('.') || normalize(join(dirname(file), from)) !== ADDRESSES) continue;

        for (const each of names.split(',').map((name) => name.trim()).filter(Boolean)) {
            const [group, here = group] = each.split(/\s+as\s+/);
            groups[here] = group;
        }
    }

    return groups;
}

/** The acts a file sends. A group it hands on whole counts as all of them, because nothing shows which it meant. */
function sentBy(file, acts) {
    const text = read(file);
    const sent = new Set();

    for (const [here, group] of Object.entries(groupsIn(file, text))) {
        if (![...acts].some((act) => act.startsWith(`${group}.`))) continue;

        const body = text.replace(/import\s*\{[^}]*\}\s*from\s*'[^']+';?/g, '').replace(/\/\*[\s\S]*?\*\/|^\s*\/\/.*$/gm, '');

        for (const [, called] of body.matchAll(new RegExp(`(?<![\\w.$'"/-])${here}\\b(?!['":-])(?:\\?*\\.(\\w+))?`, 'g'))) {
            if (called === undefined) sent.add(`${group}, all of it`);
            else if (acts.has(`${group}.${called}`)) sent.add(`${group}.${called}`);
        }
    }

    return [...sent].sort();
}

/** The files that take something from this one. */
function usersOf(file) {
    return sources.filter((other) => [...read(other).matchAll(/(?:from\s*|import\()'(\.[^']+)'/g)].some(([, from]) => normalize(join(dirname(other), from)) === file));
}

/** A part that only pages of the centre use is a part of the centre, wherever it is kept, and so is what only such a part uses. */
function isOnlyUsedByTheCentre(file, asked = []) {
    const users = usersOf(file).filter((user) => !asked.includes(user));

    return users.length > 0 && users.every((user) => isInTheCentre(user) || isOnlyUsedByTheCentre(user, [...asked, file]));
}

test('the addresses that change a legal record are found where they are written', () => {
    const acts = legalActs();

    assert.ok(acts.size > 200, `${acts.size} were found`);
    for (const act of ['legal.approveRequest', 'risks.record', 'closing.reopen', 'contractTexts.begin']) assert.ok(acts.has(act), act);
    for (const read of ['legal.controlTowerBrief', 'risks.list']) assert.ok(!acts.has(read), `${read} only reads`);
});

test('no page outside the centre sends what changes a legal record', () => {
    const acts = legalActs();
    const outside = [];

    for (const file of sources.filter((one) => one !== ADDRESSES && !isInTheCentre(one))) {
        const beyond = sentBy(file, acts).filter((act) => !BEGUN_OUTSIDE[file]?.acts.includes(act));

        if (beyond.length > 0 && !isOnlyUsedByTheCentre(file)) outside.push(`${file} sends ${beyond.join(', ')}`);
    }

    assert.deepEqual(outside, []);
});

test('what may be begun from outside is still begun there, and says why', () => {
    const acts = legalActs();

    for (const [file, { acts: begun, because }] of Object.entries(BEGUN_OUTSIDE)) {
        assert.deepEqual(sentBy(file, acts), [...begun].sort(), file);
        assert.ok(because.length > 20, file);
    }
});

test('an address of the centre is written in one file, and no other sends to one of its own making', () => {
    const elsewhere = sources
        .filter((file) => file !== ADDRESSES)
        .filter((file) => /\b(?:api|client|http)\s*\.(?:post|put|patch|delete)\(\s*[`'"][^`'"]*\/?legal\//.test(read(file)));

    assert.deepEqual(elsewhere, []);
});

test('every page of the centre stands under its address, and nothing under that address stands elsewhere', () => {
    const routes = [...read('router.js').matchAll(/path: '([^']*)',[\s\S]*?import\('\.\/(pages\/[^']+)'\)/g)].map(([, path, page]) => ({ path, page }));
    assert.ok(routes.length > 150, `${routes.length} were read`);

    const misplaced = routes.filter(({ path, page }) => path.startsWith('/legal') !== isInTheCentre(page));
    assert.deepEqual(misplaced, []);
});
