/*
 * Writes the invented answers the pages of the web are tested with for the tests of the phone, so that both
 * read the same shapes: `resources/js/testing/workforce<Piece>.mjs` becomes
 * `tools/screens/fixtures/workforce-<piece>.json`, an answer for each address of the office 21.
 *
 *     node tools/v6/phone_answers.mjs cost quality gov
 */
import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const office = '/workforce/offices/21';
/** Where the tests of the web name each answer beside its page, the addresses stand here. */
const ADDRESSES = {
    quality: (its) => ({
        [`${office}/quality`]: its.quality(), [`${office}/quality/reviews`]: its.reviews(), [`${office}/quality/reviews/41`]: its.review(), [`${office}/quality/reviews/42`]: its.contradiction(),
        [`${office}/quality/rules`]: its.rules(), [`${office}/orders/4/quality`]: its.workQuality(), [`${office}/performance`]: its.performance(), [`${office}/performance/12`]: its.oneOf(),
        [`${office}/quality/advice`]: its.advice(), '/workforce/center/advice/sharing': its.sharing(), [`${office}/quality/models`]: its.models(),
    }),
};
/** An answer that is worked out of the question is given for the question without any narrowing. */
const said = (answer, path) => (typeof answer === 'function' ? answer({ path, query: new URLSearchParams() }) : answer);

for (const piece of process.argv.slice(2)) {
    const name = piece[0].toUpperCase() + piece.slice(1);
    const from = await import(join(root, 'backend/resources/js/testing', `workforce${name}.mjs`));
    const answers = Object.entries((from[`${piece}Answers`] ?? (() => ADDRESSES[piece](from)))()).filter(([path, answer]) => answer !== undefined && path !== '/workforce/center/offices').map(([path, answer]) => [path, said(answer, path)]);
    writeFileSync(join(root, 'tools/screens/fixtures', `workforce-${piece}.json`), `${JSON.stringify(Object.fromEntries(answers), null, 1)}\n`);
    console.log(`${piece}: ${answers.length}`);
}
