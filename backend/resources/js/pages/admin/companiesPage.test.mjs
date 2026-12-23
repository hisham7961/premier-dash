import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';
import test from 'node:test';

/*
 * Whether a company appears here at all is the owner's own answer, and this page is the only one
 * that asks for it: the setup guide of an Odoo account sends people here to give it. The server
 * took the answer for months while no page offered it.
 *
 * Read from the real file, as the other tests of this folder do: there is no component harness.
 */
const read = (name) => readFileSync(fileURLToPath(new URL(name, import.meta.url)), 'utf8');
const page = read('./CompaniesPage.vue');
const script = page.slice(0, page.indexOf('<template>'));
const template = page.slice(page.indexOf('<template>'));
const save = script.slice(script.indexOf('async function save('), script.indexOf('onMounted(load)'));

test('each company can be taken out and brought back', () => {
    assert.match(template, /<UiSwitch v-model="draftFor\(company\)\.is_selected"/);
    assert.match(save, /is_selected: draft\.is_selected/, 'and what was chosen is sent');
    assert.match(template, /company\.is_selected === false[^>]*companyHidden/, 'and one that is out says so');
});

test('taking one out is asked about first, and leaving it as it is changes nothing', () => {
    const asked = save.indexOf('window.confirm(');

    assert.ok(asked > 0 && asked < save.indexOf('admin.updateCompany('), 'the question comes before the request');
    assert.match(save, /wasShown && !draft\.is_selected/, 'and only where one that is shown is taken out');
});

test('a refusal puts the switch back to what the server holds', () => {
    assert.match(save.slice(save.indexOf('catch (cause)')), /draft\.is_selected = wasShown/);
});

test('both languages say what taking a company out does and does not do', () => {
    for (const language of ['en', 'ar']) {
        const words = read(`../../i18n/${language}.js`);
        const companies = words.slice(words.indexOf('\n        companies: {', words.indexOf('\n    admin: {')));

        for (const key of ['shown', 'shownHint', 'takeOutConfirm']) {
            assert.match(companies.slice(0, companies.indexOf('\n        },')), new RegExp(`\\b${key}: '`), `${language}: ${key}`);
        }
    }
});
