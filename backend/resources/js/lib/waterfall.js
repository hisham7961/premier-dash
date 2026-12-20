/*
 * Walking a bridge — the arithmetic behind a waterfall chart.
 *
 * A bridge is a list of steps that must add up: an opening total, some signed movements,
 * and a closing total. Drawing it means turning each step into a floating bar, which is
 * two numbers — where the bar starts and how tall it is. That is arithmetic, so it lives
 * here where a test can hold it, rather than inside the component that draws it.
 *
 * The rules, in one place:
 *
 *   - A total (`sign` 0) stands on nothing. Its bar runs from zero to the figure itself,
 *     and it RESETS the running figure rather than adding to it, because the server
 *     measured it directly. A closing total that disagrees with the walked steps is a
 *     disagreement worth seeing, not one to paper over.
 *   - A rise (`sign` +1) stands on the figure before it and reaches the figure after.
 *   - A fall (`sign` -1) stands on the figure after it and reaches the figure before, so
 *     the bar still spans exactly the amount that moved.
 *   - A step with no value contributes NO bar — not a bar of nought. Missing is not zero
 *     anywhere in this product (V3 §58), and a zero-height bar in a chart reads as "this
 *     did not move", which is a different and false claim. The running figure carries on
 *     unchanged and the table beside the chart says why the figure is missing.
 *
 * `value` arrives as the API's decimal string and is unsigned: the direction is in `sign`,
 * never in the number. A negative value for a step is read as its magnitude, so a server
 * that signs its own figures cannot flip a bar upside down.
 */

/**
 * @param {Array<{id?: string, label?: string, value?: string|number|null, sign?: number}>} steps
 * @returns {Array<object>} each step with `base`, `span`, `from` and `to` added; all four
 *                          are null for a step whose value is missing or unreadable.
 */
export function walk(steps) {
    let running = 0;

    return (steps ?? []).map((step) => {
        const missing = step.value === null || step.value === undefined || step.value === '';
        const amount = missing ? Number.NaN : Number(step.value);

        if (!Number.isFinite(amount)) {
            return { ...step, base: null, span: null, from: null, to: null };
        }

        if (!step.sign) {
            running = amount;

            return { ...step, base: 0, span: running, from: 0, to: running };
        }

        const from = running;
        const magnitude = Math.abs(amount);
        running = from + Math.sign(step.sign) * magnitude;

        return { ...step, base: Math.min(from, running), span: magnitude, from, to: running };
    });
}

/**
 * Does the last total agree with the opening total and the movements between them?
 *
 * Used to decide whether the chart may claim the steps add up. It never corrects a figure:
 * where the server's closing total differs from the walked one, both are true observations
 * and the difference belongs on the screen, not in a silent adjustment.
 *
 * @param {Array<object>} walked rows from `walk`
 * @param {number} tolerance the largest difference still counted as agreement
 * @returns {{agrees: boolean, walked: number|null, stated: number|null, difference: number|null}}
 */
export function reconciles(walked, tolerance = 0.0000005) {
    const totals = walked.filter((step) => !step.sign && step.span !== null);

    if (totals.length < 2) {
        return { agrees: true, walked: null, stated: null, difference: null };
    }

    const closing = totals[totals.length - 1];
    const opening = totals[0];
    let sum = opening.to;
    let seenOpening = false;

    for (const step of walked) {
        if (step === opening) {
            seenOpening = true;
            continue;
        }
        if (step === closing) break;
        if (!seenOpening || !step.sign || step.span === null) continue;

        sum += Math.sign(step.sign) * step.span;
    }

    const difference = sum - closing.to;

    return {
        agrees: Math.abs(difference) <= tolerance,
        walked: sum,
        stated: closing.to,
        difference,
    };
}
