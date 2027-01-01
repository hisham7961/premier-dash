/*
 * The control tower's figures: what each is called, where a company's own part of it is, and which
 * of them have nothing to show.
 */
import { hasFigure } from './entitiesCompared.js';
import { isAvailable, unavailableText } from './metric.js';

/** Shares, each worked out from what it names. None of them is made of another. */
export const SHARES = [
    { key: 'audit_readiness', label: 'auditReadiness', of: (company) => company.ready },
    { key: 'legal_health', label: 'legalHealth', of: (company) => company.affairs },
    { key: 'data_completeness', label: 'dataCompleteness', of: (company) => company.complete },
];

/**
 * Amounts, each of one kind: what the books hold, what rules estimate, what an authority asked for.
 * `from` is given where an amount is not made of anything of its own: a projection opens on what it
 * was worked out from.
 */
export const AMOUNTS = [
    { key: 'tax_recorded', label: 'taxRecorded', of: (company) => company.tax_recorded },
    { key: 'estimated_tax_liability', label: 'taxLiability', of: (company) => company.tax_estimated },
    { key: 'penalties_imposed', label: 'penaltiesImposed', of: (company) => company.penalties_imposed },
    { key: 'potential_penalty_exposure', label: 'penaltyExposure', of: (company) => company.penalties_possible },
    { key: 'legal_cost_incurred', label: 'costIncurred', of: (company) => company.cost_incurred },
    { key: 'legal_cost_committed', label: 'costCommitted', of: (company) => company.cost_committed },
    { key: 'legal_cost_forecast', label: 'costForecast', of: () => null, from: (company) => company.cost_incurred },
];

const REGISTERS = [
    { key: 'licences_to_renew', label: 'licencesToRenew' },
    { key: 'cases_open', label: 'casesOpen' },
    { key: 'critical_legal_risks', label: 'criticalRisks' },
    { key: 'regulatory_changes', label: 'changesInLaw' },
    { key: 'source_changes_to_review', label: 'sourceChanges' },
    { key: 'cross_border_to_review', label: 'crossBorderToReview' },
];

/** The shares somebody could work out. */
export const sharesShown = (figures) => SHARES.filter(({ key }) => hasFigure(figures[key]));

/** A company with nothing in breach, late, near, at risk or unknown, and no share of duties met either. */
export const owesNothing = ({ duties, met }) => ['in_breach', 'overdue', 'due_soon', 'at_risk', 'unknown'].every((key) => duties[key] === 0) && !isAvailable(met);

/** An amount is shown where the group has one, and where only its companies do. */
export const amountsShown = (figures, companies) => AMOUNTS.filter(({ key, of }) => figures[key]
    && (hasFigure(figures[key]) || companies.some((company) => hasFigure(of(company)))));

/**
 * The figures nobody has, under the reason they share: `[{ why, labels }]`.
 *
 * A part of the center that is turned off, an amount this reader may not see and a register nobody
 * wrote in all end here by name. Left out, each of them would read as nought. `counts` are the counts of the
 * duties, `{ key, name }`: one of them that is not known stands in no drawing, and is named here as well.
 */
export function figuresMissing(figures, companies, { t, locale }, counts = []) {
    const shown = new Set(amountsShown(figures, companies).map(({ key }) => key));
    const said = new Map();

    for (const { key, label } of [...SHARES, ...AMOUNTS, ...REGISTERS]) {
        if (!figures[key] || hasFigure(figures[key]) || shown.has(key)) continue;

        const why = unavailableText(figures[key], t, locale);
        said.set(why, [...(said.get(why) ?? []), t(`legal.tower.${label}`)]);
    }

    for (const { key, name } of counts) {
        if (!figures[key] || hasFigure(figures[key])) continue;

        const why = unavailableText(figures[key], t, locale);
        said.set(why, [...(said.get(why) ?? []), name]);
    }

    return [...said].map(([why, labels]) => ({ why, labels }));
}
