/*
 * A page can keep its browser busy for ever, or fill the memory of the machine, and then nothing answers the tour any more:
 * the proof waits until the machine is taken away, and nobody learns which page it was.
 *
 * This looks after a tour from outside. Where nothing was written for MINUTES, or where one page holds more than HEAVY, the
 * process of that page is ended. The tour then opens the page again (`lived` in `tour.mjs`), and where the browser does not
 * live through it a third time either, it says so as a fault of the page.
 */
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

/** One page is gone through for four minutes at most, so more than twice of that is no page at work. */
const MINUTES = 10;
/** The machines of GitHub have sixteen gigabytes for four pages, two servers and the database. */
const HEAVY = 5 * 1024 ** 3;
const EVERY = 20_000;
const PAGE = 4096;

/** What runs on this machine: `{ pid, parent, ticks, bytes }` of every process. Nothing where the system does not say it. */
function processes() {
    if (!existsSync('/proc/self/stat')) return [];

    return readdirSync('/proc').filter((name) => /^\d+$/.test(name)).flatMap((name) => {
        try {
            const said = readFileSync(`/proc/${name}/stat`, 'utf8');
            // The name of a program stands in brackets and may hold anything, so the rest is read from its end.
            const rest = said.slice(said.lastIndexOf(')') + 2).split(' ');

            return [{ pid: Number(name), parent: Number(rest[1]), ticks: Number(rest[11]) + Number(rest[12]), bytes: Number(rest[21]) * PAGE }];
        } catch { return []; }
    });
}

/** The processes that draw a page, among all that this one has started. */
export function pagesOf(pid, all = processes()) {
    const mine = new Set([pid]);
    for (let grew = true; grew;) {
        grew = false;
        for (const one of all) if (mine.has(one.parent) && !mine.has(one.pid)) { mine.add(one.pid); grew = true; }
    }

    return all.filter((one) => {
        if (!mine.has(one.pid)) return false;
        try { return readFileSync(`/proc/${one.pid}/cmdline`, 'utf8').includes('--type=renderer'); } catch { return false; }
    });
}

/** When something was written into the folders of a tour for the last time. */
const lastWritten = (folder) => Math.max(0, ...['says', 'held', 'pictures', 'looks'].map((name) => { try { return statSync(join(folder, name)).mtimeMs; } catch { return 0; } }));

/**
 * @param {{ pid: number, folder: string, minutes?: number, heavy?: number, every?: number, say?: (words: string) => void }} tour
 * @returns {{ heard: () => void, end: () => void }} `heard` is for whatever the tour prints; `end` when it is over
 */
export function lookAfter({ pid, folder, minutes = MINUTES, heavy = HEAVY, every = EVERY, say = console.log }) {
    let heard = Date.now();
    let had = new Map();
    const letGo = (one, why) => { try { process.kill(one.pid, 'SIGKILL'); say(`A page ${why}. Its process was ended, and it is opened again.`); } catch { /* It is gone. */ } };
    const clock = setInterval(() => {
        const pages = pagesOf(pid);
        for (const one of pages) if (one.bytes > heavy) letGo(one, `held ${(one.bytes / 1024 ** 3).toFixed(1)} GB of the memory`);
        const still = Date.now() - Math.max(heard, lastWritten(folder));
        if (still > minutes * 60_000) {
            const busy = pages.map((one) => ({ ...one, more: one.ticks - (had.get(one.pid) ?? 0) })).sort((one, other) => other.more - one.more);
            // Whoever works at least a third of the time is not waiting for anything; where nobody does, it is the one that worked most.
            const those = busy.filter(({ more }) => more * 10 > every / 3);
            for (const one of those.length > 0 ? those : busy.slice(0, 1)) letGo(one, `did not answer for ${Math.round(still / 60_000)} minutes`);
            heard = Date.now();
        }
        had = new Map(pages.map((one) => [one.pid, one.ticks]));
    }, every);
    clock.unref();

    return { heard: () => { heard = Date.now(); }, end: () => clearInterval(clock) };
}
