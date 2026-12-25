/**
 * The people of the office. See ../README.md for the door of this part and README.md beside this file for its inside.
 */
import CAST from '../../../office/cast.json';
import { fileOf } from '../files.js';
import { createLibrary } from './library.js';
import { plainFigure } from './plain.js';
import { Puppet } from './puppet.js';
import { paintOf } from './things.js';

export { ACTIONS } from './movements.js';

const KEYS = Object.keys(CAST.cast);
const kindOf = (key) => (CAST.cast[key].shape === 'woman' ? 'women' : 'men');

export function createCast({ quality = 'auto', invalidate, library = createLibrary({ find: fileOf }) }) {
    const puppets = new Set();
    const moves = { women: new Map(), men: new Map() };
    const asked = new Map();
    const said = new Set();
    const paint = paintOf();
    let level = quality === 'auto' ? 'middle' : quality;
    let count = 0, closed = false;

    const trouble = (error) => { if (!said.has(error.message)) { said.add(error.message); console.warn(`office: ${error.message}; a plain figure stands in`); } };
    const clips = (kind) => {
        if (!asked.has(kind)) {
            asked.set(kind, library.clips(kind, false).then((list) => {
                for (const clip of list) moves[kind].set(clip.name, clip);
                // walking and the rest come after the first picture; until then something near stands in
                library.clips(kind, true).then((more) => {
                    for (const clip of more) moves[kind].set(clip.name, clip);
                    for (const p of puppets) if (p.clips === moves[kind]) p.doings.refresh();
                    if (!closed) invalidate();
                }).catch(trouble);
            }));
        }
        return asked.get(kind);
    };

    return {
        ready: () => Promise.all(['women', 'men'].map((k) => clips(k).catch(trouble))).then(() => {}),
        async puppet(look, being, seed) {
            const key = look?.cast in CAST.cast ? look.cast : KEYS[0];
            const kind = kindOf(key);
            try {
                const [base] = await Promise.all([library.base(key), clips(kind)]);
                const it = new Puppet({ paint, base, clips: moves[kind], being, look, kind, seed: seed ?? `${key}${count += 1}`, quality: level, invalidate, wantNear: () => library.near(key) });
                puppets.add(it);
                const { free } = it;
                it.free = () => { puppets.delete(it); free.call(it); };
                return it;
            } catch (error) {
                trouble(error);
                const it = plainFigure({ look, invalidate });
                puppets.add(it);
                const { free } = it;
                it.free = () => { puppets.delete(it); free(); };
                return it;
            }
        },
        setQuality(next) { level = next === 'auto' ? 'middle' : next; for (const p of puppets) { p.quality = level; p.dirty = true; } },
        stats: () => ({ bytes: library.bytes(), drawn: puppets.size }),
        close() { closed = true; for (const p of [...puppets]) p.free(); library.close(); paint.dispose(); },
    };
}
