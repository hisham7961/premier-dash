// What the application does not read, so that a page cannot have the browser read it either.
//
// The list comes with each address: our own systems, the sites and the parts of a site that are excluded,
// and the lines of the site's own robots file. It is judged here as `HostRules` and `Robots` judge it.

/** As the reader compares paths: small letters, no numbers in place of letters, one slash where there are several. */
function plain(path) {
    let said = path;

    try {
        said = decodeURIComponent(path);
    } catch {
        said = path.replace(/%([0-9a-f]{2})/gi, (_, number) => String.fromCharCode(parseInt(number, 16)));
    }

    return said.toLowerCase().replace(/^\/{2,}/, '/').replace(/^([^?]*)/, (before) => before.replace(/\/{2,}/g, '/'));
}

/** `/shop` is `/shop` and what is under it, not `/shopping`. */
const isUnder = (path, beginning) => beginning === '/' || path === beginning || path.startsWith(`${beginning}/`) || path.startsWith(`${beginning}?`);

const LANGUAGE = /^\/[a-z]{2,3}(?:[_-][a-z0-9]{2,4})?(?:@[a-z]+)?(?=\/)/;

function fits(line, path) {
    const toTheEnd = line.endsWith('$');
    const [first, ...pieces] = (toTheEnd ? line.slice(0, -1) : line).split('*');

    if (!path.startsWith(first)) {
        return false;
    }

    if (pieces.length === 0) {
        return !toTheEnd || path === first;
    }

    const last = pieces.pop();
    let at = first.length;

    for (const piece of pieces) {
        const found = path.indexOf(piece, at);

        if (found < 0) {
            return false;
        }

        at = found + piece.length;
    }

    return last === '' || (toTheEnd ? path.length - last.length >= at && path.endsWith(last) : path.indexOf(last, at) >= 0);
}

/** One spelling for both sides, as in `Robots::spelt`. */
const spelt = (path) => path.replace(/%[0-9a-f]{2}|[^\x21-\x7e]/gi, (one) => {
    if (one.length === 1) {
        return encodeURIComponent(one);
    }

    const letter = String.fromCharCode(parseInt(one.slice(1), 16));

    return /[A-Za-z0-9._~-]/.test(letter) ? letter : one.toUpperCase();
});

function allows(lines, path) {
    let [longest, may] = [-1, true];

    for (const line of lines) {
        if ((line.path.length > longest || (line.path.length === longest && line.allows)) && fits(line.path, path)) {
            [longest, may] = [line.path.length, line.allows];
        }
    }

    return may;
}

/** What is no such list closes everything: better no page than one that was read past the rules. */
export function understood(said) {
    const isPaths = (paths) => Array.isArray(paths) && paths.every((one) => typeof one === 'string');

    return Array.isArray(said?.hosts) && said.hosts.every((one) => typeof one?.host === 'string' && isPaths(one.paths))
        && Array.isArray(said.robots) && said.robots.every((one) => typeof one?.path === 'string' && typeof one.allows === 'boolean') ? said : null;
}

/**
 * @param {URL} to
 * @param {string} site the host the page is on, whose robots file the lines are
 * @param {{hosts: list<{host: string, under: boolean, paths: list<string>, languages: boolean}>, robots: list<{allows: boolean, path: string}>}} rules
 * @returns {string|null} why it is closed
 */
export function closedBy(to, site, rules) {
    const host = to.hostname.replace(/\.$/, '');
    const asked = to.pathname + to.search;
    const path = plain(asked);
    const isClosed = rules.hosts.some((one) => (host === one.host || (one.under && host.endsWith(`.${one.host}`)))
        && one.paths.some((part) => isUnder(path, plain(part)) || (one.languages && isUnder(path.replace(LANGUAGE, ''), plain(part)))));

    return isClosed ? 'closed' : (host === site && !allows(rules.robots, spelt(asked)) ? 'robots' : null);
}
