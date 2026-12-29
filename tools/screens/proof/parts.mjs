/*
 * Which pages are proven together on one machine of GitHub's: what was asked for, cut into parts of about as many pages, as the
 * list the matrix of the job `proof` in `.github/workflows/ci.yml` is made of.
 *
 *   node tools/screens/proof/parts.mjs 'sales customers'                 every page of two centers
 *   node tools/screens/proof/parts.mjs 'legal:^legal\.(risk|duty)'       some pages of one, by a pattern of their names
 *   node tools/screens/proof/parts.mjs 'phone/sales phone/legal:^Risk'   the same of the app: its screens
 *   node tools/screens/proof/parts.mjs 'everything phone/everything'
 *   node tools/screens/proof/parts.mjs --telephones 'device/android device/ios'   the telephones the app itself is gone through on
 *
 * The pages are those of the register (`docs/design/coverage/register.json`). A part has a key made of the pages in it, so the
 * same pages are the same part the next time, and what the release before said of them is not taken down twice.
 */
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/** So many pages take one machine about a quarter of an hour, opened in every window as they were and as they are. */
const TOGETHER = 10;
const PHONE = 'phone/';
/** The app itself on a telephone (`tools/screens/device`), which is no page of the register. Both are asked for with `device`. */
const TELEPHONES = {
    'device/android': { name: "Android's emulator", system: 'android', machine: 'ubuntu-latest' },
    'device/ios': { name: "Apple's simulator", system: 'ios', machine: 'macos-latest' },
};
const isTelephone = (word) => word === 'device' || word.startsWith('device/');

export function telephones(asked) {
    return [...new Set(asked.split(/\s+/).filter(isTelephone).flatMap((word) => (word === 'device' ? Object.keys(TELEPHONES) : [word])))].map((word) => {
        if (!TELEPHONES[word]) throw new Error(`There is no telephone "${word}": ${Object.keys(TELEPHONES).join(', ')}.`);

        return TELEPHONES[word];
    });
}

/** @param {{id: string, kind: string, name: string, center: string, gone?: boolean}[]} register */
export function parts(asked, register, together = TOGETHER) {
    const [pages, screens] = ['page', 'screen'].map((of) => register.filter(({ kind, gone }) => kind === of && !gone));
    const centersOf = (some) => [...new Set(some.map(({ center }) => center))];
    const [phones, some] = [telephones(asked), asked.split(/\s+/).filter((word) => word && !isTelephone(word))];
    const words = some.flatMap((word) => (word === 'everything' ? centersOf(pages) : word === `${PHONE}everything` ? centersOf(screens).map((one) => PHONE + one) : [word]));
    if (words.length === 0 && phones.length > 0) return [];
    if (words.length === 0) throw new Error(`Say what is to be proven: everything, or ${centersOf(pages).join(', ')}.`);

    return words.flatMap((word) => {
        const phone = word.startsWith(PHONE);
        const all = phone ? screens : pages;
        const [center, ...pattern] = word.slice(phone ? PHONE.length : 0).split(':');
        if (!centersOf(all).includes(center)) throw new Error(`There is no center "${center}": ${centersOf(all).join(', ')}.`);
        const fits = new RegExp(pattern.join(':'));
        const names = all.filter((one) => one.center === center && fits.test(one.name)).map(({ name }) => name).sort();
        if (names.length === 0) throw new Error(`No page of ${center} is called so: ${pattern.join(':')}`);
        const many = Math.ceil(names.length / together);
        const [title, key] = phone ? [`the phone, ${center}`, `phone-${center}`] : [center, center];

        // Dealt out one by one: neighbours in the alphabet are alike, and as long as each other.
        return Array.from({ length: many }, (_, at) => {
            const mine = names.filter((name, place) => place % many === at);

            return {
                name: many === 1 ? title : `${title} ${at + 1} of ${many}`,
                // Two who ask for other pages of one center at the same time are never given each other's.
                key: `${key}-${createHash('sha256').update(mine.join()).digest('hex').slice(0, 8)}`,
                center, phone, only: `^(?:${mine.map((one) => one.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})$`, pages: mine.length,
            };
        });
    });
}

if (process.argv[1] === fileURLToPath(import.meta.url)) {
    const register = JSON.parse(readFileSync(new URL('../../../docs/design/coverage/register.json', import.meta.url), 'utf8'));
    try {
        const [asked, isOfTelephones] = [process.argv.slice(2).filter((one) => one !== '--telephones').join(' '), process.argv.includes('--telephones')];
        console.log(JSON.stringify(isOfTelephones ? telephones(asked) : parts(asked, register)));
    } catch (error) {
        console.error(error.message);
        process.exit(2);
    }
}
