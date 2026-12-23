#!/usr/bin/env node
/*
 * Every page of the Legal & Compliance Center on the first day of an installation, over its real server.
 *
 *   node tools/legal-pages/open.mjs DATABASE            both languages, two minutes or more
 *   node tools/legal-pages/open.mjs DATABASE PATTERN    only the addresses that fit, as '^/legal/tax'
 *
 * DATABASE is one that `php artisan migrate` and `php artisan db:seed` have just made. It is read and left
 * as it was (`answer.php`). No browser is needed and nothing is built: `testing/openPage.mjs` opens the
 * page, and what the page asks is asked of this checkout.
 *
 * Each page is opened with no company in the platform, with one that has nothing on record, and where it is
 * offered to somebody from outside also by an adviser who was engaged for that company this morning. A
 * record in an address is one that is not there. What it prints is a table: the page, what it asks as it
 * opens, what it says where there is nothing or nobody knows, and how many things from outside it still
 * needs. An adviser's own pages are read there as the adviser reads them. The same pages stand with their
 * files and the permissions they ask in `docs/v4/LEGAL_NAVIGATION_AND_PARITY.md`, and what each of them
 * draws while it waits, is refused, is turned off or cannot reach the server is held by
 * `pageStates.test.mjs`. `mobile/test/legal_pages_first_day.dart` does the same of the phone's pages.
 *
 * Under the table stands what can be faulted without eyes, and then this ends with 1: a page that breaks,
 * waits for ever or says that something went wrong, an answer of the server that is an error of its own,
 * anything an adviser's page asks that no engagement opens, a word nobody wrote, English on an Arabic page,
 * and a figure an Arabic sentence would rearrange. How a page looks, and what it says once there are
 * records, is for `tools/screens/`.
 */
import { spawn } from 'node:child_process';
import { argv, exit } from 'node:process';
import { createInterface } from 'node:readline';
import { fileURLToPath } from 'node:url';
import { openPage } from '../../backend/resources/js/testing/openPage.mjs';
import { legalPages } from '../../backend/resources/js/testing/legalPages.mjs';
import ar from '../../backend/resources/js/i18n/ar.js';
import en from '../../backend/resources/js/i18n/en.js';

const [, , database, pattern = ''] = argv;
if (!database) { console.error('The head of this file says how it is asked.'); exit(2); }

const NOBODY_HAS_THIS = 999999;
const plain = (words) => words.replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();

/** The server, for one reader in one language: `ask` is what `openPage` takes for an answer. */
async function installation(who, language) {
    const child = spawn('php', [fileURLToPath(new URL('answer.php', import.meta.url)), database, who, language], { stdio: ['pipe', 'pipe', 'inherit'] });
    const waiting = new Map();
    let started;
    const first = new Promise((resolve, reject) => {
        started = resolve;
        child.once('exit', () => reject(new Error(`The server for ${who} in ${language} ended before it answered.`)));
    });

    createInterface({ input: child.stdout }).on('line', (line) => {
        if (!line.startsWith('{')) return console.error(line);
        const said = JSON.parse(line);
        if (said.id === undefined) return started(said);
        waiting.get(said.id)(said);
        waiting.delete(said.id);
    });

    const { entity } = await first;
    let count = 0;

    return {
        entity: entity ?? NOBODY_HAS_THIS,
        close: () => child.stdin.end(),
        ask: ({ method, path, query, body }) => new Promise((resolve) => {
            count += 1;
            waiting.set(count, resolve);
            child.stdin.write(`${JSON.stringify({ id: count, method, path, query: String(query), body })}\n`);
        }),
    };
}

/** What was said in English where the same thing was sent, or is written, in Arabic as well. */
const twins = new Map();
function pairs(from, other) {
    if (typeof from === 'string') { if (typeof other === 'string' && plain(from) !== plain(other)) twins.set(plain(from), other); return; }
    for (const [key, value] of Object.entries(from ?? {})) pairs(value, other?.[key]);
}
/** A company is shown under both of its names on its own page. */
function sent(answer) {
    if (typeof answer !== 'object' || answer === null) return;
    pairs(answer.en, answer.ar);
    for (const [key, value] of Object.entries(answer)) { if (key !== 'name') pairs(value, answer[`${key}_ar`]); sent(value); }
}
pairs(en, ar);

