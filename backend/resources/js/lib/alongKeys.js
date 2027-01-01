/*
 * A drawing of days whose marks are buttons has one stop of the tab key, and the arrows walk along it in the order of time:
 *
 *     <ol @keydown="alongKeys"> <button :tabindex="isStop(day) ? 0 : -1" /> </ol>
 *
 * Time runs from left to right in both languages, so the right arrow is always the later one. The stop is the mark that is in hand, else the last.
 */
const FAR = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1 };

/** Which mark a key leads to: its place among so many, or null where the key says nothing here. */
export function placeAfter(key, at, many) {
    if (many === 0) return null;
    if (key === 'Home') return 0;
    if (key === 'End') return many - 1;

    return FAR[key] === undefined ? null : Math.min(many - 1, Math.max(0, at + FAR[key]));
}

export function alongKeys(event) {
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    const marks = [...event.currentTarget.querySelectorAll('button')];
    const to = placeAfter(event.key, marks.indexOf(event.target), marks.length);
    if (to === null) return;
    event.preventDefault();
    marks[to].focus();
}
