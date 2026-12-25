/**
 * The Premier Virtual Office Engine: people in rooms, drawn from what they are given. See contract.js for what goes in
 * and out, and README.md for its three parts. Loaded only when an office is opened.
 */
import { createArranging } from './arrange/index.js';
import { createStage } from './stage/index.js';
import { createCast } from './cast/index.js';
import { createMotion } from './motion/index.js';
import { createReader, settled } from './plan.js';

/** @returns {import('./contract.js').Office} */
export function openOffice(canvas, options = {}) {
    const stage = createStage(canvas, options);
    const cast = createCast({ quality: options.quality ?? 'auto', invalidate: stage.invalidate });
    const motion = createMotion({ stage, cast, motion: options.motion ?? 'full', onLoading: options.onLoading, onReady() { stage.ready().then(() => { if (open) { stage.invalidate(); options.onReady?.(); } }); } });
    const reader = createReader();
    let world = null;
    let layout = null; // as it was given last
    let open = true;
    let figures = [];
    let still = options.motion === 'still';
    let arranging = null;
    let lightNow = options.light ?? 'light';

    /** Only what is another is built and walked anew: the same house goes on under the feet of those who are in it. */
    function setLayout(next) {
        const before = layout;
        layout = settled(next, before);
        if (arranging) return; // it holds when the arranging ends
        const same = before && before.id === layout.id && before.floors.length === layout.floors.length && before.floors.every((f, n) => f === layout.floors[n]) && JSON.stringify(before.character) === JSON.stringify(layout.character);
        if (same && world?.of === before) { world.of = layout; return; }
        world = reader.read(layout);
        Object.assign(world, { character: layout.character, of: layout });
        stage.setWorld(world);
        if (before && before.id === layout.id) motion.changeWorld(world); else motion.setWorld(world);
        if (figures.length) motion.setFigures(figures);
    }
    /** Whoever sat at a desk that is not there while somebody arranges stands in a room of the house until it is known where he goes; nobody is shown working without a desk. */
    const fitted = (list) => {
        const spare = world.floors[0]?.rooms.find((r) => r.kind === 'reception' || r.kind === 'lounge') ?? world.floors[0]?.rooms[0];
        return list.map((f) => {
            if (f.posture === 'away') return f;
            const seat = f.seat && world.seats.get(f.seat);
            if (seat) return seat.room === f.room ? f : { ...f, room: seat.room };
            if (!f.seat && world.rooms.has(f.room)) return f;
            const room = world.rooms.has(f.room) ? f.room : spare?.id;
            return room ? { ...f, room, seat: null, posture: 'stands_idle' } : { ...f, posture: 'away' };
        });
    };
    const whoSits = (piece) => figures.filter((f) => f.seat?.startsWith(`${piece}:`)).map((f) => f.id);

    const tellSpots = () => {
        if (!options.onSpots || !world) return;
        const people = [];
        for (const [id, at] of motion.places()) people.push({ id, ...stage.project(at.floor, at.x, at.y + 1.95, at.z) });
        const rooms = [...world.rooms.values()].map((r) => ({ id: r.id, ...stage.project(r.floor, r.centre.x, 0, r.z + r.d) }));
        options.onSpots({ figures: people, rooms, floors: stage.floorSpots() });
    };
    const offFrame = stage.onFrame((dt) => { motion.update(dt); arranging?.frame(dt); });
    const offDrawn = stage.onDrawn(() => { tellSpots(); arranging?.spots(); });

    return {
        setLayout,
        setFigures(list) { figures = list; if (world) motion.setFigures(arranging ? fitted(list) : list); },
        /**
         * Somebody arranges the office in the picture; see `Arranging` in contract.js for what this gives back. It writes nothing: what
         * comes of it is told to `onChange`. What `setLayout` is given meanwhile is kept, and holds when `arrange(null)` ends it.
         */
        arrange(how) {
            if (arranging) { const was = arranging; arranging = null; was.close(); if (!how) { const next = layout; layout = { ...next, floors: [...next.floors] }; world.of = null; setLayout(next); } }
            if (!how) return null;
            if (!world && !how.layout) return null;
            if (stage.outside()) stage.view.goTo({ floor: stage.view.floor() });
            const from = settled(how.layout ?? layout, layout);
            arranging = createArranging({
                stage, motion, canvas, reader, light: lightNow, still: () => still,
                settle(next, of) { world = next; Object.assign(world, { character: of.character, of }); motion.changeWorld(world); if (figures.length) motion.setFigures(fitted(figures)); },
            }, { whoSits, ...how, layout: from });
            return arranging;
        },
        setGatherings: motion.setGatherings,
        setCounts: stage.counts,
        setHour: stage.setHour,
        bring: motion.bring,
        setLight(light) { lightNow = light; stage.setLight(light); arranging?.light(light); },
        setMotion(how) { still = how === 'still'; stage.setMotion(how); motion.setMotion(how); },
        setQuality(quality) { stage.setQuality(quality); cast.setQuality(quality); },
        setVoice: motion.setVoice,
        view: {
            ...stage.view,
            goTo(what) { stage.view.goTo(what.figure && !what.building ? { point: motion.places().get(what.figure) } : what); },
            follow(id) { stage.view.follow(id ? () => motion.places().get(id) : null); },
        },
        select(id) { stage.select(id); motion.select(id); },
        stage, crowd: motion.crowd, // for the look tool and the tests of this folder only
        pause: stage.pause,
        resume: stage.resume,
        stats() {
            const [rooms, people] = [stage.stats(), cast.stats()];
            return { ...rooms, ...people, ...motion.stats(), bytes: rooms.bytes + (people.bytes ?? 0), figures: motion.places().size };
        },
        close() {
            open = false;
            arranging?.close(); arranging = null;
            offFrame(); offDrawn(); motion.close(); cast.close(); stage.close();
        },
    };
}
