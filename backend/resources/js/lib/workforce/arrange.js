/*
 * The house of an office as the pages for arranging it read one: what a room is called, which desks there are, who
 * sits at which, and a layout as the server takes it back. A layout is never changed in place (`office/contract.js`).
 */
import { FURNITURE } from '../../office/plan.js';
import { inLatinDigits } from '../digits.js';
import { formatNumber } from '../format.js';
import { inLocale } from '../bilingual.js';
import { whoOf } from './staff.js';

/** What somebody typed in the panel holds until the server has read it. */
const calledBy = (thing, locale) => thing.names?.[locale] || thing.names?.[locale === 'ar' ? 'en' : 'ar'] || inLocale(thing, 'label', locale) || '';

/** Every floor and room by its id. Rooms that share a name, as the second room of a department does, are numbered as they stand from the ground up. */
export function namesIn(layout, locale) {
    const names = new Map(layout.floors.map((floor) => [floor.id, calledBy(floor, locale)]));
    const rooms = layout.floors.flatMap((floor) => floor.rooms).map((room) => [room.id, calledBy(room, locale)]);
    const often = Map.groupBy(rooms, ([, name]) => name);
    for (const [name, same] of often) same.forEach(([id], n) => names.set(id, same.length > 1 ? `${name} ${formatNumber(n + 1)}` : name));

    return names;
}

const inReadingOrder = (pieces) => [...pieces].sort((a, b) => Math.round(a.z) - Math.round(b.z) || a.x - b.x);

/** The desks of the house, `{ seat, piece, room, floor, n }`, numbered in their room from the back, as one reads the plan. */
export const desksOf = (layout) => layout.floors.flatMap((floor) => floor.rooms.flatMap((room) => {
    let n = 0;

    return inReadingOrder(room.pieces ?? []).flatMap((piece) => (FURNITURE[piece.kind]?.seats ?? []).filter(({ kind }) => kind === 'work').map(({ key }) => ({ seat: `${piece.id}:${key}`, piece: piece.id, room: room.id, floor: floor.id, n: n += 1 })));
}));

/** What stands in a room as it is listed: from the back, as the keys go from one to the next. */
export const piecesOf = (room) => inReadingOrder(room.pieces ?? []);

/** Whoever has a desk, by their key, as `WhoLine` takes them. */
export const sittersOf = (seats) => new Map(seats.filter(({ who }) => who).map((one) => [one.key, whoOf({ ...one.who, look: one.look })]));

/** Whoever sits in the house, for the engine. While an office is arranged nobody is shown at work: they only sit there. */
export const asSitting = (seats) => seats.filter(({ seat, state }) => seat && state !== 'suspended').map((one) => ({
    id: one.key, being: one.who?.kind === 'person' ? 'human' : 'ai', look: one.look ?? undefined, room: one.room, seat: one.seat, posture: 'sits_at_desk', mark: 'none',
}));

/** Built by the rule of the house, and not by a hand: only that can be given back to it. */
export const isOfTheOffice = (room) => Boolean(room.set) && Boolean(room.slot);
export const canGoByItself = (floor) => floor.rooms.every(isOfTheOffice);

/** What it is called by somebody's own word: as typed here, else as the server told it, else null. */
const named = ({ names, ...thing }) => {
    const own = names === undefined ? (thing.named ? { en: thing.label, ar: thing.label_ar } : null) : names;

    return { ...thing, names: own?.en || own?.ar ? own : null };
};

/** Everything that can be taken back is said each time, also where there is none: what is left out stays as it was kept last. */
export const asSent = (layout) => ({ ...layout, character: layout.character ?? {}, floors: layout.floors.map((floor) => ({ ...named(floor), rooms: floor.rooms.map(named) })) });

/** A measure as somebody typed it, in metres or degrees; null where it is none. A comma is a decimal point here: nothing in a house has thousands. */
export function measured(typed) {
    const plain = inLatinDigits(String(typed ?? '')).trim().replace(',', '.');

    return /^-?\d+(\.\d+)?$/.test(plain) ? Math.round(Number(plain) * 100) / 100 : null;
}

/** Where the name of a room is written, as its upper left corner: within its own room, and so under the back wall on the plan and wholly over the front edge in the model. `at` is the middle of that wall or edge. */
export const nameAt = (at, { width, height }, box, isPlan) => ({
    x: Math.round(Math.max(4, Math.min(box - width - 4, at.x - width / 2))), y: Math.round(Math.max(4, isPlan ? at.y + 6 : at.y - height - 6)),
});

/** The states a draft is in between the hand and the server, and which of them hold something that is not kept. */
export const NOT_KEPT = ['changed', 'saving', 'offline', 'refused'];
