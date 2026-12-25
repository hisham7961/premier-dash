/**
 * What somebody has with him, because of where he goes: to a meeting a folder or a tablet, to the sofa a cup. To his desk he
 * brings back what he had, and puts it away there: on a desk lies only what waits (`counts`). What it is comes from a seed,
 * so the same person has the same thing tomorrow. Nobody gets up for a thing; it only goes along with somebody who goes.
 */
import { seeded } from './random.js';

const MEETING = ['folder', 'tablet', null, 'folder', 'tablet', 'cup', null];

/** @returns {'folder'|'tablet'|'cup'|null} what he has on the way to this place and at it */
export function taken(person, goal) {
    const kind = goal.kind === 'out' ? 'out' : goal.seat?.kind;
    if (kind === 'meet') return (person.own ??= { thing: MEETING[Math.floor(seeded(`${person.id} takes along`)() * MEETING.length)] }).thing;
    if (kind === 'rest') return 'cup';
    return person.thing;
}
