/**
 * The Premier Virtual Office Engine: people in rooms, drawn from what they are given. See contract.js for what goes in
 * and out, and README.md for its three parts. Loaded only when an office is opened.
 */
import { createStage } from './stage/index.js';
import { createCast } from './cast/index.js';
import { createMotion } from './motion/index.js';
import { readPlan } from './plan.js';

/** @returns {import('./contract.js').Office} */
export function openOffice(canvas, options = {}) {
    let stands;
    const first = new Promise((done) => { stands = done; }); // the first picture: what is finer is fetched after it
    const stage = createStage(canvas, { ...options, first });
    const cast = createCast({ first, quality: options.quality ?? 'auto', invalidate: stage.invalidate });
    const motion = createMotion({ stage, cast, motion: options.motion ?? 'full', onLoading: options.onLoading, onReady() { stage.ready().then(() => { if (open) { stage.invalidate(); options.onReady?.(); stands(); } }); } });
    let world = null;
    let open = true;
    let figures = [];

    const tellSpots = () => {
        if (!options.onSpots || !world) return;
        const people = [];
        for (const [id, at] of motion.places()) people.push({ id, ...stage.project(at.floor, at.x, at.y + 1.95, at.z) });
        const rooms = [...world.rooms.values()].map((r) => ({ id: r.id, ...stage.project(r.floor, r.centre.x, 0, r.z + r.d) }));
        options.onSpots({ figures: people, rooms, floors: stage.floorSpots() });
    };
    const offFrame = stage.onFrame((dt) => motion.update(dt));
    const offDrawn = stage.onDrawn(tellSpots);

    return {
        setLayout(layout) { world = readPlan(layout); world.character = layout.character; stage.setWorld(world); motion.setWorld(world); if (figures.length) motion.setFigures(figures); },
        setFigures(list) { figures = list; if (world) motion.setFigures(list); },
        setGatherings: motion.setGatherings,
        setCounts: stage.counts,
        setHour: stage.setHour,
        bring: motion.bring,
        setLight: stage.setLight,
        setMotion(how) { stage.setMotion(how); motion.setMotion(how); },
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
            offFrame(); offDrawn(); motion.close(); cast.close(); stage.close();
        },
    };
}
