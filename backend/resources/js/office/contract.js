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
 * @property {(rims: {top?: number, right?: number, bottom?: number, left?: number}) => void} setRims   so many CSS pixels of the picture lie under panels of the page: the house stands in what is left, sky and ground go on beneath them; `options.rims` says it at the beginning
 * @property {(hour: number|null) => void} setHour             the hour in the office, 0 to 24: where the sun stands within the light that was chosen
 * @property {(id: string, voice: Voice|null) => void} setVoice   moves the lips of somebody while a sound that the page plays can be heard
 * @property {{home: () => void, fit: () => void, zoomBy: (n: number) => void, turnBy: (degrees: number) => void, moveBy: (x: number, z: number) => void, goTo: (what: {building?: true, floor?: string, room?: string, figure?: string}) => void, follow: (id: string|null) => void, floor: () => string}} view
 * @property {(id: string|null) => void} select                a figure or a room: ringed, nothing else
 * @property {(options: ArrangeOptions|null) => Arranging|null} arrange   somebody arranges the office in the picture; null ends it. Meanwhile figures and light may be set as always; a layout that `setLayout` is given is kept and holds when it ends
 * @property {() => void} pause    nothing is drawn or worked out until resume()
 * @property {() => void} resume
 * @property {() => Stats} stats
 * @property {() => void} close    gives everything back: graphics memory, listeners, timers
 *
 * @typedef {{level: () => number, shape?: () => {open: number, wide: number, round: number}}} Voice   0 to 1, asked once a picture
 * @typedef {{id: string, x: number, y: number, seen: boolean, far: number, wall?: {x: number, y: number, seen: boolean, far: number}}} Spot   where a figure stands on the canvas, or the nearer edge of a room, in CSS pixels; `wall` of a room: over the middle of its back wall, where its plate hangs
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
 * @property {(spots: {figures: Spot[], rooms: Spot[], floors: Spot[], near: string|null}) => void} [onSpots]   when anything the page writes beside has moved; the page draws the words. Of a figure it is the middle of their sign. `near`: the room one looks into from near, whose people alone carry signs then. A floor has a spot only while the building is seen: there its line to a plate begins
 * @property {(part: number) => void} [onLoading]               0 to 1
 * @property {() => void} [onReady]                             the first whole picture stands
 * @property {(what: 'no_graphics'|'lost'|'back'|'files_missing') => void} [onTrouble]
 */

