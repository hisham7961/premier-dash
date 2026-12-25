/*
 * Who is told about: `{ id, being, name, name_ar, title, title_ar, department, department_ar, look, to }`.
 * `being` is `ai` or `human`, `id` is `d12` for an employee and `u7` for a colleague, `look.cast` a key of
 * `resources/office/cast.json`, `to` the page of their own.
 */

/** One letter of the first word and one of the last. In Arabic they are kept from joining into a word of their own. */
export function initialsOf(name) {
    const words = String(name ?? '').replace(/[\u2066-\u2069]/g, '').trim().split(/\s+/)
        .map((word) => word.replace(/^[^\p{L}\p{N}]+/u, '').replace(/^ال(?=\p{L}{2})/u, '')).filter(Boolean);
    const letters = [words[0], words.length > 1 ? words.at(-1) : null].filter(Boolean).map((word) => [...word][0].toLocaleUpperCase('en'));

    return letters.join(/[\u0600-\u06ff]/.test(letters.join('')) ? '\u200c' : '');
}

/** The words somebody can be found by, in either language. */
export const foundBy = (one) => [one.name, one.name_ar, one.title, one.title_ar, one.department, one.department_ar].filter(Boolean).join(' ').toLocaleLowerCase();
