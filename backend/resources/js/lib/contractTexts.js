/*
 * A contract while it is being written: its clauses as boxes on a screen and as they are sent, the
 * places it leaves open, and the one thing to do next.
 *
 * Whose words a clause is in is worked out by the server from the version before, so nothing here
 * sends it.
 */
import { formatList } from './format.js';
import { inLocale, saidIn } from './bilingual.js';
import { named } from './legalWords.js';

/** A name in square brackets is a place nobody has filled. The server reads them the same way. */
const PLACE = /(\[[^[\]\r\n]{1,120}\])/u;

/** Words in pieces, each an open place or not. */
export const atOpenPlaces = (words) => String(words ?? '').split(PLACE).filter(Boolean).map((piece) => ({ words: piece, open: PLACE.test(piece) }));

/** The languages a text is written in, the reader's own first where it is one of them. */
export function writtenIn(language, locale) {
    if (language !== 'both') return [language];

    return locale === 'ar' ? ['ar', 'en'] : ['en', 'ar'];
}

/** The heading and the words of a clause in one language. */
export const clauseIn = (clause, language) => (language === 'ar'
    ? { heading: clause.heading_ar, words: clause.text_ar }
    : { heading: clause.heading, words: clause.text });

/* ── Writing ──────────────────────────────────────────────────────────────────────────── */

let boxes = 0;

/** An empty clause. `box` keeps its place on the screen; `key` is the server's, and it has none yet. */
export const blankClause = () => ({ box: (boxes += 1), key: null, heading: '', heading_ar: '', text: '', text_ar: '', rule: '' });

/** The clauses of a saved version, to change. A text with none starts with one to fill in. */
export function openedForWriting(clauses) {
    const held = clauses.map((clause) => ({
        ...blankClause(),
        key: clause.key,
        heading: clause.heading ?? '',
        heading_ar: clause.heading_ar ?? '',
        text: clause.text ?? '',
        text_ar: clause.text_ar ?? '',
        rule: clause.rests_on ? String(clause.rests_on.rule_version_id) : '',
    }));

    return held.length > 0 ? held : [blankClause()];
}

const orNone = (words) => words.trim() || null;

/** The clauses as the server takes them, in the order they stand. */
export const writtenOut = (clauses) => clauses.map(({ key, rule, heading, heading_ar: headingAr, text, text_ar: textAr }) => ({
    ...(key === null ? {} : { key }),
    heading: orNone(heading),
    heading_ar: orNone(headingAr),
    text: orNone(text),
    text_ar: orNone(textAr),
    rule_version_id: rule === '' ? null : Number(rule),
}));

/** Whether what is on screen differs from what was opened. */
export const isChanged = (opened, now) => JSON.stringify(writtenOut(opened)) !== JSON.stringify(writtenOut(now));

/** The usual headings of a kind of contract as clauses to send, with nothing written under them. */
export const headingsOf = (words, type, language) => (words?.headings?.[type] ?? []).map((heading) => ({
    ...(language === 'ar' ? {} : { heading: heading.name }),
    ...(language === 'en' ? {} : { heading_ar: heading.name_ar }),
}));

/* ── Open places ──────────────────────────────────────────────────────────────────────── */

/** What an open place is called. One the business named itself has the one name it was given. */
export const placeName = (place, locale) => saidIn(place.called, locale) ?? place.name;

/**
 * The open places as one reader looks for them. What nobody knows by a name of its own is written once in each language of a
 * contract, and where the two lists are as long as each other they are the same places: each then stands once, as it is called
 * in the language that is read. Where one of them has more, all of them are named.
 */
export function placesRead(places, locale) {
    const alone = (language) => places.filter((place) => place.key === null && place.languages?.length === 1 && place.languages[0] === language);
    const [here, there] = locale === 'ar' ? ['ar', 'en'] : ['en', 'ar'];
    const others = alone(there);

    return others.length === alone(here).length ? places.filter((place) => !others.includes(place)) : places;
}

/** The places still open, in a line, or null where there are none. */
export const openPlaces = (text, locale) => (text.open?.places.length > 0 ? formatList(placesRead(text.open.places, locale).map((place) => named(placeName(place, locale))), locale) : null);

/**
 * The boxes of the form that fills them, one for each place, and what is on record for it by now.
 *
 * A place in both languages is asked for in both. What is on record is taken where its box is left
 * empty, which the hint says.
 */
export function placeFields(text, { t, locale }) {
    return (text.open?.places ?? []).map((place, at) => {
        const known = text.on_record.find(({ name }) => name === place.name);
        const value = known && inLocale(known, 'value', locale);

        return {
            key: `p${at}`,
            type: place.languages.length > 1 ? 'both' : 'text',
            wide: true,
            label: placeName(place, locale),
            hint: value ? t('legal.contractText.fill.known', { value: named(value), from: inLocale(known.from, 'name', locale) }) : saidIn(known?.withheld_because, locale),
        };
    });
}

/** What was typed for each place, as the server takes it. */
export const typedPlaces = (text, body) => (text.open?.places ?? []).map((place, at) => ({ name: place.name, value: body[`p${at}`], value_ar: body[`p${at}_ar`] })).filter(({ value, value_ar: valueAr }) => value || valueAr);

/* ── What to do next ──────────────────────────────────────────────────────────────────── */

const HOW_IT_STANDS = { in_work: 'neutral', awaiting_approval: 'info', approved: 'positive', refused: 'warning', signed: 'positive', put_aside: 'neutral' };

export const toneOf = (text) => HOW_IT_STANDS[text.state] ?? 'neutral';

/** The one thing to do next, by whoever reads this: decide | fill | write | ask | signed | draft, or null. */
export function nextStep(text) {
    if (text.state === 'awaiting_approval') return text.approval?.may_decide ? 'decide' : null;
    if (!text.may_write) return null;
    if (text.state === 'approved') return text.kind === 'draft' ? 'signed' : 'draft';
    if (text.state === 'refused') return 'write';

    const lacks = text.in_the_way.map(({ key }) => key);
    if (lacks.includes('open_places')) return 'fill';
    if (lacks.includes('unwritten')) return 'write';

    return lacks.length === 0 ? 'ask' : null;
}
