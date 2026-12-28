/*
 * The pages somebody may have meant who typed an address that leads nowhere: the page it would have lain under, and those whose
 * address differs by a letter or two. Only from the pages that are handed in, so nobody is told of one that is not theirs.
 */
const partsOf = (address) => address.toLowerCase().split(/[?#]/)[0].split('/').filter(Boolean);

/** How many letters have to be put in, left out or changed to make one word the other. */
export function lettersApart(one, other) {
    let row = Array.from({ length: other.length + 1 }, (_, at) => at);
    for (let i = 1; i <= one.length; i += 1) {
        const next = [i];
        for (let j = 1; j <= other.length; j += 1) next[j] = Math.min(row[j] + 1, next[j - 1] + 1, row[j - 1] + (one[i - 1] === other[j - 1] ? 0 : 1));
        row = next;
    }

    return row[other.length];
}

/** Alike enough for a slip of the finger, and not only as short as each other. */
const isLike = (one, other) => lettersApart(one, other) <= Math.min(2, Math.floor(Math.max(one.length, other.length) / 3));

/** @param {Array<{to: string}>} pages @returns those pages, the likeliest first */
export function nearestPages(address, pages, most = 3) {
    const asked = partsOf(address);
    if (asked.length === 0) return [];

    const seen = new Set();

    return pages.flatMap((page) => {
        const parts = partsOf(page.to);
        if (parts.length === 0 || parts.length > asked.length || seen.has(page.to)) return [];
        if (!parts.every((part, at) => part === asked[at] || isLike(part, asked[at]))) return [];
        seen.add(page.to);

        return [{ page, short: asked.length - parts.length, apart: lettersApart(parts.join('/'), asked.slice(0, parts.length).join('/')) }];
    }).sort((a, b) => a.short - b.short || a.apart - b.apart).slice(0, most).map(({ page }) => page);
}
