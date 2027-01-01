/* Several projects or stores of one name read alike in a lane, on a press and in a choice, and the server sends nothing else of them. */
import { asWritten } from '../bilingual.js';

/**
 * Says of each which of them it is, in the order they are offered: « shop-site (2 of 3) », its place never broken over two lines. A name that stands once is left as it is.
 * @param {Array<{value: string|number, title: string|object}>|undefined} offered
 * @param {(key: string, values: object) => string} t
 * @param {string} locale the line runs the way of the page, whatever script the name is in
 * @returns {(value: string|number, name: string) => string}
 */
export function toldApart(offered, t, locale) {
    const named = Map.groupBy((offered ?? []).filter(({ title }) => typeof title === 'string'), ({ title }) => title);

    return (value, name) => {
        const its = named.get(name) ?? [], at = its.findIndex((one) => String(one.value) === String(value));

        return its.length > 1 && at >= 0 ? `${locale === 'ar' ? '\u200f' : '\u200e'}${t('enterprise.ground.ofSeveral', { name: asWritten(name), n: at + 1, of: its.length }).replace(/\(.*\)$/, (place) => place.replaceAll(' ', '\u00a0'))}` : name;
    };
}

/** The same rows, with what each of them is about (`project`, `store`) told apart from others of its name. */
export function rowsApart(rows, about, offered, t, locale) {
    const nameOf = toldApart(offered, t, locale);

    return rows.map((row) => (row[about]?.name ? { ...row, [about]: { ...row[about], name: nameOf(row[about].id, row[about].name) } } : row));
}
