/* What is said of a version of the house in more than one place: who made it, when and why, and how large it is. */
import { asWritten, inLocale } from '../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../lib/format.js';
import { useI18n } from '../i18n/index.js';

export function useHouseWords() {
    const { t, tn, locale } = useI18n();
    const word = (key, values) => t(`workforce.arrange.version.${key}`, values);

    return {
        /** "Version 7, 3 January 2027 12:10, by Layla: Arranged by hand." Nobody named means that the office did it by itself. */
        versionSays: (one) => word(one.made_by ? 'by' : 'byItself', {
            n: formatNumber(one.number), when: formatDateTime(one.at, locale.value), who: asWritten(inLocale(one.made_by, 'name', locale.value)), why: inLocale(one, 'text', locale.value),
        }),
        sizeOf: (one) => word('size', {
            floors: tn('workforce.arrange.version.floors', one.floors, { n: formatNumber(one.floors) }), rooms: tn('workforce.arrange.version.rooms', one.rooms, { n: formatNumber(one.rooms) }), desks: tn('workforce.arrange.desks', one.desks, { n: formatNumber(one.desks) }),
        }),
    };
}
