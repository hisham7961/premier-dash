/**
 * What goes into the Premier Virtual Office Engine and what comes out of it.
 *
 * The engine draws people in rooms. It does not know the interface, the words "task" or "company", or a model: the
 * server has already decided where everybody is and what they are seen doing, out of what was recorded. The engine
 * brings the picture there as naturally as it can, and invents nothing.
 *
 * Metres everywhere. x to the right, z towards the one who looks, y up. A turn is in degrees: 0 faces +z, 90 faces +x.
 *
 * @typedef {{side: 'n'|'e'|'s'|'w', at: number, width: number, leaf?: boolean}} Door  `at`: from the corner of the room nearest the origin to the middle of the opening
 * @typedef {{id: string, kind: string, x: number, z: number, turn?: number, tint?: string}} Piece  a piece of furniture (`resources/office/furniture.json`) by its middle, in the measure of the floor
 * @typedef {{id: string, label: string, kind: RoomKind, x: number, z: number, w: number, d: number, cut?: number, trade?: Trade, walls?: Partial<Record<'n'|'e'|'s'|'w', WallKind>>, doors?: Door[], pieces?: Piece[], finish?: string, tint?: string}} Room  x and z: the corner nearest the origin
 * @typedef {{id: string, label: string, width: number, depth: number, cut?: number, rooms: Room[], pieces?: Piece[]}} Floor  what is in no room stands in the open space of the floor; `cut`: so many metres are taken off each corner of the outline at 45 degrees (0 to 4); a room may have its corners cut in the same way
 * @typedef {{stone?: 'warm'|'grey'|'white', wood?: 'walnut'|'oak', accent?: 'brass'|'teal'|'navy'}} Character  what tells the building of one office from that of another
 * @typedef {{id: string, version: number, floors: Floor[], character?: Character}} Layout  floors from the ground up
 *
 * @typedef {{cast?: string, cloth?: string, accent?: string}} Look  keys of `resources/office/cast.json`; what is unknown is drawn as the first of its kind
 * @typedef {{id: string, being: 'ai'|'human', look?: Look, room: string|null, seat: string|null, posture: Posture, mark?: Mark}} Figure  seat: `<piece>:<key>`; no room: not in the office
 * @typedef {{id: string, room: string, figures: string[], speaking?: string|null}} Gathering  who sits together, so that they turn to whoever speaks
 *
 * @typedef {'open'|'executive'|'meeting'|'board'|'reception'|'lounge'|'shared'|'audit'|'corridor'} RoomKind
 * @typedef {'solid'|'glass'|'half'|'open'} WallKind
 * @typedef {'finance'|'law'|'strategy'|'commerce'|'marketing'|'operations'|'products'|'data'|'audit'|'people'|'direction'} Trade  what a room is furnished for, so that it is known before its name is read
 */

export const ROOM_KINDS = ['open', 'executive', 'meeting', 'board', 'reception', 'lounge', 'shared', 'audit', 'corridor'];
export const WALL_KINDS = ['open', 'half', 'glass', 'solid']; // from the weakest: where two rooms meet, the stronger stands
export const SIDES = ['n', 'e', 's', 'w'];
export const TRADES = ['finance', 'law', 'strategy', 'commerce', 'marketing', 'operations', 'products', 'data', 'audit', 'people', 'direction'];
export const FINISHES = ['oak', 'walnut', 'stone', 'carpet_navy', 'carpet_sand', 'carpet_grey'];
export const TINTS = ['navy', 'teal', 'sand', 'stone', 'walnut', 'green'];

/** What somebody is seen doing, and the kinds of place it is done at. */
export const POSTURES = {
    works_at_desk: ['work'], // types, looks at the screen, now and then at a paper
    reads_at_desk: ['work'], // checks something: leans to the screen, a hand at the chin
    waits_at_desk: ['work'], // hands off the keys, looks up: an answer is needed
    sits_at_desk: ['work', 'visit', 'rest'], // nothing to do right now
    sits_in_meeting: ['meet', 'visit', 'rest'],
    speaks_in_meeting: ['meet', 'visit', 'rest'],
    reviews_standing: ['stand'],
    stands_by: ['stand', 'work'], // work is stopped or held: stands beside the place, quiet
    stands_idle: ['stand', 'entry'],
    away: [], // not in the office: leaves by the lift or the entrance and is not drawn
};

