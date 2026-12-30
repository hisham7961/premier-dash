/*
 * The picture of an office as the server gives it (`GET now`, `GET events`), read for a page.
 *
 * Nobody's state is worked out here. What a page counts, it counts out of the figures it was given, and
 * the sentences, steps and reasons it prints are theirs.
 */

import { daysIn } from '../intl.js';

/**
 * The states a figure can have, in the order the counts stand in, each with the sign it has in the picture.
 * Every state stands in one of them, so that together they are everybody. `always` stands also at nought.
 */
export const STANDINGS = [
    { key: 'working', states: ['working'], sign: 'busy', always: true },
    { key: 'meeting', states: ['meeting'], sign: 'busy' },
    { key: 'reviewing', states: ['reviewing'], sign: 'review' },
    { key: 'waiting', states: ['waiting_approval', 'waiting_answer'], sign: 'waits', always: true },
    { key: 'queued', states: ['queued'], sign: 'free' },
    { key: 'available', states: ['available'], sign: 'free', always: true },
    { key: 'done', states: ['done'], sign: 'done' },
    { key: 'still', states: ['paused', 'stopping', 'blocked'], sign: 'stopped' },
    { key: 'failed', states: ['failed'], sign: 'failed' },
    { key: 'unknown', states: ['unknown'], sign: 'old' },
    { key: 'away', states: ['off'], sign: 'none' },
];

/** What somebody has to do something about, the most pressing first. */
const NEEDS = ['failed', 'waiting_approval', 'waiting_answer', 'blocked'];

/** Whoever has nothing in hand bears no mark in the records. In the picture a thin grey ring says so, and never green. */
export const signOf = (figure) => (figure.mark && figure.mark !== 'none' ? figure.mark : ['available', 'queued'].includes(figure.state) ? 'free' : 'none');

/**
 * What may be said of somebody's hands: `doing` where the work is told, `closed` where it is not the reader's to
 * know, `waiting` with how much lies there, `nothing`, or null where the state says all that is known. Only an
 * employee who is available is known to have nothing: a person is asked for nothing but what they began.
 */
export function handsOf(figure) {
    if (figure.doing) return 'doing';
    if (figure.is_withheld) return 'closed';
    if (figure.waiting > 0) return 'waiting';

    return figure.being === 'ai' && figure.state === 'available' ? 'nothing' : null;
}

/** What the engine is given: it draws the grey ring under the name `off`, which nobody who is seen has otherwise. */
export const asDrawn = (figures) => figures.map(({ id, being, look, room, seat, posture, ...one }) => ({
    id, being, look: look ?? {}, room, seat, posture, mark: signOf(one) === 'free' ? 'off' : one.mark ?? 'none',
}));

/** One who is seen, as the shared parts name somebody. */
export const whoIs = (figure) => ({ ...figure, department: figure.department?.name ?? null, department_ar: figure.department?.name_ar ?? null });

export const standingsOf = (figures) => STANDINGS
    .map((one) => ({ ...one, count: figures.filter(({ state }) => one.states.includes(state)).length }))
    .filter(({ always, count }) => always || count > 0);

export const needsSomebody = (figures) => NEEDS.flatMap((state) => figures.filter((one) => one.state === state));

/** Those of a department and a role, as the frame narrows a page. */
export const among = (figures, { department = null, role = null } = {}) => figures.filter((one) => (department === null || String(one.department?.id) === String(department)) && (role === null || (one.role ?? 'own') === role));

/** Where the one who is chosen is drawn, or where their desk is. */
export const floorOf = (layout, figure) => layout?.floors.find((floor) => floor.rooms.some((room) => room.id === (figure?.room ?? figure?.desk?.room)))?.id ?? null;
export const roomOf = (layout, id) => layout?.floors.flatMap((floor) => floor.rooms.map((room) => ({ ...room, floor: floor.id }))).find((room) => room.id === id) ?? null;

/** How many take part in a meeting that is held now, those without a desk in the house among them. */
export const sitIn = (gathering) => gathering.figures.length + (gathering.others?.count ?? 0);

/** How many of those who meet in a room have no desk in the house, and so are in no picture of it. */
export const othersIn = (gatherings, id) => gatherings.reduce((all, one) => all + (one.room === id ? one.others?.count ?? 0 : 0), 0);

/** Whoever has their desk in a room, and whoever is in it now. */
export const inRoom = (figures, id) => figures.filter((one) => one.room === id || one.desk?.room === id);

/** What a chosen name in the address is about: somebody, a room, or nothing that is there. */
export function pickedIn(picture, picked) {
    if (!picture || !picked) return null;
    const figure = picture.figures.find(({ id }) => id === picked);
    if (figure) return { kind: 'figure', figure };
    const room = roomOf(picture.layout, picked);

    return room ? { kind: 'room', room } : null;
}

/** The answer of `events` laid over the picture it follows. */
export function followed(picture, change) {
    const fresh = new Map(change.figures.map((one) => [one.id, one]));
    const gone = new Set(change.gone);
    const figures = picture.figures.filter(({ id }) => !gone.has(id)).map((one) => fresh.get(one.id) ?? one);
    const known = new Set(figures.map(({ id }) => id));

    return {
        ...picture,
        ...Object.fromEntries(['seq', 'known', 'as_of', 'poll_after', 'gatherings', 'counts'].map((key) => [key, change[key] ?? picture[key]])),
        office: { ...picture.office, ...change.office },
        figures: [...figures, ...change.figures.filter(({ id }) => !known.has(id))],
    };
}

/** The hour in the office, 0 to 24, by its own clock. Null where its zone is not known to this browser. */
export function hourIn(zone, now = new Date()) {
    try {
        const said = Object.fromEntries(daysIn('en-GB', { timeZone: zone, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(now).map(({ type, value }) => [type, Number(value)]));

        return said.hour + said.minute / 60;
    } catch {
        return null;
    }
}

/** The work that runs now, one after another through the house: who does it, floor by floor from the street. */
export function roundThrough(picture) {
    const floors = picture.layout?.floors.map(({ id }) => id) ?? [];

    return picture.figures.filter((one) => one.is_at_work && one.room !== null)
        .map((one) => ({ id: one.id, at: floors.indexOf(floorOf(picture.layout, one)) })).sort((a, b) => a.at - b.at).map(({ id }) => id);
}

/** A house of the table of a group, as the engine lights it. */
export const asHouse = (house) => ({ id: house.id, floors: Math.max(1, house.floors), ...(house.character ? { character: house.character } : {}), lit: house.on_floors.map(({ at_work: now, of }) => (of > 0 ? now / of : 0)) });
