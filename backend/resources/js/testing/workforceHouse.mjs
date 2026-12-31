/* The house of an invented office, for the tests of its pages: what the addresses under `layout` answer, with the words of the server. */
import { LAYOUTS } from '../office/samples.js';
import { desksOf } from '../lib/workforce/arrange.js';
import furniture from '../../office/furniture.json' with { type: 'json' };

export const HOUSE_PAGES = ['workforce.rooms', 'workforce.rooms.arrange', 'workforce.rooms.versions', 'workforce.employee.look', 'workforce.look', 'workforce.employee', 'workforce.employees'];
const O = '/workforce/offices/21';
const AR = { r1: 'المالية', r2: 'التجارة', r3: 'القانون', r4: 'التشغيل' };
const look = (cast) => ({ cast, cloth: 'navy', accent: 'white' });
const named = (keys) => keys.map((key) => ({ key, label: key.replaceAll('_', ' '), label_ar: 'صنف' }));

/** Four departments on one floor. The third is kept by hand, and another office laid the last one out as a room of its own. */
export function invented() {
    const house = structuredClone(LAYOUTS.small());
    for (const [n, floor] of house.floors.entries()) {
        Object.assign(floor, { named: false, label_ar: 'الطابق الأرضي', number: n });
        for (const room of floor.rooms) { delete room.trade; Object.assign(room, { label_ar: AR[room.id] ?? 'غرفة', named: false, set: 'dept_3', slot: `${floor.id}.${room.id}` }); }
    }
    const [first, second] = house.floors[0].rooms;
    first.hand = true;
    delete second.set; delete second.slot; second.hand = true;

    return { id: 'o', version: 3, hand: false, character: { stone: 'warm', wood: 'walnut', accent: 'brass' }, floors: house.floors };
}
export const someone = (id, name, nameAr, kind = 'employee') => ({ kind, id, name, name_ar: nameAr, title: 'Accountant', title_ar: 'محاسب', department: null });
export const MAJED = someone(13, 'Majed', 'ماجد');
export const LAYLA = someone(12, 'Layla', 'ليلى');
export const OMAR = someone(7, 'Omar Saleh', 'عمر صالح', 'person');
export const version = (number, more = {}) => ({ number, holds: number === 3, from: number > 1 ? number - 1 : null, why: 'arranged', text: 'Arranged by hand', text_ar: 'رُتّب يدوياً', note: null, floors: 1, rooms: 6, desks: 12, made_by: OMAR, at: '2026-12-20T09:15:00Z', ...more });

/** Majed and Layla at the first desks of the first room, Omar without one. */
export function house(more = {}) {
    const layout = invented();
    const [one, two] = desksOf(layout);
    const seat = (key, who, desk, rest = {}) => ({ key, who, look: look('w03'), floor: desk?.floor ?? null, room: desk?.room ?? null, seat: desk?.seat ?? null, by_hand: false, since: '2026-12-01T00:00:00Z', lock_version: 1, ...rest });

    return { layout, seats: [seat('d13', MAJED, one, { by_hand: true }), seat('d12', LAYLA, two), seat('u7', OMAR, null)], version: version(3), empty_rooms: [], told: [], draft: null, may: { arrange: true }, ...more };
}
/** A layout that was sent, as the server tells it back: a name somebody gave is its label, in both languages, and no key of its own. */
export function toldBack(layout) {
    const first = invented().floors[0];
    const called = ({ names, ...thing }, was) => ({ ...thing, ...(names ? { label: names.en || names.ar, label_ar: names.ar || names.en, named: true } : { label: was?.label ?? thing.label, label_ar: was?.label_ar ?? thing.label_ar, named: false }) });

    return { ...layout, floors: layout.floors.map((floor) => ({ ...called(floor, first), rooms: floor.rooms.map((room) => called(room, first.rooms.find(({ id }) => id === room.id))) })) };
}
export const draftOf = (more = {}) => ({ layout: invented(), lock_version: 4, from: 3, updated_at: '2026-12-25T08:00:00Z', problems: [], would: { move: [], without_a_desk: [], told: [] }, published_since: null, ...more });
export const CHOICES = {
    furniture: named(Object.keys(furniture).filter((key) => key !== '_')), rooms: named(['open', 'office', 'executive', 'meeting', 'boardroom', 'lounge', 'reception']), walls: named(['solid', 'glass', 'half', 'open']), finishes: named(['oak', 'carpet', 'stone']), tints: named(['navy', 'teal', 'sand']),
    character: { stone: named(['stone_warm', 'stone_cool']), wood: named(['wood_walnut', 'wood_oak']), accent: named(['accent_brass', 'accent_steel']) }, looks: { cast: [], cloths: [], accents: [] }, most: { floors: 12, metres: 40, cut: 4, places: 400, rooms_on_a_floor: 40, pieces_in_a_room: 60, room_sets: 60 },
};
export const roomSet = (id, name, nameAr) => ({ id, name, name_ar: nameAr, kind: 'open', w: 5, d: 4, desks: 1, room: { kind: 'open', w: 5, d: 4, walls: { n: 'solid', e: 'solid', s: 'glass', w: 'solid' }, doors: [{ side: 's', at: 2.5, width: 1 }], pieces: [{ key: 'a', kind: 'desk', x: 2.5, z: 1.6 }] }, made_by: OMAR, created_at: '2026-12-02T00:00:00Z' });

const page = (rows) => ({ data: rows, meta: { current_page: 1, last_page: 1, per_page: 25, total: rows.length } });
const houseWith = (more) => ({ data: house(more) });
export const houseAnswers = ({ draft = null, ...more } = {}) => ({
    [`${O}/layout`]: houseWith({ draft: draft && { lock_version: draft.lock_version, from: draft.from, updated_at: draft.updated_at }, ...more }),
    [`${O}/layout/choices`]: { data: CHOICES }, [`${O}/layout/draft`]: { data: draft ?? draftOf() }, [`${O}/room-sets`]: { data: [roomSet(5, 'Quiet room', 'غرفة هادئة')] },
    [`${O}/layout/compare`]: { data: { from: { version: version(2), layout: invented() }, to: { version: version(3), layout: invented() }, floors: { added: [], removed: [] }, building: [], rooms: [{ room: 'r1', changes: ['furnished'], desks: { from: 2, to: 2 } }] } },
    [`${O}/departments`]: { data: { may: [], could_open: [], departments: [{ id: 3, name: 'Finance', name_ar: 'المالية', closed_at: null }] } },
    [`${O}/layout/versions`]: page([version(3), version(2, { note: 'Law sits beside finance' }), version(1, { made_by: null, why: 'founded', text: 'Laid out for the first time', text_ar: 'رُتّب أول مرة' })]),
});
