/*
 * What the pages about the guardrails work out for themselves. Everything that decides is the
 * server's: this only sorts, groups and offers.
 */

const TONES = {
    warn: 'warning', hold: 'info', block: 'danger',
    warned: 'warning', released: 'positive', held: 'info', blocked: 'danger',
    in_force: 'positive', waiting_for_approval: 'info', approved_not_in_force: 'info', cannot_run: 'danger',
    live: 'positive', proposed: 'info',
};

/** The colour that repeats a word. What only watches, or is over, has none of its own. */
export const toneOf = (code) => TONES[code] ?? 'neutral';

/** What could happen to an operation, firmest first, which is the order a reader needs them in. */
export const OUTCOMES = ['blocked', 'held', 'warned', 'proceeded'];

/** How many operations would meet each outcome, only the outcomes that are not nought. */
export function outcomesOf(operations) {
    const answers = operations.flatMap(({ answers: given }) => given);

    return OUTCOMES.map((code) => ({ code, count: answers.filter(({ effect }) => effect === code).length })).filter(({ count }) => count > 0);
}

/** Counts by outcome as `[{ code, count }]`, without the ones that are nought. */
export const counted = (counts, order = ['blocked', 'held', 'released', 'warned', 'proceeded']) => order
    .filter((code) => counts?.[code] > 0)
    .map((code) => ({ code, count: counts[code] }));

/**
 * Operations that wait, under the sentence each group waits for.
 *
 * One policy over one record stops many people, and the same two sentences beside each of them is
 * a page of reasons with the names lost in it. A policy that stops anything names its operation, so
 * that is said once as well. The groups keep the order they came in, so the one that has waited
 * longest stays first.
 */
export function byReason(holds) {
    const groups = new Map();

    for (const hold of holds) {
        const key = `${hold.operation}|${hold.policy?.version_id ?? ''}|${hold.reason_en}`;
        if (!groups.has(key)) groups.set(key, { key, operation: hold.operation, en: hold.reason_en, ar: hold.reason_ar, holds: [] });
        groups.get(key).holds.push(hold);
    }

    return [...groups.values()];
}

/** What this reader may answer, the narrowest first. `may` is the server's word on each. */
export function answersTo({ asked, may }) {
    return [
        may.release && asked && 'release',
        may.override && 'override',
        may.correct && 'correction',
        may.emergency && 'emergency',
        may.release && asked && 'refuse',
    ].filter(Boolean);
}

/** Long enough to be kept with a decision as the reason for it. The server asks for the same. */
export const isAReason = (text) => text.trim().length >= 10;

/** The lengths offered for a release that may last this many hours, the longest allowed included. */
export const lengthsUpTo = (hours) => [1, 4, 8, 24, 72, 168, 336, 720].filter((length) => length <= hours);

/** What a policy does, in one word, from the two the server keeps it in. */
export const POSTURES = {
    observe: { mode: 'advisory', advice: 'observe' },
    warn: { mode: 'advisory', advice: 'warn' },
    hold: { mode: 'approval', advice: 'observe' },
    block: { mode: 'enforcement', advice: 'observe' },
};

/** What an operation meets under a policy that does this, where the policy speaks. */
export const EFFECT_OF = { observe: 'proceeded', warn: 'warned', hold: 'held', block: 'blocked' };

/** The four situations a policy says beforehand what it does in, by the name the server keeps each under. */
export const SITUATIONS = {
    on_missing_evidence: 'missing_evidence',
    on_stale_rule: 'stale_rule',
    on_integration_unavailable: 'integration_unavailable',
    on_outage: 'outage',
};

/** What a form about a policy starts from: a version there is, or a policy that advises. */
export function wordsOf(version = null) {
    const says = version ?? {};

    return {
        whose: '',
        operation: '',
        jurisdiction_id: '',
        activity_code: '',
        violation_type: '',
        severity: '',
        legal_rule_version_id: '',
        posture: says.posture ?? 'warn',
        trigger: says.trigger ?? 'on_finding',
        title: says.title ?? '',
        title_ar: says.title_ar ?? '',
        rationale: says.rationale ?? '',
        // Nothing is stopped because something else is out of order, unless somebody says it should be.
        ...Object.fromEntries(Object.keys(SITUATIONS).map((column) => [column, says[column] ?? 'proceed'])),
        escalate_after_hours: says.escalate_after_hours ? String(says.escalate_after_hours) : '',
    };
}

/** What only means something for a policy that looks at what is on record. */
const ABOUT_A_FINDING = ['violation_type', 'severity', 'legal_rule_version_id'];

/**
 * What the form holds, as the server takes it.
 *
 * What a later choice made meaningless is left out rather than sent and refused: a rule picked
 * before "every time" was chosen says nothing about what the writer wants now.
 */
export function proposalOf(words, { existing = false } = {}) {
    const said = (value) => (value === '' ? null : value);
    const number = (value) => (value === '' ? null : Number(value));
    const content = {
        ...POSTURES[words.posture],
        trigger: words.trigger,
        title: words.title,
        title_ar: words.title_ar,
        rationale: words.rationale,
        ...Object.fromEntries(Object.keys(SITUATIONS).map((column) => [column, words[column]])),
        escalate_after_hours: stops(words.posture) ? number(words.escalate_after_hours) : null,
    };

    // What an existing policy is about never changes: that would be another policy.
    if (existing) return content;

    const [kind, id] = words.whose.split(':');
    const about = {
        scope_kind: said(kind),
        company_id: kind === 'company' ? Number(id) : null,
        legal_entity_id: kind === 'legal_entity' ? Number(id) : null,
        operation: said(words.operation),
        jurisdiction_id: number(words.jurisdiction_id),
        activity_code: said(words.activity_code),
        violation_type: said(words.violation_type),
        severity: said(words.severity),
        legal_rule_version_id: number(words.legal_rule_version_id),
    };
    if (words.trigger === 'every_time') ABOUT_A_FINDING.forEach((selector) => { about[selector] = null; });

    return { ...about, ...content };
}

/** Whether a policy that does this ever keeps an operation from going ahead. */
export const stops = (posture) => ['hold', 'block'].includes(posture);

/** The page of a record on the registers, where this build has one. */
export function recordPage({ source, id }, entity, router) {
    const [name, param] = { risk: ['legal.risk', 'risk'], obligation: ['legal.duty', 'duty'] }[source] ?? [];

    return name && router.hasRoute(name) ? { name, params: { [param]: id }, query: { entity } } : null;
}
