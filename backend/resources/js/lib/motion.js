/*
 * Movement, in one place.
 *
 * Something moves only when it became something else, and shows what it became: a column goes from its old height
 * to its new one, a mark slides to what was chosen, rows go to their new places, a figure runs from the value that
 * stood there. Nothing moves because a page was opened, nothing comes in piece by piece, nothing runs for ever.
 *
 * Three times and one spring without a bounce, out of `design/tokens.json`. They stand here as numbers for
 * everything a script moves; the stylesheet has the same as `--time-*` and `--spring`, and `motion.test.mjs`
 * holds the two together.
 *
 * On every frame only `transform` and `opacity` run, so that no page is laid out again while something moves.
 * Whoever asked for less movement gets none: what changed stands at once where it belongs.
 */

/** @type {Readonly<{quick: number, base: number, slow: number}>} */
export const TIME = Object.freeze({
    /** An answer to a touch. */
    quick: 180,
    /** A value or a place that changed. */
    base: 240,
    /** A page or a sheet. */
    slow: 320,
});

/** The spring, by the places it has reached in even steps of its time. */
export const SPRING = Object.freeze([0, 0.113, 0.318, 0.513, 0.668, 0.781, 0.859, 0.911, 0.945, 0.967, 0.981, 0.989, 0.995, 0.998, 1]);
export const EASING = `linear(${SPRING.join(', ')})`;

/** How far along something is after `share` of its time. */
export function sprung(share) {
    if (!(share > 0)) return 0;
    if (share >= 1) return 1;
    const at = share * (SPRING.length - 1);
    const step = Math.floor(at);

    return SPRING[step] + (SPRING[step + 1] - SPRING[step]) * (at - step);
}

/**
 * Whether this reader wants movement at all. Where nobody can be asked, nothing was asked for.
 *
 * @returns {boolean}
 */
export function motionAllowed() {
    return !globalThis.window?.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
}

/** How a window goes to a place in its page: gliding, or at once for whoever asked for less movement. The browser asks nobody itself. */
export const glide = () => (motionAllowed() ? 'smooth' : 'auto');

const canMove = (el) => typeof el?.animate === 'function' && motionAllowed();

/**
 * One movement of one element. A new one takes the place of an earlier one that still runs.
 *
 * @param {Element} el
 * @param {Keyframe[]} frames `transform` and `opacity` only
 * @param {{time?: number}} options
 * @returns {Animation|null} null where nothing moves
 */
export function move(el, frames, { time = TIME.base } = {}) {
    if (!canMove(el)) return null;
    el.getAnimations?.().filter(({ id }) => id === 'premier').forEach((one) => one.cancel());

    return el.animate(frames, { duration: time, easing: EASING, id: 'premier' });
}

/**
 * A mark goes from the stretch it had to the stretch it has: a column to its new height, a bar to its new length.
 *
 * Both stretches are `{ at, length }` as shares of the same field, so nothing is measured.
 *
 * @param {Element} el the mark, standing where it belongs already
 * @param {{axis?: 'x'|'y', way?: 1|-1}} options `way` is -1 where shares are counted from the right
 */
export function goesFrom(el, was, is, { axis = 'y', way = 1, time = TIME.base } = {}) {
    if (!was || !is || !(is.length > 0) || !(was.length > 0)) return null;
    if (Math.abs(was.at - is.at) < 1e-4 && Math.abs(was.length - is.length) < 1e-4) return null;
    const shift = ((was.at - is.at) / is.length) * 100 * way;
    const scale = was.length / is.length;
    const origin = axis === 'y' ? '50% 0%' : way < 0 ? '100% 50%' : '0% 50%';
    const from = axis === 'y' ? `translateY(${shift.toFixed(3)}%) scaleY(${scale.toFixed(5)})` : `translateX(${shift.toFixed(3)}%) scaleX(${scale.toFixed(5)})`;

    return move(el, [{ transform: from, transformOrigin: origin }, { transform: 'none', transformOrigin: origin }], { time });
}

/**
 * One picture becomes another where no mark of the one is a mark of the other, a line for instance. What stood there
 * is kept for a moment over what stands there now, and goes.
 *
 *     const become = fades(svg);   // before the change
 *     become();                    // after it
 */
