/*
 * What a register of the legal center says it is narrowed to is what it asks the server for.
 *
 * A page draws the chosen country, activity and day in words above its rows, and sends them with its
 * question. Written in two places, the two can part, and a page that says "Kuwait" over the rows of
 * every country is wrong in every row. Read out of the pages themselves, so a new page is held too,
 * and out of the handset's, which must narrow by the same things.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readdirSync, readFileSync } from 'node:fs';

const PAGES = new URL('../pages/legal/', import.meta.url);
const SCREENS = new URL('../../../../mobile/lib/ui/screens/legal/', import.meta.url);

/** Pages with no list of their own to narrow on the handset, and why. */
const NOT_ON_THE_HANDSET = {
    EntitiesPage: 'the handset opens one company at a time',
    TaxRegistrationsPage: 'the handset has no page of its own for registrations',
};

const parts = (words) => [...words.matchAll(/'(place|activity|day)'/g)].map(([, part]) => part);
const once = (list) => [...new Set(list)].sort();

const pages = readdirSync(PAGES).filter((name) => name.endsWith('Page.vue')).map((name) => {
    const source = readFileSync(new URL(name, PAGES), 'utf8');
    const script = source.slice(0, source.indexOf('</script>'));

    return {
        name: name.replace('.vue', ''),
        says: once(parts(source.match(/:follows="\[([^\]]*)\]"/)?.[1] ?? '')),
        sends: once([
            ...[...script.matchAll(/\[((?:'(?:place|activity|day)'(?:, )?)+)\]/g)].flatMap(([, list]) => parts(list)),
            // Read from the store where the answer holds every activity already.
            ...(/\bselection\.activity\b/.test(script) ? ['activity'] : []),
        ]),
    };
});
const following = pages.filter(({ says, sends }) => says.length + sends.length > 0);

test('a page asks for exactly what it says it is narrowed to', () => {
    assert.ok(following.length >= 14, `only ${following.length} pages follow the center's choice`);

    assert.deepEqual(following.filter(({ says, sends }) => says.join() !== sends.join()), []);
});

test('the handset narrows the same pages by the same things', () => {
    const differ = following.filter(({ name }) => !(name in NOT_ON_THE_HANDSET)).map(({ name, says }) => {
        const file = `${name.replace(/Page$/, '').replace(/(?<!^)([A-Z])/g, '_$1').toLowerCase()}_screen.dart`;
        const source = readFileSync(new URL(file, SCREENS), 'utf8');
        const stated = source.match(/follows: (?:const \{([^}]*)\}|ViewPart\.values)/);
        const phone = stated === null ? [] : stated[1] === undefined
            ? ['activity', 'day', 'place']
            : once([...stated[1].matchAll(/ViewPart\.(\w+)/g)].map(([, part]) => part));

        return phone.join() === says.join() ? null : `${file} follows ${phone.join(', ') || 'nothing'}, and the web ${says.join(', ')}`;
    });

    assert.deepEqual(differ.filter(Boolean), []);
});

test('a page excused from the handset is one the handset does not have', () => {
    assert.equal(existsSync(new URL('tax_registrations_screen.dart', SCREENS)), false, NOT_ON_THE_HANDSET.TaxRegistrationsPage);
    assert.doesNotMatch(readFileSync(new URL('entities_screen.dart', SCREENS), 'utf8'), /\bPagedRows\b/, NOT_ON_THE_HANDSET.EntitiesPage);
});