/** The state somebody is in: a ring on the floor under them and a small sign over their head, each state with a line of its own. The page chooses the colours; words stand beside it on the page, never colour alone. */
export const MARKS = ['none', 'busy', 'waits', 'review', 'stopped', 'failed', 'done', 'old', 'off'];

export const QUALITIES = ['low', 'middle', 'high'];
export const MOTIONS = ['still', 'calm', 'full'];

/**
 * What `openOffice(canvas, options)` gives back.
 *
 * @typedef {Object} Office
 * @property {(layout: Layout) => void} setLayout
 * @property {(figures: Figure[]) => void} setFigures          the whole list each time; whoever is missing leaves
 * @property {(gatherings: Gathering[]) => void} setGatherings
 * @property {(counts: Record<string, number>) => void} setCounts   how many folders lie on a desk, how many cards hang on a board: by the id of the piece, counts of records that the server gave; more than nine are drawn as nine
 * @property {(what: {id: string, from: string, to: string, thing?: 'folder'|'tablet'}) => void} bring   somebody takes something to somebody and goes back to their place: once, for something that happened. An id that was played is not played again
 * @property {(light: 'light'|'dark') => void} setLight
 * @property {(motion: 'full'|'calm'|'still') => void} setMotion
 * @property {(quality: 'low'|'middle'|'high'|'auto') => void} setQuality
 * @property {(hour: number|null) => void} setHour             the hour in the office, 0 to 24: where the sun stands within the light that was chosen
 * @property {(id: string, voice: Voice|null) => void} setVoice   moves the lips of somebody while a sound that the page plays can be heard
 * @property {{home: () => void, fit: () => void, zoomBy: (n: number) => void, turnBy: (degrees: number) => void, moveBy: (x: number, z: number) => void, goTo: (what: {building?: true, floor?: string, room?: string, figure?: string}) => void, follow: (id: string|null) => void, floor: () => string}} view
 * @property {(id: string|null) => void} select                a figure or a room: ringed, nothing else
 * @property {() => void} pause    nothing is drawn or worked out until resume()
 * @property {() => void} resume
 * @property {() => Stats} stats
 * @property {() => void} close    gives everything back: graphics memory, listeners, timers
 *
 * @typedef {{level: () => number, shape?: () => {open: number, wide: number, round: number}}} Voice   0 to 1, asked once a picture
 * @typedef {{id: string, x: number, y: number, seen: boolean, far: number, wall?: {x: number, y: number, seen: boolean, far: number}}} Spot   where a figure or a room stands on the canvas, in CSS pixels; `wall` of a room: over the middle of its back wall, where its plate hangs
 * @typedef {{frame_ms: number, frames: number, draws: number, triangles: number, figures: number, drawn: number, bytes: number, geometries: number, textures: number, walking: number, faded: number}} Stats   faded: how often somebody was put at his place because there was no way to it
 *
 * @typedef {Object} Options
 * @property {'light'|'dark'} [light]
 * @property {'full'|'calm'|'still'} [motion]
 * @property {'low'|'middle'|'high'|'auto'} [quality]
 * @property {{name: string, font?: string}} [sign]              the name on the wall of the building, as the page writes it
 * @property {{building?: true, floor?: string}} [start]         what is seen first; otherwise the ground floor
 * @property {(place: {building: boolean, floor: string|null}) => void} [onPlace]   the building or a floor has come into view
 * @property {Partial<Record<string, string>>} [marks]          colours of the marks
 * @property {(pick: {kind: 'figure'|'room'|'floor', id: string}|null) => void} [onPick]
 * @property {(pick: {kind: 'figure'|'room'|'floor', id: string}|null) => void} [onHover]
 * @property {(spots: {figures: Spot[], rooms: Spot[], floors: Spot[]}) => void} [onSpots]   when anything the page writes beside has moved; the page draws the words. A floor has a spot only while the building is seen: there its line to a plate begins
 * @property {(part: number) => void} [onLoading]               0 to 1
 * @property {() => void} [onReady]                             the first whole picture stands
 * @property {(what: 'no_graphics'|'lost'|'back'|'files_missing') => void} [onTrouble]
 */

