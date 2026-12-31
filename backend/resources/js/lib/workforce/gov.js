/* What the pages of approvals, governance, emergencies and the trail read out of the answers of the server. */
import { inLocale } from '../bilingual.js';

/**
 * The server names a person or an employee by kind and number, the shared parts by `u7` or `d12`. An employee has a
 * page of their own; the number of an account is not that of a colleague, and leads nowhere.
 */
export const whoOf = (one) => one && {
    department: null, department_ar: null, look: { cast: null }, title: null, title_ar: null, ...one,
    id: `${one.kind === 'employee' ? 'd' : 'u'}${one.id}`, being: one.kind === 'employee' ? 'ai' : 'human', to: one.kind === 'employee' ? `/workforce/employees/${one.id}` : null,
};

/** A sentence of the server: `{ code, en, ar }`. */
export const sentenceOf = (said, locale) => said?.[locale] ?? said?.en ?? null;

/** `{ key, name, name_ar }`, or a list of them, by their names. */
export const nameOf = (one, locale) => inLocale(one, 'name', locale);
export const namesOf = (many, locale) => (many ?? []).map((one) => nameOf(one, locale));

/** What rests, with its own name where it is one of several and the reader may read it. */
export const heldAs = (hold, locale) => [nameOf(hold.scope, locale), hold.about && nameOf(hold.about, locale)].filter(Boolean).join(': ');

/** The page an address of the server names, in the office the page is in already. */
export const hereOf = (to) => String(to ?? '').split('?')[0];

/** Why somebody may not answer: what they did in it, or the permission they lack. Null where they may, or nothing waits. */
export function whyNotOf(request, t, locale) {
    if (request.status !== 'pending' || request.waits_for_you) return null;
    if (request.why_not_yours) return sentenceOf(request.why_not_yours, locale);
    const lacks = request.takes && inLocale(request.takes, 'name', locale);

    return lacks ? t('workforce.gov.approvals.takes', { permission: lacks }) : t('workforce.gov.approvals.notYours');
}

/** A request as `ApprovalRow` draws one. What another center asks has no name here: it is called by what it asks for. */
export function asRow(request, t, locale) {
    const kind = nameOf(request.operation, locale);

    return {
        id: request.id, title: request.title ?? request.operation.name, title_ar: request.title_ar ?? request.operation.name_ar, status: request.status, by: whoOf(request.asked_by),
        asked_at: request.asked_at, expires_at: request.expires_at, may_decide: request.waits_for_you,
        kind: [request.title ? kind : null, request.answered_here ? null : t(`workforce.gov.approvals.of.${request.of}`)].filter(Boolean).join(locale === 'ar' ? '، ' : ', ') || null,
        why_not: whyNotOf(request, t, locale), to: request.answered_here ? null : request.to,
    };
}

/** The acts by the level somebody asks an employee of them from, and the level it begins them by itself from. */
export function byLevel(acts, level) {
    return { asked: acts.filter((one) => one.from === level), itself: acts.filter((one) => one.by_itself_from === level) };
}

/**
 * The acts as the steps of a flight, the highest first: those a level begins by itself lie on one step, parted by the level somebody may ask them from.
 * What nobody ever begins unasked is the ground under all of them.
 *
 * @returns {{ from: number, itself: number|null, acts: object[] }[]}
 */
export function stepsOf(acts) {
    const steps = [...Map.groupBy(acts, (one) => `${one.from}/${one.by_itself_from}`).values()].map((its) => ({ from: its[0].from, itself: its[0].by_itself_from, acts: its }));

    return steps.sort((one, other) => (other.itself ?? 0) - (one.itself ?? 0) || other.from - one.from);
}

/** The mark of what a rule asks: a yes before, or nothing at all. */
export const markOfRule = (rule) => (rule.key === 'forbid' ? 'blocked' : 'permissions');

/** The page of what an entry of the trail is about, where it has one. */
const PAGES = {
    WorkforceDeployment: (id) => `/workforce/employees/${id}`, WorkforceOrder: (id) => `/workforce/work/${id}`, WorkforceDeliverable: (id) => `/workforce/results/${id}`,
    WorkforceHold: () => '/workforce/emergency', WorkforcePolicy: () => '/workforce/governance', WorkforceGrant: () => '/workforce/governance', WorkforceBudget: () => '/workforce/costs/budgets',
    WorkforceKnowledge: (id) => `/workforce/memory/${id}`, WorkforceDepartment: () => '/workforce/organisation',
};
export const pageOfEntry = (about) => (about && PAGES[about.kind] ? PAGES[about.kind](about.id) : null);