export function fades(el, { time = TIME.base } = {}) {
    if (!canMove(el) || !el.parentNode || typeof el.cloneNode !== 'function') return () => null;
    const ghost = el.cloneNode(true);
    ghost.setAttribute('aria-hidden', 'true');
    ghost.setAttribute('data-ghost', '');

    return () => {
        if (!el.parentNode) return null;
        el.parentNode.querySelectorAll(':scope > [data-ghost]').forEach((one) => one.remove());
        el.after(ghost);
        const going = ghost.animate([{ opacity: 1 }, { opacity: 0 }], { duration: time, easing: EASING, fill: 'forwards' });
        const gone = () => ghost.remove();
        going.finished.then(gone, gone);

        return move(el, [{ opacity: 0 }, { opacity: 1 }], { time });
    };
}

/**
 * A figure runs from the value that stood there to the new one, never up from nought, and ends on exactly what the
 * server said. A figure that was not known, or is not known now, does not run: there is no value between.
 *
 *     const stop = runs(before, after, (value, isLast) => { shown.value = isLast ? after : value; });
 *
 * @param {string|number|null} from what stood there
 * @param {string|number|null} to what stands there now
 * @param {(value: number|string|null, isLast: boolean) => void} write is given `to` itself at the end
 * @returns {() => void} ends it at once, on the last value
 */
export function runs(from, to, write, { time = TIME.base } = {}) {
    const amount = (value) => (value === null || value === undefined || value === '' ? Number.NaN : Number(value));
    const [start, end] = [amount(from), amount(to)];
    const frame = globalThis.requestAnimationFrame;
    if (!Number.isFinite(start) || !Number.isFinite(end) || start === end || !frame || !motionAllowed()) {
        write(to, true);

        return () => {};
    }
    const limit = Math.min(time, TIME.base);
    let began = null;
    let handle = null;
    const step = (now) => {
        began ??= now;
        const share = (now - began) / limit;
        if (share >= 1) { handle = null; write(to, true); return; }
        write(start + (end - start) * sprung(share), false);
        handle = frame(step);
    };
    handle = frame(step);

    return () => {
        if (handle === null) return;
        globalThis.cancelAnimationFrame?.(handle);
        handle = null;
        write(to, true);
    };
}

const placeOf = (el) => { const { left, top, width, height } = el.getBoundingClientRect(); return { left, top, width, height }; };

/**
 * What stands under one another goes to its new place: a list that was sorted, a matter that was decided and the
 * next one that steps up, a row that opened and pushed the others down.
 *
 *     const settle = remember(list);   // before the change
 *     settle();                        // after it
 *
 * What came is faded in where it stands; what left fades where it stood, over what took its place. More rows than
 * `most` do not move: nobody follows two hundred of them.
 */
export function remember(parent, { time = TIME.base, most = 60 } = {}) {
    const before = parent && canMove(parent) ? [...parent.children] : [];
    if (before.length === 0 || before.length > most) return () => {};
    const box = placeOf(parent);
    const places = new Map(before.map((el) => [el, placeOf(el)]));

    return () => {
        const now = [...parent.children].filter((el) => !el.hasAttribute('data-ghost'));
        if (now.length > most) return;
        const moved = placeOf(parent);
        now.forEach((el) => {
            const was = places.get(el);
            const is = placeOf(el);
            if (!was) { move(el, [{ opacity: 0 }, { opacity: 1 }], { time }); return; }
            const [x, y] = [was.left - box.left - (is.left - moved.left), was.top - box.top - (is.top - moved.top)];
            if (Math.abs(x) > 0.5 || Math.abs(y) > 0.5) move(el, [{ transform: `translate(${x.toFixed(1)}px, ${y.toFixed(1)}px)` }, { transform: 'none' }], { time });
        });
        // A row of a table has no place outside its table, so there what left is simply gone.
        if (/^(?:TBODY|TABLE|THEAD)$/.test(parent.tagName)) return;
        before.filter((el) => !el.isConnected).forEach((el) => {
            const was = places.get(el);
            el.setAttribute('data-ghost', '');
            el.setAttribute('aria-hidden', 'true');
            el.inert = true;
            Object.assign(el.style, { position: 'absolute', top: `${was.top - box.top}px`, insetInlineStart: 'auto', width: `${was.width}px`, height: `${was.height}px`, margin: '0', pointerEvents: 'none' });
            el.style.left = `${was.left - box.left}px`;
            if (globalThis.getComputedStyle(parent).position === 'static') parent.style.position = 'relative';
            parent.append(el);
            const gone = () => el.remove();
            el.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'scale(0.98)' }], { duration: Math.min(time, TIME.quick), easing: EASING, fill: 'forwards' }).finished.then(gone, gone);
        });
    };
}
