/*
 * The pages that are called by what somebody typed, in either of the two languages.
 *
 * Nobody has to be asked for them: what a page is called is written here, and only pages the reader
 * may open are handed in.
 */

/** One case, one spelling of each Arabic letter, and nothing but words. The server compares them the same way. */
const plain = (words) => String(words ?? '')
    .toLowerCase()
    .replace(/[\u064B-\u0652\u0670\u0640]/g, '')
    .replace(/[أإآٱ]/g, 'ا')
    .replace(/[ىئ]/g, 'ي')
    .replace(/ؤ/g, 'و')
    .replace(/ة/g, 'ه')
    .replace(/&/g, ' and ')
    .replace(/[^\p{L}\p{N}]+/gu, ' ')
    .trim();

const OTHERWISE = 4;

/** How well a name answers, the best first: called exactly this, beginning with it, holding it, or saying each word of it together with where the page stands. */
function rank(name, within, asked) {
    if (name === asked) return 0;
    if (name.startsWith(asked)) return 1;
    if (name.includes(asked)) return 2;
    const words = asked.split(' ');

    return words.length > 1 && words.some((word) => name.includes(word)) && words.every((word) => `${within} ${name}`.includes(word)) ? 3 : OTHERWISE;
}

/**
 * @param {Array<{to: string, names: Array<[string, string]>}>} pages each name with where the page stands, in the same language
 * @param {string} term
 * @returns {Array<object>} those that are called by it, the closest first and otherwise in the order they were given
 */
export function pagesCalled(pages, term) {
    const typed = plain(term);
    if (Math.min(typed.length, String(term).trim().length) < 2) return [];
    // The Arabic article is put in or left out as people like.
    const asked = [typed, typed.replace(/(^| )ال(?=\p{L}{3})/gu, '$1')];

    return pages
        .map((page) => ({ page, at: Math.min(...page.names.flatMap(([name, within]) => asked.map((words) => rank(plain(name), plain(within), words)))) }))
        .filter(({ at }) => at < OTHERWISE)
        .sort((one, other) => one.at - other.at)
        .map(({ page }) => page)
        // A page has one name in the main menu and another in the center, and is one page.
        .filter((page, at, all) => all.findIndex(({ to }) => to === page.to) === at);
}
