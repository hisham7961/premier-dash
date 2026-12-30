/*
 * What the rules of a market ask of one product, as rows: what is missing first, then what a person decides, then what is met.
 */
import { asTyped, asWritten, inLocale } from '../../../lib/bilingual.js';
import { languageName } from '../../../lib/countries.js';
import { plainDecimal, requirementTone } from '../../../lib/legalProducts.js';

const LOOKS = {
    not_met: ['full', 'coral'], lapsed: ['full', 'coral'], not_recorded: ['open', 'coral'], unknown: ['open', 'coral'],
    for_a_person: ['open', 'orchid'], met: ['full', 'teal'], does_not_apply: ['rest', 'graphite'],
};
const ORDER = Object.keys(LOOKS);
const partOf = (state) => (state === 'for_a_person' ? 'person' : ['met', 'does_not_apply'].includes(state) ? 'settled' : 'missing');

/** What more there is to say of a question left open than that nobody has answered it. */
const whyOpen = ({ state, gaps }, locale) => (state === 'unknown'
    ? [...new Set(gaps.filter(({ reason }) => reason !== 'nobody_recorded_it').map((gap) => inLocale(gap, 'text', locale)))]
    : []);

/** What the rule names, in the reader's words: an element of a label, a language, an ingredient. */
function about({ subject, names, limit, unit }, { t, locale }) {
    if (!names) return null;

    const words = {
        label_element: () => t(`legal.products.element.${names}`, {}, names),
        label_language: () => languageName(names, locale),
        party: () => t(`legal.products.role.${names}`, {}, names),
        safety_document: () => t(`legal.products.file.safetyKind.${names}`, {}, names),
    }[subject]?.() ?? names;
    if (limit === null) return asWritten(words);

    return `${asWritten(words)}: ${unit === 'percent' ? t('legal.products.file.limit', { n: plainDecimal(limit) }) : asWritten(`${plainDecimal(limit)} ${unit}`)}`;
}

export const theAsks = ({ requirements }, reader) => [...requirements.rows].sort((a, b) => ORDER.indexOf(a.state) - ORDER.indexOf(b.state)).map((row) => {
    const [look, hue] = LOOKS[row.state] ?? LOOKS.unknown;

    return {
        key: row.rule_version_id, code: row.state, look, hue, part: partOf(row.state), tone: requirementTone(row.state),
        name: inLocale(row, 'title', reader.locale), about: about(row, reader), state: reader.t(`legal.products.file.states.${row.state}`),
        says: [inLocale(row, 'finding_text', reader.locale), ...whyOpen(row, reader.locale)].filter(Boolean).join(' '),
    };
});

/** Somebody is asked to see to it. What it is and what was found are proposed, and can be written over. */
export const asWork = ({ name, about: what, says }) => ({ title: asTyped([name, what].filter(Boolean).join(': ')).slice(0, 255), detail: asTyped(says) });

/** So many missing things stand in the lead; more of them take a piece of their own. */
export const FEW = 3;
export const missingOf = (rows) => rows.filter(({ part }) => part === 'missing');
