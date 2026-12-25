/*
 * What makes a centre out of its list of pages: one entry in the main menu, and its pages in groups
 * inside it. There are three: the legal centre, the strategic centre and the centre of the workforce.
 *
 * A centre is `{ home, groups, pages, within, title, groupName, pageName }`:
 *
 *   home       the address its other addresses begin with, `/legal`
 *   groups     the keys of its groups, in the order they are drawn
 *   pages      `{ to, key, group, also? }`; `also` is the same page seen from somewhere else
 *   within     pages behind the first one of a part, each with the keys of the names it is found by
 *   title, groupName, pageName, search      keys of the dictionary: of the centre, a group and a page, and of its search
 *
 * Which of its pages are somebody's is the server's answer, and is asked through `opens` (`useOpenable`).
 */

/**
 * The page an address belongs to: its own, or the list a record was opened from.
 *
 * Matched on whole segments, because `/legal/tax` is not a parent of `/legal/tax-position`.
 */
export function pageAt({ home, pages }, path) {
    const at = String(path ?? '').replace(/\/+$/, '');
    const isIn = (address) => at === address || (address !== home && at.startsWith(`${address}/`));

    return pages
        .filter(({ to, also }) => isIn(to) || (also !== undefined && isIn(also)))
        .sort((a, b) => b.to.length - a.to.length)[0] ?? null;
}

/**
 * What this reader can open, group by group, with the page they are on marked. A group with nothing
 * to open is left out.
 *
 * @param {object} center
 * @param {(address: string) => unknown} opens whether a page is one of theirs: `useOpenable`
 * @param {string} path
 * @param {string[]} resting the pages that are turned off for everything they can open, and are still read
 * @returns {Array<{key: string, to: string, current: boolean, pages: Array<{to: string, key: string, current: boolean, rests: boolean}>}>}
 */
export function navigationOf(center, opens, path, resting = []) {
    const here = pageAt(center, path);

    return center.groups
        .map((key) => {
            const pages = center.pages
                .filter((page) => page.group === key && opens(page.to))
                .map((page) => ({ to: page.to, key: page.key, current: page === here, rests: resting.includes(page.key) }));

            return { key, to: pages[0]?.to ?? null, current: pages.some((page) => page.current), pages };
        })
        .filter((group) => group.pages.length > 0);
}

/** Where the one entry of the main menu leads: the first page of the centre that is theirs, or null where none is. */
export const wayInto = (center, opens) => navigationOf(center, opens, center.home)[0]?.to ?? null;
