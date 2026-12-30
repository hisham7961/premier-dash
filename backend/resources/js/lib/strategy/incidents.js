/*
 * What the pages of the incidents share: which of them wants somebody first, and where each lies on one scale of days.
 */
export const SEVERITIES = ['critical', 'high', 'medium', 'low'];
const DAY = 86400000;
const dayOf = (value) => Date.parse(`${value.slice(0, 10)}T00:00:00Z`);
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
