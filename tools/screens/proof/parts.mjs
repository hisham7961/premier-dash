/*
 * Which pages are proven together on one machine of GitHub's: what was asked for, cut into parts of about as many pages, as the
 * list the matrix of the job `proof` in `.github/workflows/ci.yml` is made of.
 *
 *   node tools/screens/proof/parts.mjs 'sales customers'                 every page of two centers
 *   node tools/screens/proof/parts.mjs 'legal:^legal\.(risk|duty)'       some pages of one, by a pattern of their names
 *   node tools/screens/proof/parts.mjs 'phone/sales phone/legal:^Risk'   the same of the app: its screens
 *   node tools/screens/proof/parts.mjs 'everything phone/everything'
 *   node tools/screens/proof/parts.mjs 'world'                           no page: the invented world itself is handed out, for a machine that has none
 *   node tools/screens/proof/parts.mjs --telephones 'device/android device/ios'   the telephones the app itself is gone through on
 *   node tools/screens/proof/parts.mjs --looks 'look/access look/speed look/films look/guide look/room look/rights'   what else both releases are looked at for
 *
 * The pages are those of the register (`docs/design/coverage/register.json`). A part has a key made of the pages in it, so the
 * same pages are the same part the next time, and what the release before said of them is not taken down twice.
 */
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/** So many pages take one machine some twenty minutes, opened in every window as they were and as they are. Whoever asked waits for the longest part. */
const TOGETHER = 5;
/** The minutes of one processor that most pages take. The others are in `docs/design/coverage/minutes.json`, as the last proof counted them. */
const USUAL = 4;
/** So many of them make one part, at most: half an hour of a machine. */
const ONE_PART = 60;
const PHONE = 'phone/';
/** The app itself on a telephone (`tools/screens/device`), which is no page of the register. Both are asked for with `device`. */
const TELEPHONES = {
    'device/android': { name: "Android's emulator", system: 'android', machine: 'ubuntu-latest' },
    'device/ios': { name: "Apple's simulator", system: 'ios', machine: 'macos-latest' },
};
/** What is asked of both releases besides what they say (`tools/screens/looks`), and among how many machines. All of it is asked for with `look`. */
const LOOKS = {
    'look/access': ['for whoever cannot see them', 2],
    'look/speed': ['how quickly they come', 1],
    'look/films': ['in motion', 3],
    'look/guide': ['for the user guide', 1],
    'look/room': ['with room to spare', 1],
    'look/rights': ['for each reader who may see a part of it', 4],
};
const isOf = (group) => (word) => word === group || word.startsWith(`${group}/`);
const isNoPage = (word) => word === 'world' || isOf('device')(word) || isOf('look')(word);
/** The words of one group that somebody asked for: all there are, where the group itself is named. */
const wordsOf = (group, all, asked) => [...new Set(asked.split(/\s+/).filter(isOf(group)).flatMap((word) => (word === group ? Object.keys(all) : [word])))].map((word) => {
    if (!all[word]) throw new Error(`There is no "${word}": ${Object.keys(all).join(', ')}.`);

    return word;
});

export const telephones = (asked) => wordsOf('device', TELEPHONES, asked).map((word) => TELEPHONES[word]);

export const looks = (asked) => wordsOf('look', LOOKS, asked).flatMap((word) => {
    const [[called, many], look] = [LOOKS[word], word.slice('look/'.length)];

    return Array.from({ length: many }, (_, at) => ({ name: many > 1 ? `${called}, part ${at + 1} of ${many}` : called, look, part: `${at + 1}/${many}`, key: `${look}-${at + 1}` }));
});

/** @param {{id: string, kind: string, name: string, center: string, gone?: boolean}[]} register */
export function parts(asked, register, together = TOGETHER, minutes = {}, most = ONE_PART) {
    const [pages, screens] = ['page', 'screen'].map((of) => register.filter(({ kind, gone }) => kind === of && !gone));
    const centersOf = (some) => [...new Set(some.map(({ center }) => center))];
    const [others, some] = [asked.split(/\s+/).filter((word) => isNoPage(word) && [telephones(word), looks(word)]), asked.split(/\s+/).filter((word) => word && !isNoPage(word))];
    const words = some.flatMap((word) => (word === 'everything' ? centersOf(pages) : word === `${PHONE}everything` ? centersOf(screens).map((one) => PHONE + one) : [word]));
    if (words.length === 0 && others.length > 0) return [];
    if (words.length === 0) throw new Error(`Say what is to be proven: everything, or ${centersOf(pages).join(', ')}.`);

    return words.flatMap((word) => {
        const phone = word.startsWith(PHONE);
        const all = phone ? screens : pages;
        const [center, ...pattern] = word.slice(phone ? PHONE.length : 0).split(':');
        if (!centersOf(all).includes(center)) throw new Error(`There is no center "${center}": ${centersOf(all).join(', ')}.`);
        const fits = new RegExp(pattern.join(':'));
        const names = all.filter((one) => one.center === center && fits.test(one.name)).map(({ name }) => name).sort();
        if (names.length === 0) throw new Error(`No page of ${center} is called so: ${pattern.join(':')}`);
        const takes = (name) => minutes[name] ?? USUAL;
        const many = Math.min(names.length, Math.max(Math.ceil(names.length / together), Math.ceil(names.reduce((sum, name) => sum + takes(name), 0) / most)));
        const [title, key] = phone ? [`the phone, ${center}`, `phone-${center}`] : [center, center];

        // Dealt out one by one, the longest first and each to the part that has the least: neighbours in the alphabet are alike.
        const dealt = Array.from({ length: many }, () => ({ sum: 0, names: [] }));
        for (const name of [...names].sort((one, other) => takes(other) - takes(one))) {
            const least = dealt.reduce((one, other) => (other.sum < one.sum ? other : one));
            least.sum += takes(name);
            least.names.push(name);
        }

        return dealt.map(({ names: own }, at) => {
            const mine = own.sort();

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
    const [register, minutes] = ['register', 'minutes'].map((name) => JSON.parse(readFileSync(new URL(`../../../docs/design/coverage/${name}.json`, import.meta.url), 'utf8')));
    try {
        const asked = process.argv.slice(2).filter((one) => !one.startsWith('--')).join(' ');
        console.log(JSON.stringify(process.argv.includes('--telephones') ? telephones(asked) : process.argv.includes('--looks') ? looks(asked) : parts(asked, register, TOGETHER, minutes)));
    } catch (error) {
        console.error(error.message);
        process.exit(2);
    }
}