/** How a page says of one thing that nobody has recorded it, or that nobody can tell. */
const unknown = /^(?:Not (?:available|known|recorded|covered|looked at yet)|Unknown|None recorded|It cannot be worked out)$/;
const nobodyWrote = /\bundefined\b|\bNaN\b|\[object |\bInvalid Date\b|\{\w+\}|^[a-z]\w*(?:\.\w+){2,}$/;
const wrong = ['error', 'loading', 'forbidden', 'off', 'offline'];
const table = new Map();
const faults = [];

for (const language of ['en', 'ar']) {
    for (const who of ['nobody', 'newcomer', 'adviser']) {
        const server = await installation(who, language);

        for (const [at, path] of legalPages({ entity: ':entity', record: NOBODY_HAS_THIS }).map((one) => [one, one.replace(':entity', server.entity)])) {
            if (!new RegExp(pattern).test(at)) continue;
            const asked = [];
            const fault = (what) => faults.push(`${at}, ${who} in ${language}: ${what}`);
            const answer = async (request) => {
                const { status, body } = await server.ask(request);
                const what = JSON.parse(body || 'null');
                sent(what);
                if (status >= 500 || (who === 'adviser' && status === 403)) fault(`${request.method} ${request.path} answered ${status}, ${what?.message}`);
                if (request.path !== '/auth/me') asked.push(`${request.method} ${request.path.replace(/\/\d+(?=\/|$)/g, '/…')}`);

                return new Response(body || null, { status });
            };

            try {
                const page = await openPage(path, { locale: language, otherwise: answer, answers: { '/auth/me': answer, '/legal/choices/view': answer } });
                // Somebody from outside is led to their own page from every page that is not theirs.
                if (who === 'adviser' && page.where().path !== path.split('?')[0]) { page.close(); continue; }
                const classed = (tag, name) => page.all(tag).filter(({ props }) => String(props.class ?? '').split(' ').some((one) => one.startsWith(name)));
                const row = table.get(at) ?? { asked: new Set(), says: {}, needs: 0 };
                asked.forEach((one) => row.asked.add(one));

                // What a page waits for from outside is asked for when a reader opens that part of it.
                const outside = page.all('details').find((one) => one.all('summary')[0]?.text() === { en, ar }[language].legal.needs.title);
                if (outside) await page.fire(outside, 'toggle', { target: { open: true } });
                row.needs = Math.max(row.needs, classed('p', 'needs__name').length);

                const states = classed('div', 'state--').concat(classed('div', 'state__icon--')).map(({ props }) => /state(?:__icon)?--(\w+)/.exec(props.class)[1]);
                const words = page.words().map(plain);

                for (const state of states.filter((one) => wrong.includes(one))) fault(`draws ${state}`);
                for (const said of words) {
                    if (nobodyWrote.test(said)) fault(`says "${said}"`);
                    if (language === 'ar' && twins.has(said) && /[a-z]{3}/i.test(said) && !words.includes(plain(twins.get(said)))) fault(`says "${said}" and not "${plain(twins.get(said))}"`);
                }
                if (language === 'ar') for (const figure of page.driftingFigures()) fault(`lets "${figure}" drift`);

                if (language === 'en') {
                    const nothing = [...classed('p', 'state__title'), ...classed('p', 'nothing__text')].map((one) => plain(one.text()));
                    const untold = Map.groupBy(words.filter((said) => unknown.test(said)), (said) => said);
                    row.says[who] = [...new Set([...nothing, ...[...untold].map(([said, times]) => `${said} (${times.length})`)])].join(' / ') || 'the page itself';
                }
                table.set(at, row);
                page.close();
            } catch (broke) {
                fault(broke.message);
            }
        }
        server.close();
    }
}

console.log('| Page | What it asks as it opens | With no company | With nothing on record | Needs from outside |\n|---|---|---|---|---|');
for (const [at, { asked, says, needs }] of table) console.log(`| \`${at}\` | ${[...asked].map((one) => `\`${one}\``).join(', ')} | ${says.nobody ?? ''} | ${(at.startsWith('/legal/portal') && says.adviser) || says.newcomer || ''} | ${needs || ''} |`);
console.log(`\n${table.size} pages. ${faults.length === 0 ? 'Nothing to fault.' : `To mend:\n\n${[...new Set(faults)].map((one) => `- ${one}`).join('\n')}`}`);
exit(faults.length === 0 ? 0 : 1);
