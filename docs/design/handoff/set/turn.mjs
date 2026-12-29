// Not everybody at once: `await turn('look', 3)` waits until fewer than three others are at it on this machine, and the place is free again when the
// program ends. A picture taken while twenty others are taken is a picture of a page that is not there yet.
import { closeSync, mkdirSync, openSync, readFileSync, rmSync, writeSync } from 'node:fs';
const AT = '/tmp/premier-v4/tmp/turns';
export async function turn(what, many, most = 600_000) {
    mkdirSync(AT, { recursive: true });
    for (const began = Date.now(); Date.now() - began < most; await new Promise((on) => setTimeout(on, 250))) {
        for (let at = 0; at < many; at++) {
            const place = `${AT}/${what}-${at}`;
            try { const file = openSync(place, 'wx'); writeSync(file, String(process.pid)); closeSync(file); process.on('exit', () => rmSync(place, { force: true })); return at; } catch { /* taken */ }
            try { const who = Number(readFileSync(place, 'utf8')); if (who) process.kill(who, 0); } catch (gone) { if (gone.code === 'ESRCH') rmSync(place, { force: true }); }
        }
    }
    return -1;
}
