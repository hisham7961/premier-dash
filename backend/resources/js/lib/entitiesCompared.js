/*
 * What each entity owes, as lines to read across and as reasons to say once.
 *
 * Nothing here adds one entity's figure to another's. A line is a question asked of each of them, and
 * the answers stay as many as there are entities.
 */
import { isAvailable, isRange } from './metric.js';

const OTHER_TAXES = ['withholding', 'digital_services', 'payroll', 'customs', 'corporate_income'];

/**
 * What is asked of every entity, in the order it is read: what the books recorded and what the rules
 * make of them, what an authority charged or may charge, and what is still open.
 *
 * `opens` is the page that answers for one entity, and `tone` is for a count that wants attention.
 */
export const LINES = [
    { key: 'sales_recorded', part: 'tax', opens: 'legal.taxPosition', of: (entity) => entity.sales_tax.recorded },
    { key: 'sales_estimated', part: 'tax', opens: 'legal.taxPosition', of: (entity) => entity.sales_tax.estimated },
    ...OTHER_TAXES.map((tax) => ({ key: tax, part: 'tax', opens: 'legal.otherTaxes', of: (entity) => entity.other_taxes[tax] ?? null })),
    { key: 'imposed', part: 'penalties', opens: 'legal.risks', of: (entity) => entity.penalties.imposed },
    { key: 'potential', part: 'penalties', opens: 'legal.risks', of: (entity) => entity.penalties.potential },
    { key: 'in_breach', part: 'open', kind: 'count', tone: 'danger', opens: 'legal.status', of: (entity) => entity.duties.in_breach },
    { key: 'overdue', part: 'open', kind: 'count', tone: 'warning', opens: 'legal.status', of: (entity) => entity.duties.overdue },
    { key: 'unknown', part: 'open', kind: 'count', opens: 'legal.status', of: (entity) => entity.duties.unknown },
    { key: 'questions', part: 'open', kind: 'count', opens: 'legal.cross-border', of: (entity) => entity.questions_open },
];

export const hasFigure = (metric) => isAvailable(metric) || isRange(metric);

/**
 * The entities that have no figure on any of these lines, together where one reason holds for all of it. One whose figures are
 * missing for different reasons is not among them: each of its lines has its own to say.
 *
 * @returns {Array<object[]>}
 */
export function silentTogether(lines, entities) {
    const by = new Map();

    for (const entity of entities) {
        const metrics = lines.map((line) => line.of(entity));
        const reasons = new Set(metrics.map((metric) => JSON.stringify([metric?.state, metric?.reason, metric?.detail])));
        if (metrics.some(hasFigure) || reasons.size !== 1) continue;
        by.set([...reasons][0], [...(by.get([...reasons][0]) ?? []), entity]);
    }

    return [...by.values()];
}

/** The lines at least one entity has a figure for. One that no entity has is said beneath, with why. */
export const linesWithFigures = (entities) => LINES.filter((line) => entities.some((entity) => hasFigure(line.of(entity))));

/**
 * Why figures are missing, each reason once, with the lines and the entities it holds for.
 *
 * @param {Array<object>} entities
 * @param {(metric: object|null) => string} why the reason in the reader's language
 * @returns {Array<{why: string, lines: string[], entities: object[], everywhere: boolean}>}
 */
export function missingFigures(entities, why) {
    const said = new Map();

    for (const line of LINES) {
        const reasons = new Map();

        for (const entity of entities) {
            const metric = line.of(entity);

            if (!hasFigure(metric)) reasons.set(why(metric), [...(reasons.get(why(metric)) ?? []), entity]);
        }

        for (const [text, whose] of reasons) {
            const key = JSON.stringify([text, whose.map((entity) => entity.id)]);
            const held = said.get(key) ?? { why: text, lines: [], entities: whose, everywhere: whose.length === entities.length };

            said.set(key, { ...held, lines: [...held.lines, line.key] });
        }
    }

    return [...said.values()];
}
