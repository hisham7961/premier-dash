/*
 * What a register of the legal center says it is narrowed to is what it asks the server for.
 *
 * A page draws the chosen country, activity, day and legal form in words above its rows, and sends them
 * with its question. Written in two places, the two can part, and a page that says "Kuwait" over the rows of
 * every country is wrong in every row. Read out of the pages themselves, so a new page is held too,
 * and out of the handset's, which must narrow by the same things.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const PAGES = new URL('../pages/legal/', import.meta.url);
const SCREENS = new URL('../../../../mobile/lib/ui/screens/legal/', import.meta.url);

/** The screens of the handset that are not called after the page. The rest are found by its name. */
const CALLED_OTHERWISE = {
    ComplianceModulePage: 'compliance_area_screen.dart',
    ComplianceWorkspacePage: 'compliance_screen.dart',
    EngagementsPage: 'advisers_screen.dart',
    // The page of one company has the name of the web's list of them, which is a screen of its own there.
    EntitiesPage: 'companies_screen.dart',
};

const parts = (words) => [...words.matchAll(/'(place|activity|day|form)'/g)].map(([, part]) => part);
const once = (list) => [...new Set(list)].sort();

const pages = readdirSync(PAGES).filter((name) => name.endsWith('Page.vue')).map((name) => {
    const source = readFileSync(new URL(name, PAGES), 'utf8');
    const script = source.slice(0, source.indexOf('</script>'));

    return {
        name: name.replace('.vue', ''),
        says: once(parts(source.match(/:follows="\[([^\]]*)\]"/)?.[1] ?? '')),
        sends: once([
            ...[...script.matchAll(/\[((?:'(?:place|activity|day|form)'(?:, )?)+)\]/g)].flatMap(([, list]) => parts(list)),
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
    const differ = following.map(({ name, says }) => {
        const file = CALLED_OTHERWISE[name] ?? `${name.replace(/Page$/, '').replace(/(?<!^)([A-Z])/g, '_$1').toLowerCase()}_screen.dart`;
        const source = readFileSync(new URL(file, SCREENS), 'utf8');
        const stated = source.match(/follows: const \{([^}]*)\}/)?.[1] ?? '';
        const phone = once([...stated.matchAll(/ViewPart\.(\w+)/g)].map(([, part]) => part));

        return phone.join() === says.join() ? null : `${file} follows ${phone.join(', ') || 'nothing'}, and the web ${says.join(', ')}`;
    });

    assert.deepEqual(differ.filter(Boolean), []);
});
