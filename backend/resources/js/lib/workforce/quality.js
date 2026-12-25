/*
 * What the quality of an office is told with. Every word comes with the answer as `{ code, en, ar }`: here
 * is only the tone and the mark of each, what a figure of a result is read as, and how a rule is asked for.
 */
import { decimalsOf, formatPercent } from '../money.js';
import { formatNumber } from '../format.js';
import { saidIn } from '../bilingual.js';

const [good, waits, bad, busy, quiet] = ['positive', 'warning', 'danger', 'info', 'neutral'];

const MARKS = {
    review: { waiting: [waits, 'pending'], given: [good, 'check'], withdrawn: [quiet, 'close'] },
    verdict: {
        accepted: [good, 'check'], returned: [waits, 'sync'], refused: [bad, 'close'], cannot_say: [quiet, 'unknown'],
        this_one_holds: [good, 'check'], the_other_holds: [bad, 'close'], both_stand: [waits, 'alert'],
        came_true: [good, 'check'], partly: [waits, 'alert'], did_not: [bad, 'close'],
    },
    check: { passed: [good, 'check'], noted: [busy, 'definitions'], failed: [bad, 'alert'], not_applicable: [quiet, 'free'] },
    severity: { note: [quiet, 'definitions'], minor: [busy, 'definitions'], material: [waits, 'alert'], critical: [bad, 'alert'] },
    measure: { verified: [good, 'check'], sampled: [busy, 'audit'], self: [quiet, 'free'], pending: [waits, 'pending'], unavailable: [quiet, 'unknown'] },
    fit: { good_enough: [good, 'check'], not_good_enough: [bad, 'close'], cannot_say: [quiet, 'unknown'] },
    advice: { train: [busy, 'definitions'], specialise: [busy, 'sliders'], join: [quiet, 'sync'], move_work: [waits, 'sync'], hold: [bad, 'pause'], retire: [quiet, 'power'], share: [quiet, 'free'] },
};

/** A word of the server as `StateMark` draws it: `<StateMark :told="markOf('verdict', review.verdict)" />`. */
export function markOf(of, word) {
    const [tone, icon] = MARKS[of][word?.code] ?? [quiet, 'unknown'];

    return { tone, icon, en: word?.en ?? null, ar: word?.ar ?? null };
}

/** `90.0` as `90%`, and `92.5` as `92.5%`. */
export const shareText = (share, locale) => (share === null || share === undefined ? null : formatPercent(String(share), { locale, decimals: Number(share) % 1 === 0 ? 0 : 1 }));

/** What a measure comes to: its share, or the counts where too little was counted for one, or null where nothing was. */
export function measured(one, t, locale) {
    if (one.share !== null) return shareText(one.share, locale);

    return one.denominator > 0 ? countsOf(one, t, locale) : null;
}

/** `18 of 20`, or null. */
export const countsOf = ({ numerator, denominator }, t, locale) => (numerator === null || !(denominator > 0)
    ? null
    : t('workforce.quality.of', { n: formatNumber(numerator, { locale }), all: formatNumber(denominator, { locale }) }));

/** The word of a reason by its key, out of what a result says is not known. */
export const reasonsOf = (result) => new Map((result.unknown ?? []).map(({ key, why }) => [key, why]));

/** A figure of a result, or of a cell in one of its tables, as the figures of the application are read. */
export function metricOf(cell, reasons = new Map()) {
    const why = cell.unknown ? reasons.get(cell.unknown) : null;
    if (cell.low !== undefined && cell.high !== undefined) return { state: 'range', low: cell.low, high: cell.high, currency: cell.currency, decimals: decimalsOf(cell.low, 0) };
    if (cell.value === null || cell.value === undefined) return { state: 'unavailable', value: null, reason: cell.unknown ?? null, detail: why?.text, detail_ar: why?.text_ar };

    return { state: cell.estimated ? 'estimated' : 'ok', value: cell.value, currency: cell.currency, decimals: decimalsOf(cell.value, 0) };
}

