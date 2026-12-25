/**
 * Where people go. A first plain version: everybody is put at once where they belong.
 */
const ACTION = { works_at_desk: 'type', reads_at_desk: 'read', waits_at_desk: 'wait', sits_at_desk: 'sit', sits_in_meeting: 'listen', speaks_in_meeting: 'talk_sitting', reviews_standing: 'consider', stands_by: 'stand', stands_idle: 'stand' };
const WORKS = new Set(['works_at_desk', 'reads_at_desk']);

export function createMotion({ stage, cast, onReady, onLoading }) {
    const people = new Map();
    let world = null;
    let round = 0;
    const settle = (person, f) => {
        const seat = f.seat ? world.seats.get(f.seat) : null;
        const room = world.rooms.get(f.room);
        const place = seat ?? { floor: room.floor, x: room.centre.x, z: room.centre.z, turn: 0 };
        Object.assign(person, { floor: place.floor, x: place.x, y: 0, z: place.z, turn: place.turn, walking: false, settled: true });
        person.puppet.object.position.set(place.x, 0, place.z);
        person.puppet.object.rotation.y = (place.turn * Math.PI) / 180;
        stage.group(place.floor).add(person.puppet.object);
        person.puppet.act(ACTION[f.posture] ?? 'stand', {});
        stage.mark(f.id, { floor: place.floor, x: place.x, z: place.z, mark: f.mark ?? 'none' });
    };
    return {
        setWorld(next) { world = next; },
        async setFigures(list) {
            const mine = ++round;
            const here = list.filter((f) => f.posture !== 'away' && f.room);
            for (const f of here) if (f.seat) stage.work(f.seat, WORKS.has(f.posture));
            const ids = new Set(here.map((f) => f.id));
            for (const [id, person] of people) if (!ids.has(id)) { person.puppet.free(); stage.mark(id, null); people.delete(id); }
            let done = 0;
            for (const f of here) {
                if (!people.has(f.id)) {
                    const puppet = await cast.puppet(f.look, f.being);
                    if (mine !== round) { puppet.free(); return; }
                    puppet.object.userData.figure = f.id;
                    people.set(f.id, { puppet });
                }
                settle(people.get(f.id), f);
                onLoading?.((done += 1) / here.length);
            }
            stage.invalidate();
            onReady?.();
        },
        setGatherings(list) { for (const r of world?.rooms.keys() ?? []) stage.meeting(r, list.some((g) => g.room === r)); }, setMotion() {}, setVoice() {}, select() {},
        update(dt) { for (const p of people.values()) p.puppet.update(dt, { seen: true, px: 100, calm: false }); },
        places: () => people,
        close() { for (const p of people.values()) p.puppet.free(); people.clear(); },
    };
}
