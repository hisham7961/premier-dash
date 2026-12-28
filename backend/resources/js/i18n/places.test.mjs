/*
 * Every place in a sentence is filled by whoever says it.
 *
 * `{count}` in the words and `{ n }` in the call compile, and the page then reads "and {count} more". So what each call
 * hands over is held against the places its words have, in both languages. A call whose words or values are only known
 * as the page runs is left to the look at the pages.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { babelParse, compileScript, compileTemplate, parse } from 'vue/compiler-sfc';
import ar from './ar.js';
import en from './en.js';

const HERE = new URL('../', import.meta.url);
const FORMS = ['zero', 'one', 'two', 'few', 'many', 'other'];
/** Said to the reader as it stands: this is what a person types into an address. */
const MEANT = ['strategy.fetch.lists.addressHint'];

const placesOf = (text) => [...String(text).matchAll(/\{(\w+)\}/g)].map(([, name]) => name);

function placesIn(key) {
    const words = [en, ar].map((dictionary) => key.split('.').reduce((at, step) => at?.[step], dictionary));
    const sentences = words.flatMap((one) => (one !== null && typeof one === 'object' ? (Object.keys(one).every((form) => FORMS.includes(form)) ? Object.values(one) : []) : [one ?? '']));

    return new Set(sentences.flatMap(placesOf));
}

function walk(node, look) {
    if (Array.isArray(node)) return node.forEach((one) => walk(one, look));
    if (node === null || typeof node !== 'object') return undefined;
    if (typeof node.type === 'string') look(node);

    return Object.entries(node).forEach(([key, value]) => { if (key !== 'loc') walk(value, look); });
}

const nameOf = (called) => (called.type === 'Identifier' ? called.name : called.type === 'MemberExpression' && !called.computed ? called.property.name : null);

/** The keys a call may name, where the text says them; null where only the running page knows. */
function keysIn(node) {
    if (node?.type === 'StringLiteral') return [node.value];
    if (node?.type === 'TemplateLiteral' && node.expressions.length === 0) return [node.quasis[0].value.cooked];
    if (node?.type !== 'ConditionalExpression') return null;
    const [one, other] = [keysIn(node.consequent), keysIn(node.alternate)];

    return one && other ? [...one, ...other] : null;
}

/** The names a call hands over; null where only the running page knows. */
function givenIn(node) {
    if (!node) return [];
    if (node.type !== 'ObjectExpression' || node.properties.some(({ type }) => type === 'SpreadElement')) return null;

    return node.properties.map(({ key }) => key.name ?? key.value);
}

const PLAIN = { t: { before: '', after: '', at: 1, counts: false }, tn: { before: '', after: '', at: 2, counts: true } };

/** `const word = (key, values) => t(`a.b.${key}`, values)`: a name that says sentences under a beginning of their own. */
function wayOf({ id, init }) {
    const call = init?.type === 'ArrowFunctionExpression' && init.body.type === 'CallExpression' ? init.body : null;
    const plain = call ? PLAIN[nameOf(call.callee)] : null;
    const [first] = call?.arguments ?? [];
    if (!plain || first?.type !== 'TemplateLiteral' || first.expressions.length !== 1 || first.expressions[0].name !== init.params[0]?.name) return null;
    const values = call.arguments[plain.at];
    const at = values?.type === 'Identifier' ? init.params.findIndex((one) => (one.left ?? one).name === values.name) : -1;

    return [id.name, { before: first.quasis[0].value.cooked, after: first.quasis[1].value.cooked, at, counts: plain.counts, given: at < 0 ? givenIn(values) : null }];
}

function codeOf(file) {
    const source = readFileSync(new URL(file, HERE), 'utf8');
    if (file.endsWith('.js')) return [source];
    const { descriptor } = parse(source, { filename: file });
    const drawn = descriptor.template ? compileTemplate({
        source: descriptor.template.content, filename: file, id: file,
        compilerOptions: { bindingMetadata: descriptor.scriptSetup ? compileScript(descriptor, { id: file }).bindings : {}, prefixIdentifiers: true, mode: 'module' },
    }).code : null;

    return [descriptor.script?.content, descriptor.scriptSetup?.content, drawn].filter(Boolean);
}

test('every place in a sentence is filled by whoever says it', () => {
    const files = readdirSync(fileURLToPath(HERE), { recursive: true }).filter((file) => /\.(vue|js)$/.test(file) && !file.startsWith('i18n/'));
    const open = [];
    let looked = 0;

    for (const file of files) {
        const parts = codeOf(file).map((code) => babelParse(code, { sourceType: 'module' }));
        const ways = Object.entries(PLAIN);
        walk(parts, (node) => { const way = node.type === 'VariableDeclarator' ? wayOf(node) : null; if (way) ways.push(way); });

        walk(parts, (node) => {
            const keys = node.type === 'CallExpression' ? keysIn(node.arguments[0]) : null;
            const its = keys ? ways.filter(([name]) => name === nameOf(node.callee)).map(([, way]) => way) : [];
            const given = its.map((way) => (way.at < 0 ? way.given : givenIn(node.arguments[way.at])));
            if (its.length === 0 || given.includes(null)) return;
            looked += 1;

            // Two parts of one file may each have a `word` of their own, and which of them this is stands nowhere: one that fits is enough.
            const left = its.map((way, nth) => keys.map((key) => way.before + key + way.after).filter((key) => !MEANT.includes(key))
                .flatMap((key) => [...placesIn(key)].filter((place) => !given[nth].includes(place) && !(way.counts && place === 'n')).map((place) => `${file}: {${place}} of ${key}`)));
            if (left.every((one) => one.length > 0)) open.push(...left[0]);
        });
    }

    assert.ok(looked > 20000, `only ${looked} sentences were looked at`);
    assert.deepEqual(open, []);
});
