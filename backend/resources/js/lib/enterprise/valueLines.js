/*
 * What a definition of a connector holds at one place, as lines that can be read: a word stays a word, and a map gives each of its keys a
 * line of its own. Words that are written in both languages stand together, the reader's first.
 */
const isMap = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const isInBoth = (value) => isMap(value) && Object.keys(value).length > 0 && Object.keys(value).every((key) => ['en', 'ar'].includes(key)) && Object.values(value).every((one) => typeof one === 'string');

/** The server writes a map as it is kept, in one line of letters. */
function opened(value) {
    if (typeof value !== 'string' || !/^\s*[{[]\s*["{[]/.test(value)) return value;
    try { return JSON.parse(value); } catch { return value; }
}

/**
 * @param {*} value
 * @param {string} locale
 * @returns {{ key: string, text: string, lang: ?string }[]} `key` is empty for a value that is one word alone
 */
export const linesOfValue = (value, locale) => linesOf(opened(value), locale, '', value);

function linesOf(value, locale, key, whole) {
    if (isInBoth(value)) return [locale, ...['ar', 'en'].filter((one) => one !== locale)].filter((lang) => lang in value).map((lang) => ({ key, text: value[lang], lang }));
    if (isMap(value) && Object.keys(value).length > 0) return Object.entries(value).flatMap(([name, one]) => linesOf(one, locale, key ? `${key}.${name}` : name));
    if (Array.isArray(value) && value.some((one) => isMap(one))) return value.flatMap((one, at) => linesOf(one, locale, key ? `${key}.${at + 1}` : String(at + 1)));

    return [{ key, text: key === '' && typeof whole === 'string' ? whole : typeof value === 'string' ? value : JSON.stringify(value), lang: null }];
}
