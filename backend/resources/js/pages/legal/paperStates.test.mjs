/*
 * The pages about papers and letters while there is no answer: asked, refused, asked again, and
 * with no legal person to ask about.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';
import {
    aroundLetters, aroundPapers, letter, letterRow, letters, paper, paperRow, papers,
} from '../../testing/legalPapers.mjs';

const ENTITY = '/legal/entities/1';
const PAGES = [
    ['/legal/documents', `${ENTITY}/documents`, papers([paperRow()]), aroundPapers, /All documents/],
    ['/legal/documents/1', `${ENTITY}/documents/1`, paper(), aroundPapers, /Records it belongs to/],
    ['/legal/correspondence', `${ENTITY}/correspondence`, letters([letterRow()]), aroundLetters, /All letters/],
    ['/legal/correspondence/1', `${ENTITY}/correspondence/1`, letter(), aroundLetters, /What it asks for/],
];

for (const [path, endpoint, answer, around, content] of PAGES) {
    test(`${path} says that it failed, waits with nothing made up, and shows what came`, async () => {
        let failing = true;
        let meanwhile = null;
        let page = null;
        page = await openPage(path, {
            answers: {
                ...around,
                [endpoint]: async () => {
                    if (failing) return new Response('{}', { status: 500 });
                    await new Promise((drawn) => setTimeout(drawn, 0));
                    meanwhile = { text: page.text(), busy: page.all('div').some((piece) => piece.props['aria-busy']) };

                    return answer;
                },
            },
        });

        assert.match(page.text(), /Something went wrong/);
        assert.ok(!/^\d+$/m.test(page.text()), 'a count nobody was given');

        failing = false;
        await page.click('Try again');

        assert.ok(meanwhile.busy, 'the wait is announced');
        assert.ok(!meanwhile.text.includes('Something went wrong') && !/^\d+$/m.test(meanwhile.text));
        assert.match(page.text(), content);
        assert.ok(!page.text().includes('Something went wrong'));
        page.close();
    });

    test(`${path} with no legal person to ask about says so, and asks for nothing`, async () => {
        const page = await openPage(path, {
            answers: { ...around, '/legal/entities': { data: [], meta: { registered: 0, planned: 0, scope: { entity_ids: [] } } } },
        });

        assert.match(page.text(), /No legal entity for these companies|not among|not here|No .* here/i);
        assert.ok(!page.asked.some((request) => request.path.startsWith(`${ENTITY}/`)), 'nothing was asked of an entity nobody chose');
        page.close();
    });
}
