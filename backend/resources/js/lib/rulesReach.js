/*
 * How far the approved rules reach, in words: which places, kinds of company, activities and
 * subjects no rule says anything about, and which of them nobody could tell.
 */
import { asWritten, inLocale } from './bilingual.js';
import { formatList } from './format.js';

export const REACHES = ['places', 'company_kinds', 'activities', 'subjects'];

const named = (thing, locale) => asWritten(inLocale(thing, 'name', locale) ?? '');

/** Subjects are missing by the dozen in one place, so they are listed under its name. */
function subjectsByPlace(missing, { t, locale }) {
    const places = new Map();

    for (const one of missing) {
        const held = places.get(one.place.id) ?? { name: named(one.place, locale), subjects: [] };
        places.set(one.place.id, { ...held, subjects: [...held.subjects, t(`legal.topic.${one.subject}`)] });
    }

    return [...places.values()].map(({ name, subjects }) => t('legal.tower.notCoveredThere', { place: name, names: formatList(subjects, locale) }));
}

/** What to call one thing no rule reaches: the place itself, or a kind of company or an activity in it. */
const called = (one, reader) => {
    const what = one.form ?? reader.activity?.(one.activity) ?? one.label ?? null;

    if (what === null) return named(one.place ?? one.company, reader.locale);

    return one.place ? reader.t('legal.tower.inPlace', { what: asWritten(what), place: named(one.place, reader.locale) }) : asWritten(what);
};

/**
 * The lines of one of `REACHES`, from its block of the answer.
 *
 * @param {'places'|'company_kinds'|'activities'|'subjects'} reach
 * @param {{missing: Array<object>}} block
 * @param {{t: Function, locale: string, activity?: (code: string) => ?string}} reader  `activity` names one in the reader's language, where it is known
 */
export function whatIsLeftOut(reach, block, reader) {
    const without = block.missing.filter(({ state }) => state === 'uncovered');
    const untold = block.missing.filter(({ state }) => state === 'unknown');
    const list = (rows) => formatList(rows.map((one) => called(one, reader)), reader.locale);

    return [
        ...(reach === 'subjects' ? subjectsByPlace(without, reader) : [without.length > 0 && reader.t('legal.tower.notCovered', { names: list(without) })]),
        untold.length > 0 && reader.t('legal.tower.coverageUnknown', { names: list(untold) }),
    ].filter(Boolean);
}
