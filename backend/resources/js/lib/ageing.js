/*
 * One row of the receivables ageing table.
 *
 * A band can be in credit: an unapplied credit note, or a receipt matched to no invoice,
 * leaves the band owing money back to the customer rather than owed it. `share()` returned a
 * negative percentage for such a band and `progressWidth()` clamped it to zero, and the row
 * had no other channel for the sign — so it drew "-190.000" against a completely empty
 * track, which reads as a screen that failed rather than as money owed back.
 *
 * Lifted out of the page so the three cases can be tested without a renderer; the page could
 * not be, which is itself part of the finding.
 */

/**
 * How one ageing band is drawn.
 *
 * @param {?{state?: string, value?: string|number}} bucket the band's metric, as the API sends it
 * @param {?{state?: string, value?: string|number}} total the ageing total
 * @returns {{measured: boolean, credit: boolean, share: number}}
 *   `measured` — false where the band has no figure at all, so no track is drawn and the
 *     cell says why rather than drawing a bar of nought.
 *   `credit` — the band is owed back to the customer; the row carries a marker and the
 *     accessible text names it, instead of an empty track beside a negative figure.
 *   `share` — the band's size as a percentage of the total, always a magnitude: a bar has no
 *     negative length, and the direction is carried by `credit`.
 */
export function ageingRow(bucket, total) {
    const unmeasured = { measured: false, credit: false, share: 0 };

    if (!bucket || (bucket.state !== undefined && bucket.state !== 'ok')) return unmeasured;

    const value = Number(bucket.value);
    if (!Number.isFinite(value)) return unmeasured;

    const whole = Number(total?.value);
    const credit = value < 0;

    // The denominator is the magnitude of the total: a book that is net in credit still has
    // bands worth comparing with each other.
    const scale = Number.isFinite(whole) ? Math.abs(whole) : 0;
    const share = scale > 0 ? Math.min(100, (Math.abs(value) / scale) * 100) : 0;

    return { measured: true, credit, share };
}
