/*
 * How a product's standing in a market is drawn. The words are the dictionaries'; which of them
 * reassures and which warns is here, once, for every page that prints one.
 */
import { asWritten } from './bilingual.js';
import { formatDate, formatNumber } from './format.js';
import { formatPercent } from './money.js';
import { today } from './legalRisk.js';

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

/** The way of a case from its opening to its end. One that was not needed leaves it. */
export const RECALL_WAY = ['open', 'investigating', 'acting', 'closed'];
/** How bad a harm was, the worst first. What nobody has said yet stands after what was told, and never among the mild. */
export const HARMS = ['fatal', 'life_threatening', 'serious', 'not_serious', 'not_known'];
export const SERIOUS = HARMS.slice(0, 3);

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

/** Three months to renew something in, which is also how far ahead the list of what runs out looks. */
const SOON = 90;

/** What ended, or ends soon enough for somebody to be asked for the next one, by the number of its row. */
export const endingSoon = ({ expiry }, what) => new Map(expiry.filter((row) => row.what === what && row.days <= SOON).map((row) => [row.id, row]));

/** What runs out, by its own name where it has one and by its family where it has not. */
export function paperName({ what, kind }, t) {
    const words = { document: 'file.paperKind', safety_document: 'file.safetyKind', site_certificate: 'parties.kind', party: 'role', import_restriction: 'file.limitKind' };

    return t(`legal.products.${words[what]}.${kind}`, {}, t(`legal.products.what.${what}`));
}

/** For how long a role or a class holds, as far as anybody knows its days. */
export function holdsFor({ effective_from: from, effective_to: to }, { t, locale }) {
    const on = (day) => formatDate(day, locale);
    if (from && to) return t('legal.products.file.between', { from: on(from), to: on(to) });
    if (from) return t(from > today() ? 'legal.shared.starting' : 'legal.products.file.since', { on: on(from) });

    return to ? t('legal.products.file.untilDay', { on: on(to) }) : t('legal.shared.notRecorded');
}

/** The schemes the approved rules of a market name in which this product has no class today. */
export function schemesWithoutAClass({ classifications, schemes_asked_for: asked }) {
    const held = new Set(classifications.filter(({ standing }) => standing === 'now').map(({ scheme }) => scheme.toLowerCase()));

    return asked.filter((scheme) => !held.has(scheme.toLowerCase()));
}

/** `70.000000` as it was meant: `70`. */
export const plainDecimal = (value) => (value === null || value === undefined ? null : String(value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''));

/** What a market file lacks, in the words and the tone the file itself has for it. */
export function lackState({ file_id: file, status, state }, t) {
    if (file === null) return { tone: 'danger', label: t('legal.products.trade.soldNoFile') };
    if (status !== null) return { tone: stateTone(status), label: t(`legal.products.state.${status}`) };
    if (state !== null) return { tone: requirementTone(state), label: t(`legal.products.file.states.${state}`) };

    return { tone: 'danger', label: t('legal.products.first.notInForce') };
}

/** The paper it lacks, by the name it has in the file. */
export const lackedPaper = ({ what }, t) => t(what === 'licence' ? 'legal.products.file.paperKind.health_licence' : 'legal.products.file.paperKind.market_registration');

/** What decides the order of the products to see to first, as far as the reader may know it. */
export function orderOf({ sales, purchases }) {
    if (purchases.withheld === null) return sales.withheld === null ? 'legal.products.first.order.demand' : 'legal.products.first.order.orders';

    return sales.withheld === null ? 'legal.products.first.order.sales' : 'legal.products.first.order.open';
}

/**
 * Why a product stands where it does, what decided it first. The lines of one company stand together,
 * under its name where the account has several.
 *
 * @returns {Array<{ company: string|null, lines: string[] }>}
 */
export function standsFor(row, account, { t, locale }) {
    const amount = (figure, unit) => [plainDecimal(figure), asWritten(unit)].filter(Boolean).join(' ');
    const day = (on) => formatDate(on, locale);
    const said = (lines) => lines.filter(Boolean);

    const ofCompanies = row.outlook.map((one) => ({
        company: account.companies.length > 1 ? one.company : null,
        lines: said([
            one.order && t('legal.products.first.orderNow', { what: amount(one.order, one.unit) }),
            !one.order && one.order_by && t('legal.products.first.orderBy', { on: day(one.order_by) }),
            one.per_day && t('legal.products.first.perDay', { what: amount(one.per_day, one.unit) }),
            one.runs_out_on && t('legal.products.first.lasts', { on: day(one.runs_out_on) }),
        ]),
    }));
    const ofAll = {
        company: null,
        lines: said([
            row.running_low && t('legal.products.first.low'),
            row.sales && t('legal.products.first.rank', {
                rank: formatNumber(row.sales.rank, { locale }), ranked: formatNumber(account.sales.ranked, { locale }), share: formatPercent(row.sales.share, { locale }),
            }),
            !row.sales && account.sales.withheld === null && t('legal.products.first.notSold'),
        ]),
    };

    return (row.outlook.some((one) => one.order) ? [...ofCompanies, ofAll] : [ofAll, ...ofCompanies]).filter(({ lines }) => lines.length > 0);
}
