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
    const stage = createStage(canvas, options);
    const cast = createCast({ quality: options.quality ?? 'auto', invalidate: stage.invalidate });
    const motion = createMotion({ stage, cast, motion: options.motion ?? 'full', onReady: options.onReady, onLoading: options.onLoading });
    let world = null;
    let figures = [];

    const tellSpots = () => {
        if (!options.onSpots || !world) return;
        const people = [];
        for (const [id, at] of motion.places()) people.push({ id, ...stage.project(at.floor, at.x, at.y + 1.95, at.z) });
        const rooms = [...world.rooms.values()].map((r) => ({ id: r.id, ...stage.project(r.floor, r.centre.x, 0, r.z + r.d) }));
        options.onSpots({ figures: people, rooms });
    };
    const offFrame = stage.onFrame((dt) => motion.update(dt));
    const offDrawn = stage.onDrawn(tellSpots);

    const at = (event) => stage.pick(event.clientX, event.clientY);
    const down = { x: 0, y: 0 };
    const press = (event) => { down.x = event.clientX; down.y = event.clientY; };
    const release = (event) => { if (Math.hypot(event.clientX - down.x, event.clientY - down.y) < 6) options.onPick?.(at(event)); };
    const hover = (event) => { if (event.pointerType === 'mouse' && !event.buttons) options.onHover?.(at(event)); };
    canvas.addEventListener('pointerdown', press);
    canvas.addEventListener('pointerup', release);
    canvas.addEventListener('pointermove', hover);

    return {
        setLayout(layout) { world = readPlan(layout); stage.setWorld(world); motion.setWorld(world); if (figures.length) motion.setFigures(figures); },
        setFigures(list) { figures = list; if (world) motion.setFigures(list); },
        setGatherings: motion.setGatherings,
        setLight: stage.setLight,
        setMotion: motion.setMotion,
        setQuality(quality) { stage.setQuality(quality); cast.setQuality(quality); },
        setVoice: motion.setVoice,
        view: {
            ...stage.view,
            goTo(what) { stage.view.goTo(what.figure ? { point: motion.places().get(what.figure) } : what); },
            follow(id) { stage.view.follow(id ? () => motion.places().get(id) : null); },
        },
        select(id) { stage.select(id); motion.select(id); },
        pause: stage.pause,
        resume: stage.resume,
        stats: () => ({ ...stage.stats(), ...cast.stats(), ...motion.stats(), figures: motion.places().size }),
        close() {
            canvas.removeEventListener('pointerdown', press);
            canvas.removeEventListener('pointerup', release);
            canvas.removeEventListener('pointermove', hover);
            offFrame(); offDrawn(); motion.close(); cast.close(); stage.close();
        },
    };
}
