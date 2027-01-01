/*
 * Where the keyboard goes once a window closes: to what opened it. What was saved in the window often draws that line anew, a moment after the window has gone, and the
 * keyboard would fall to the top of the page. So whoever opened it is known by its name and by what lies round it, and the one that took its place is found there.
 */

const PRESSED = 'a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), summary, [tabindex="0"]';
/** How long a page may take to draw a line anew, and how long its new line is waited for once the old one has gone. */
const WATCHED = 6000;
const AWAITED = 800;

const nameOf = (el) => `${el.tagName} ${(el.getAttribute?.('aria-label') || el.textContent || '').trim()}`;

/** What is remembered of the piece that opened a window. A line of a menu is gone with its menu, so the button of that menu is what is gone back to. */
export function placeOf(pressed) {
    if (!pressed || pressed === pressed.ownerDocument?.body) return null;
    const el = pressed.closest?.('[data-passes]')?.parentElement?.querySelector('button') ?? pressed;
    const round = [];
    for (let at = el.parentElement; at; at = at.parentElement) round.push(at);

    return { el, name: nameOf(el), round };
}

/** The piece in its place now: itself, the one of the same name, or with `orNear` the first thing to press in what is left round it. Never the whole page. */
export function standsThere(place, orNear = false) {
    if (place.el.isConnected) return place.el;
    const round = place.round.find((at) => at.isConnected);
    if (!round) return null;
    const some = [...round.querySelectorAll(PRESSED)], alike = some.filter((one) => nameOf(one) === place.name), isPage = round.matches('main, body, html');
    // Where the whole page was drawn anew, several of one name say nothing of which of them it was.
    if (alike.length > 0 && (alike.length === 1 || !isPage)) return alike[0];

    return orNear && !isPage ? some[0] ?? null : null;
}

/** Leads the keyboard back, and once more if the piece is drawn anew. Whoever has moved on meanwhile is left alone. */
export function leadBack(place) {
    if (!place) return;
    if (place.el.isConnected) place.el.focus();
    if (typeof MutationObserver === 'undefined') return;

    const doc = place.el.ownerDocument;
    const isLost = () => !place.el.isConnected && (!doc.activeElement || doc.activeElement === doc.body);
    let late = null;
    const stop = () => { watcher.disconnect(); clearTimeout(end); clearTimeout(late); };
    const look = (orNear = false) => {
        if (!isLost()) { if (doc.activeElement !== place.el) stop(); return; }
        const found = standsThere(place, orNear);
        if (found) found.focus({ preventScroll: true });
        if (found || orNear) stop(); else late ??= setTimeout(() => look(true), AWAITED);
    };
    const watcher = new MutationObserver(() => look());
    const end = setTimeout(stop, WATCHED);
    watcher.observe(doc.body, { childList: true, subtree: true });
    look();
}