/**
 * What `openTable(canvas, options)` of `table.js` gives back: the buildings of a group as models on a table. The page gives
 * only the offices that its reader may open; at most twelve are shown. It writes the names itself, at the spots.
 *
 * @typedef {{id: string, floors: number, character?: Character, lit?: number[]}} TableOffice   `lit`: for each floor from the ground up the share of its people who work now, 0 to 1. 0 is dark; whoever gives nothing gets a dark house
 * @typedef {Object} Table
 * @property {(offices: TableOffice[]) => void} setOffices      the whole list each time; a house that stays only changes its light
 * @property {(light: 'light'|'dark') => void} setLight
 * @property {(motion: 'full'|'calm'|'still') => void} setMotion
 * @property {(quality: 'low'|'middle'|'high'|'auto') => void} setQuality
 * @property {(id: string|null) => void} select                 lit from below
 * @property {{home: () => void, zoomBy: (n: number) => void, turnBy: (degrees: number, tilt?: number) => void, goTo: (id: string) => void}} view
 * @property {(clientX: number, clientY: number) => {kind: 'office', id: string}|null} pick
 * @property {() => void} pause
 * @property {() => void} resume
 * @property {() => {draws: number, triangles: number, geometries: number, textures: number, offices: number}} stats
 * @property {() => void} close
 *
 * @typedef {Object} TableOptions
 * @property {TableOffice[]} [offices]
 * @property {'light'|'dark'} [light]
 * @property {'full'|'calm'|'still'} [motion]
 * @property {'low'|'middle'|'high'|'auto'} [quality]
 * @property {(pick: {kind: 'office', id: string}|null) => void} [onPick]    also by Enter, after the arrows have gone from house to house
 * @property {(pick: {kind: 'office', id: string}|null) => void} [onHover]
 * @property {(spots: Spot[]) => void} [onSpots]                 the middle of the front edge of each board
 * @property {() => void} [onReady]
 * @property {(what: 'no_graphics'|'lost'|'back') => void} [onTrouble]
 */

const has = (value) => value !== undefined && value !== null;

/** What is wrong with a list of figures, in words for the one who builds. Seats come from `readPlan(layout).seats`. */
export function problemsOfFigures(figures, seats, rooms) {
    const found = [];
    const ids = new Set();
    const taken = new Map();
    for (const f of figures) {
        if (ids.has(f.id)) found.push(`${f.id}: twice`);
        ids.add(f.id);
        if (!['ai', 'human'].includes(f.being)) found.push(`${f.id}: being ${f.being}`);
        if (!(f.posture in POSTURES)) { found.push(`${f.id}: posture ${f.posture}`); continue; }
        if (has(f.mark) && !MARKS.includes(f.mark)) found.push(`${f.id}: mark ${f.mark}`);
        if (f.posture === 'away') continue;
        if (!has(f.room) || !rooms.has(f.room)) { found.push(`${f.id}: room ${f.room}`); continue; }
        if (!has(f.seat)) continue;
        const seat = seats.get(f.seat);
        if (!seat) { found.push(`${f.id}: seat ${f.seat}`); continue; }
        if (seat.room !== f.room) found.push(`${f.id}: seat ${f.seat} is in ${seat.room}, not in ${f.room}`);
        if (!POSTURES[f.posture].includes(seat.kind)) found.push(`${f.id}: ${f.posture} at a ${seat.kind} place`);
        if (taken.has(f.seat)) found.push(`${f.id}: seat ${f.seat} is taken by ${taken.get(f.seat)}`);
        taken.set(f.seat, f.id);
    }
    return found;
}