/**
 * What `office.arrange(options)` gives back while somebody arranges: tools that take a layout to the next one and tell it with
 * `onChange`. Nothing is written anywhere, and no layout that was given in or out is ever changed in place: one may be kept, compared
 * and sent as it is. `ids`: one id, several, or nothing for what is chosen. An id is that of a piece, a room, a floor, or `<room>/<n>`
 * for its n-th door, counted from 1. Lengths in metres, turns in degrees. A tool gives back false, null or [] when nothing came of it.
 *
 * @typedef {{code: string, on: 'house'|'floor'|'room'|'piece'|'door'|'seat', id: string|null, other: string|null, line: string, floor: string|null}} Problem   `code`: the same word as the server's, for the sentence of the page; `line`: as `problemsOfLayout` says it
 * @typedef {{what: 'added'|'moved'|'turned'|'exchanged'|'copied'|'removed'|'set'|'resized'|'undone'|'redone', id?: string|null, undo: number, redo: number}} Step   how many steps lead back and forward now
 * @typedef {{kind: 'piece'|'room'|'door'|'floor', id: string, floor: string, room: string|null, all?: string[], piece?: Piece, figures?: string[], value?: Room|Floor, door?: Door}} Taken   what is chosen, with everything a panel beside it needs; `figures`: who sits at the piece
 *
 * @typedef {Object} ArrangeOptions
 * @property {Layout} [layout]                                   a draft to go on with; otherwise the one that is shown
 * @property {(layout: Layout, problems: Problem[], step: Step) => void} [onChange]   after each step, also of undo and redo; not while something is in the hand
 * @property {(problems: Problem[]) => void} [onProblems]        whenever they are others, also while something is in the hand
 * @property {(taken: Taken|null) => void} [onPick]
 * @property {(ids: string[]) => void} [onRemove]                the Delete key was pressed over what is chosen: the page asks what has to be asked and calls `remove`; without it the key removes at once
 * @property {(taken: Taken|null) => void} [onHover]
 * @property {(spots: {problems: (Problem & {x: number, y: number, seen: boolean})[], chosen: {id: string, x: number, y: number, seen: boolean}|null, held: boolean}) => void} [onSpots]   after each picture: where the page writes what is wrong, and where a small bar of tools may stand; CSS pixels of the canvas
 * @property {boolean} [snap]                                    clinging to walls and neighbours, on unless false; the Alt key is without it for a moment
 *
 * @typedef {Object} Arranging
 * @property {() => Layout} layout
 * @property {() => Problem[]} problems
 * @property {() => string[]} chosen
 * @property {(id: string) => Taken|null} find
 * @property {(ids: string|string[]|null) => void} choose
 * @property {(id: string) => boolean} goTo                      chooses it and goes there, on whatever floor it is; also the seat of a problem
 * @property {(yes?: boolean) => boolean} snap
 * @property {(kind: string, at?: {x?: number, z?: number, turn?: number, tint?: string, room?: string}) => string|null} add   without a place it finds one that the law has nothing against
 * @property {(what: string|object, event?: PointerEvent|null, more?: {tint?: string}) => void} hold   from a catalogue: a kind or a room set is in the hand from this pointerdown on and stands where it is let go; a mere press lets it find its place. Without an event it goes with the mouse until the next click. Escape puts it away
 * @property {(ids: string|string[]|undefined, to: {x?: number, z?: number, dx?: number, dz?: number}) => boolean} move
 * @property {(ids?: string|string[], degrees?: number) => boolean} turn
 * @property {(ids: string|string[]|undefined, kind: string) => boolean} exchange   the number of the piece stays, and with it whoever sits there
 * @property {(ids?: string|string[]) => string[]} copy
 * @property {(ids?: string|string[]) => boolean} remove          a room with what is in it; never the lift, the entrance or the ground floor
 * @property {(id: string, fields: object) => boolean} set        by numbers and words: of a piece `x z turn kind tint`, of a door `side at width leaf`, of a room `x z w d finish tint kind trade walls names department cut`, of a floor `names`; null takes a field away
 * @property {(room: string, side: 'n'|'e'|'s'|'w', by: number, how?: {alone?: boolean}) => boolean} wall   along x or z; the room behind it gives way unless `alone`
 * @property {(room: string, door?: Partial<Door>) => string|null} addDoor
 * @property {(set: object, at?: {x?: number, z?: number, floor?: string, force?: boolean}) => string[]} addRoom   a room set, or `{kind, w, d}`
 * @property {(room: string) => object|null} asSet                the room as a set to be kept: from its corner, without names, people or a department
 * @property {(how?: {at?: number, like?: string, names?: {en: string, ar: string}}) => string} addFloor
 * @property {(id: string, to: number) => boolean} moveFloor
 * @property {(fields: Character) => boolean} character
 * @property {(fields: {width?: number, depth?: number, cut?: number}) => boolean} house   of all floors
 * @property {() => boolean} undo
 * @property {() => boolean} redo
 * @property {() => {undo: number, redo: number}} can
 * @property {(layout: Layout, how?: {anew?: boolean}) => void} take   what the server gave back holds and is no step; `anew`: another draft, with nothing to go back to
 * @property {(yes?: boolean) => void} look                      walls up and no tools, to look at it by day, in the evening and from outside; false goes on
 */

/**
 * What `openWardrobe(canvas, options)` of `wardrobe.js` gives back: one person from near, for choosing how somebody looks.
 *
 * @typedef {Object} Wardrobe
 * @property {(look: Look, being?: 'ai'|'human') => Promise<void>} wear
 * @property {(light: 'light'|'dark') => void} setLight
 * @property {(motion: 'full'|'calm'|'still') => void} setMotion
 * @property {(what: 'whole'|'near') => void} view               head and shoulders, or the whole person
 * @property {(degrees: number) => void} turnBy                  as a hand on the picture and the arrows left and right do
 * @property {() => void} turn                                   once around
 * @property {() => void} steps                                  a few steps, seen from the side
 * @property {() => void} pause
 * @property {() => void} resume
 * @property {() => {draws: number, triangles: number, geometries: number, textures: number}} stats
 * @property {() => void} close
 *
 * @typedef {Object} WardrobeOptions
 * @property {Look} [look]
 * @property {'ai'|'human'} [being]
 * @property {'light'|'dark'} [light]
 * @property {'full'|'calm'|'still'} [motion]
 * @property {'whole'|'near'} [view]
 * @property {boolean} [turns]                                   turns once around by itself in the beginning, unless false
 * @property {() => void} [onReady]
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
 * @property {(rims: {top?: number, right?: number, bottom?: number, left?: number}) => void} setRims   as `setRims` of the engine: the houses stand in what the panels of the page leave free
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
