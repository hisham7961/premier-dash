/*
 * What the pages of the incidents share: which of them wants somebody first, and where each lies on one scale of days.
 */
import { dayOn } from '../format.js';

export const SEVERITIES = ['critical', 'high', 'medium', 'low'];
const DAY = 86400000;
const dayOf = (value) => Date.parse(`${dayOn(value)}T00:00:00Z`);
export const isLive = ({ state }) => ['open', 'taken'].includes(state);

/** Those nobody has, the gravest first; of equally grave ones the one that has been open longest. */
export const nobodyHas = (incidents) => incidents.filter(({ state, holder }) => state === 'open' && !holder)
    .sort((one, other) => SEVERITIES.indexOf(one.severity) - SEVERITIES.indexOf(other.severity) || one.opened_at.localeCompare(other.opened_at));

export const firstIncident = (incidents) => nobodyHas(incidents)[0] ?? null;

/** The rows by how grave they are, in the order they came. */
export const byGravity = (incidents) => SEVERITIES.map((severity) => ({ severity, rows: incidents.filter((one) => one.severity === severity) })).filter(({ rows }) => rows.length > 0);

/**
 * A lane for each guardian, the one with the gravest first as the rows came, and in it a strand for each incident: `from` where it opened, `to` where
 * it was found last, in percent of the days from the first of them until today. Places only; the days themselves are said beside the rows.
 */
export function lanesOf(incidents, now) {
    const first = Math.min(...incidents.map((one) => dayOf(one.opened_at)));
    const all = Math.max(DAY, dayOf(now) - first);
    const at = (value) => Math.min(100, Math.max(0, ((dayOf(value) - first) / all) * 100));
    const lanes = new Map();
    for (const one of incidents) {
        if (!lanes.has(one.guardian)) lanes.set(one.guardian, { guardian: one.guardian, name: one.guardian_name, strands: [] });
        const from = at(one.opened_at);
        lanes.get(one.guardian).strands.push({ id: one.id, severity: one.severity, from, to: Math.max(from, at(one.last_seen_at ?? one.opened_at)), isOpen: isLive(one) });
    }
    for (const lane of lanes.values()) lane.strands.sort((one, other) => one.from - other.from || one.to - other.to);

    return { since: new Date(first).toISOString().slice(0, 10), lanes: [...lanes.values()] };
}

/**
 * What happened to one incident, a day each and the first first: from the day it was found to the day it was found last, or until it was over.
 * `at` is the place of the day between the two, in percent. Of many days the first and the last ones stay; `more` says how many lie between them.
 */
export function courseDays(incident, now, most = 5) {
    const days = new Map([[dayOn(incident.opened_at), []]]);
    for (const one of [...incident.history].sort((a, b) => a.at.localeCompare(b.at))) {
        const day = dayOn(one.at);
        days.set(day, [...(days.get(day) ?? []), one]);
    }
    const all = [...days].map(([day, said]) => ({ day, said }));
    const seen = incident.last_seen_at ? dayOn(incident.last_seen_at) : null;
    if (isLive(incident) && seen && seen > all.at(-1).day) all.push({ day: seen, said: [], isSeen: true });
    const from = dayOf(all[0].day);
    const until = Math.max(isLive(incident) ? dayOf(now) : dayOf(all.at(-1).day), from + DAY);
    const placed = all.map((one) => ({ ...one, at: Math.min(100, ((dayOf(one.day) - from) / (until - from)) * 100) }));

    return placed.length > most ? { days: [placed[0], ...placed.slice(1 - most)], more: placed.length - most } : { days: placed, more: 0 };
}

/** The chosen way that wants the next step: one to begin or to end before one that waits for a yes, then one whose result is awaited. */
const WAYS_ON = ['approved', 'underway', 'waiting', 'done'];
export const chosenOf = ({ remedies }) => remedies.filter(({ state, weight }) => state !== 'offered' && weight !== 'nothing');
export const nextWay = (incident) => chosenOf(incident).filter(({ state }) => WAYS_ON.includes(state)).sort((one, other) => WAYS_ON.indexOf(one.state) - WAYS_ON.indexOf(other.state))[0] ?? null;

/** Remedies with `hasGone` on one whose day went by before anybody approved it or began. The server calls late only what is under way. */
export const withDaysGone = (remedies, today) => remedies.map((one) => ({ ...one, hasGone: ['waiting', 'approved'].includes(one.state) && one.due_on !== null && one.due_on < today }));

/** What waits for a yes, the earliest day at the front; what names no day comes last. */
export const remediesThatWait = (remedies) => remedies.filter(({ state }) => state === 'waiting').sort((one, other) => (one.due_on ?? '9999').localeCompare(other.due_on ?? '9999') || one.id - other.id);
