/*
 * How a promise of a contract is drawn, by its kind. Nothing here is a figure anybody reads: heights and lengths of what the term says and
 * of what the server counted. Null where a kind is a word and has nothing to draw.
 */
const MOST_COLUMNS = 14;
const MOST_DAYS = 62;
const heightOf = (value, most) => Math.max(8, (Number(value) / most) * 100) * 0.68;

function stepsOf(steps, period, measure) {
    const says = (one) => Number(one.percent ?? one.each ?? one.sum);
    const most = Math.max(...steps.map(says)) || 1;
    const counted = period === null ? null : Number((measure === 'pieces' ? period.pieces : period.amount?.value) ?? NaN);
    const isReached = (one) => (counted === null ? true : one.is_over ? counted > Number(one.from) : counted >= Number(one.from));

    return { form: 'steps', steps: steps.map((step) => ({ step, high: heightOf(says(step), most), isReached: isReached(step) })) };
}

export function drawingOf({ kind, body, prices }, period = null) {
    if (body.steps?.length) return stepsOf(body.steps, period, body.measure);
    if (['payment', 'delivery'].includes(kind.value) && body.days > 0 && body.days <= MOST_DAYS) return { form: 'days', days: Number(body.days), early: body.early_percent && body.early_days ? Number(body.early_days) : 0 };
    if (kind.value === 'least_quantity' && body.least && period !== null) {
        const counted = Number((body.measure === 'pieces' ? period.pieces : period.amount?.value) ?? NaN);

        return Number.isNaN(counted) ? null : { form: 'least', share: Math.min(100, (counted / Number(body.least)) * 100) };
    }
    if (kind.value === 'credit' && body.per !== 'once' && body.most_percent && Number(body.percent) > 0) {
        const [each, most] = [Number(body.percent), Number(body.most_percent)];
        const steps = Math.min(MOST_COLUMNS, Math.ceil(most / each));

        return { form: 'grows', heights: Array.from({ length: steps }, (_, at) => (Math.min(most, each * (at + 1)) / most) * 100) };
    }
    // What each parcel or order costs lies between its least and its most: how far along both begin and where the one amount that is written stands.
    if (Number(body.most_each) > Number(body.least_each) && Number(body.least_each) > 0) {
        const along = (value) => (Number(value) / Number(body.most_each)) * 100;

        return { form: 'between', from: along(body.least_each), at: body.fixed && !body.percent ? Math.min(100, along(body.fixed)) : null };
    }
    if (kind.value === 'price_list') return prices > 0 ? { form: 'count', count: prices } : null;

    return Number(body.percent) >= 1 ? { form: 'share', value: body.percent } : null;
}

const LATIN = { '٠': '0', '١': '1', '٢': '2', '٣': '3', '٤': '4', '٥': '5', '٦': '6', '٧': '7', '٨': '8', '٩': '9', '٫': '.', '٬': '' };
const plain = (written) => String(Number(written.replace(/[٠-٩٫٬]/gu, (one) => LATIN[one]).replaceAll(',', '')));

/** The words of a passage cut at its figures, each told whether the term holds it. The words themselves are never changed. */
export function markedIn(words, figures) {
    const held = new Set(figures.filter((one) => /^-?\d+(\.\d+)?$/u.test(one)).map(plain));

    return words.split(/((?:\d+(?:,\d{3})*(?:\.\d+)?[%٪]?)|(?:[٠-٩]+(?:٬[٠-٩]+)*(?:٫[٠-٩]+)?[%٪]?))/u).filter((part) => part !== '').map((part) => ({ words: part, isTaken: /^[\d٠-٩]/u.test(part) && held.has(plain(part.replace(/[%٪]$/u, ''))) }));
}
