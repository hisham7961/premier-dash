/*
 * The makers of numbers, days and lists in the words of a language. To make one takes far longer than to use it, and a page of figures
 * asks for the same few on every line: each is made once and kept. What is asked for is the whole of its name, so two that differ in
 * anything are two.
 */
const kept = new Map();

function once(kind, make, locale, options) {
    const name = `${kind} ${locale} ${JSON.stringify(options)}`;
    if (!kept.has(name)) kept.set(name, make());

    return kept.get(name);
}

export const numbersIn = (locale, options) => once('number', () => new Intl.NumberFormat(locale, options), locale, options);

/** A day or an hour is told by the clock that is named. Without a name it is that of the machine, which may be carried to another place while the window is open. */
export const daysIn = (locale, options) => (options?.timeZone
    ? once('day', () => new Intl.DateTimeFormat(locale, options), locale, options)
    : new Intl.DateTimeFormat(locale, options));

export const listsIn = (locale, options) => once('list', () => new Intl.ListFormat(locale, options), locale, options);
