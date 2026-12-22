/*
 * How a product's standing in a market is drawn. The words are the dictionaries'; which of them
 * reassures and which warns is here, once, for every page that prints one.
 */
const STATE_TONES = {
    registered: 'positive',
    no_registration_required: 'positive',
    registration_in_progress: 'info',
    registration_incomplete: 'warning',
    no_record_held: 'warning',
    registration_suspended: 'danger',
    registration_withdrawn: 'danger',
};

const REQUIREMENT_TONES = { met: 'positive', lapsed: 'danger', not_met: 'danger', not_recorded: 'warning', unknown: 'warning', for_a_person: 'info' };
const PAPER_TONES = { approved: 'positive', submitted: 'info', suspended: 'danger', expired: 'danger', withdrawn: 'danger' };
const VERDICT_TONES = { permitted: 'positive', prohibited: 'danger', requires_substantiation: 'warning' };
const SAFETY_TONES = { held: 'positive', stale: 'warning' };
const SEVERITY_TONES = { serious: 'warning', life_threatening: 'danger', fatal: 'danger' };
// A case is not good news in any state, so none of them is green.
const REPORT_TONES = { recorded: 'warning', under_assessment: 'info' };
const RECALL_TONES = { open: 'danger', investigating: 'warning', acting: 'warning' };

const toneFrom = (tones) => (code) => tones[code] ?? 'neutral';

export const stateTone = toneFrom(STATE_TONES);
export const requirementTone = toneFrom(REQUIREMENT_TONES);
export const paperTone = toneFrom(PAPER_TONES);
export const verdictTone = toneFrom(VERDICT_TONES);
export const safetyTone = toneFrom(SAFETY_TONES);
export const severityTone = toneFrom(SEVERITY_TONES);
export const reportTone = toneFrom(REPORT_TONES);
export const recallTone = toneFrom(RECALL_TONES);

/**
 * The files of a summary in the three groups a reader acts on.
 *
 * @param {Record<string, number>} statuses
 */
export function fileCounts(statuses = {}) {
    const sum = (...codes) => codes.reduce((total, code) => total + (statuses[code] ?? 0), 0);

    return {
        supported: sum('registered', 'no_registration_required'),
        unfinished: sum('not_researched', 'no_record_held', 'registration_in_progress'),
        troubled: sum('registration_incomplete', 'registration_suspended', 'registration_withdrawn'),
    };
}

/** `-12` as how long ago, `33` as how long is left. */
export function daysText(days, { t, tn }) {
    if (days === 0) return t('legal.shared.today');

    return days < 0 ? tn('legal.shared.daysAgo', -days) : tn('legal.shared.days', days);
}

export const daysTone = (days) => (days < 0 ? 'danger' : days <= 30 ? 'warning' : 'neutral');

/** What runs out, by its own name where it has one and by its family where it has not. */
export function paperName({ what, kind }, t) {
    const words = { document: 'file.paperKind', safety_document: 'file.safetyKind', site_certificate: 'parties.kind', party: 'role', import_restriction: 'file.limitKind' };

    return t(`legal.products.${words[what]}.${kind}`, {}, t(`legal.products.what.${what}`));
}

/** `70.000000` as it was meant: `70`. */
export const plainDecimal = (value) => (value === null || value === undefined ? null : String(value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''));
