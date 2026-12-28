/*
 * Which pages are proven together on one machine of GitHub's: what was asked for, cut into parts of about as many pages, as the
 * list the matrix of the job `proof` in `.github/workflows/ci.yml` is made of.
 *
 *   node tools/screens/proof/parts.mjs 'sales customers'                 every page of two centers
 *   node tools/screens/proof/parts.mjs 'legal:^legal\.(risk|duty)'       some pages of one, by a pattern of their names
 *   node tools/screens/proof/parts.mjs everything
 *
 * The pages are those of the register (`docs/design/coverage/register.json`). A part has a name that says what is in it, so the
 * same pages come together again the next time, and what the release before said of them is not taken down twice.
 */
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/** So many pages take one machine about a quarter of an hour, opened in every window as they were and as they are. */
const TOGETHER = 10;

/** @param {{id: string, kind: string, name: string, center: string, gone?: boolean}[]} register */
export function parts(asked, register, together = TOGETHER) {
    const pages = register.filter(({ kind, gone }) => kind === 'page' && !gone);
    const centers = [...new Set(pages.map(({ center }) => center))];
    const words = asked.split(/\s+/).filter(Boolean).flatMap((word) => (word === 'everything' ? centers : [word]));
    if (words.length === 0) throw new Error(`Say what is to be proven: everything, or ${centers.join(', ')}.`);

    return words.flatMap((word) => {
        const [center, ...pattern] = word.split(':');
        if (!centers.includes(center)) throw new Error(`There is no center "${center}": ${centers.join(', ')}.`);
        const fits = new RegExp(pattern.join(':'));
        const names = pages.filter((one) => one.center === center && fits.test(one.name)).map(({ name }) => name).sort();
        if (names.length === 0) throw new Error(`No page of ${center} is called so: ${pattern.join(':')}`);
        const many = Math.ceil(names.length / together);

        // Dealt out one by one: neighbours in the alphabet are alike, and as long as each other.
        return Array.from({ length: many }, (_, at) => {
            const mine = names.filter((name, place) => place % many === at);

            return { name: many === 1 ? center : `${center} ${at + 1} of ${many}`, key: `${center}-${at + 1}-${many}`, center, only: `^(?:${mine.map((one) => one.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})$`, pages: mine.length };
        });
    });
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const register = JSON.parse(readFileSync(new URL('../../../docs/design/coverage/register.json', import.meta.url), 'utf8'));
    try {
        console.log(JSON.stringify(parts(process.argv.slice(2).join(' '), register)));
    } catch (error) {
        console.error(error.message);
        process.exit(2);
    }
}