export const kindOf = (cell) => (cell.currency ? 'money' : cell.unit === 'percent' ? 'percent' : 'decimal');

/** Whether a check stands in the way or has something to say, and is read before those that hold. */
export const speaksUp = ({ state }) => ['failed', 'noted'].includes(state.code);

const RISKS = ['routine', 'moderate', 'sensitive'];

/** The rules of an office as boxes: what holds for all work, and a line for each exception. */
export function rulesInBoxes(rules) {
    const exceptions = ['kinds', 'departments'].flatMap((where) => Object.entries(rules[where] ?? {}).flatMap(([key, its]) => RISKS
        .filter((risk) => its.look?.[risk] !== undefined || its.sample?.[risk] !== undefined)
        .map((risk) => ({ of: `${where}:${key}`, risk, look: its.look?.[risk] ?? '', sample: its.sample?.[risk] === undefined ? '' : String(its.sample[risk]) }))));

    return {
        ...Object.fromEntries(RISKS.flatMap((risk) => [[`look_${risk}`, rules.look[risk]], [`sample_${risk}`, String(rules.sample[risk])]])),
        ...Object.fromEntries(['least_sample', 'books_days', 'public_days'].map((key) => [key, String(rules[key])])),
        exceptions,
    };
}

/** The boxes as the rules the server takes. */
export function rulesOutOfBoxes(said) {
    const rules = { look: {}, sample: {}, kinds: {}, departments: {} };
    for (const risk of RISKS) {
        rules.look[risk] = said[`look_${risk}`];
        rules.sample[risk] = Number(said[`sample_${risk}`]);
    }
    for (const key of ['least_sample', 'books_days', 'public_days']) rules[key] = Number(said[key]);
    for (const one of said.exceptions ?? []) {
        const [where, key] = one.of.split(':');
        const its = (rules[where][key] ??= {});
        if (one.look) its.look = { ...its.look, [one.risk]: one.look };
        if (one.sample !== undefined && one.sample !== null && one.sample !== '') its.sample = { ...its.sample, [one.risk]: Number(one.sample) };
    }

    return rules;
}

/** The fields of those boxes. */
export function ruleFields({ choices, bounds, least_drawn: least, departments, holds }, t, locale) {
    const word = (key, values) => t(`workforce.quality.rules.${key}`, values);
    const levels = choices.levels.map((one) => ({ value: one.code, label: saidIn(one, locale) }));
    const riskName = (risk) => t(`workforce.parts.risk.${risk}`);

    return [
        ...RISKS.flatMap((risk) => [
            { key: `look_${risk}`, type: 'choice', label: word('lookAt', { risk: riskName(risk) }), options: levels, required: true },
            { key: `sample_${risk}`, type: 'number', label: word('sampleOf', { risk: riskName(risk) }), hint: word('atLeast', { n: least[risk] }), required: true },
        ]),
        ...['least_sample', 'books_days', 'public_days'].map((key) => ({ key, type: 'number', label: word(key), hint: word('between', { from: bounds[key][0], to: bounds[key][1] }), required: true })),
        {
            key: 'exceptions', type: 'rows', startsEmpty: true, label: word('exceptions'), hint: word('exceptionsHint'), add: word('addException'),
            of: [
                { key: 'of', type: 'choice', label: word('exceptionFor'), required: true, options: [
                    ...holds.map((one) => ({ value: `kinds:${one.code}`, label: saidIn(one, locale) })),
                    ...departments.map((one) => ({ value: `departments:${one.key}`, label: word('department', { name: saidIn({ en: one.name, ar: one.name_ar }, locale) }) })),
                ] },
                { key: 'risk', type: 'choice', label: word('risk'), required: true, options: RISKS.map((risk) => ({ value: risk, label: riskName(risk) })) },
                { key: 'look', type: 'choice', label: word('look'), options: levels },
                { key: 'sample', type: 'number', label: word('sample') },
            ],
        },
        { key: 'why', type: 'long', label: word('why'), hint: word('whyHint'), required: true },
    ];
}
