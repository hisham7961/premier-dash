/*
 * A figure of an answer, as the server wrote it, taken apart into what it is and how it moved. The server writes the movement in
 * brackets behind the figure ("1,204.500 KWD (9.12% vs. compared period)"): the words stay its own, and a sign is put before them.
 */
const MOVED = /^(.*\S)\s\(([-−+]?)([\d.,]+)([%٪][^()]*)\)$/u;
const ALONE = /^([-−+])([\d.,]+[%٪])$/u;
const signOf = (mark, figure) => (/^[0.,]*$/.test(figure) ? null : mark === '-' || mark === '−' ? 'down' : 'up');

export function figureOf(value) {
    const text = String(value ?? '');
    const whole = MOVED.exec(text);
    if (whole) return { figure: whole[1], sign: signOf(whole[2], whole[3]), moved: `${whole[2] || (signOf('', whole[3]) ? '+' : '')}${whole[3]}${whole[4].slice(0, 1)}`, against: whole[4].slice(1).trim() };
    const alone = ALONE.exec(text);

    // "+4%" says of itself that it is a movement. "-4%" may be a margin, and is left as it is.
    return { figure: text, sign: alone && alone[1] === '+' ? signOf('+', alone[2].slice(0, -1)) : null, moved: null, against: null };
}

/** The figure and its currency, which are read as one and never parted by the end of a line. */
export const together = (figure) => figure.replace(/^(\S+) ([A-Z]{3})$/, '$1\u00a0$2');

/** The figure as it is read: its whole part first, and its places and its currency quieter beside it. */
export function readAs(figure) {
    const parts = /^([-−+]?[\d,]+)((?:\.\d+)?(?:\s.*)?)$/u.exec(together(figure));

    return parts ? { whole: parts[1], rest: parts[2] } : { whole: together(figure), rest: '' };
}

const MEASURED = /^([\d,]+(?:\.\d+)?)(?: ([A-Z]{3}))?((?: \([^()]*\))*)$/u;
/**
 * How long the bar of each row of a table is, against the longest: of its first measured column, where every row was measured in one
 * unit and none is below nought. Nothing where the rows cannot be laid beside each other so.
 *
 * @returns {Array<{share: number, estimate: boolean}>|null}
 */
export function barsOf({ columns = [], rows = [] }) {
    const key = columns.find(({ kind }) => kind === 'metric')?.key;
    if (key === undefined || columns[0].kind === 'metric' || rows.length < 2) return null;
    const read = rows.map((row) => MEASURED.exec(String(row[key] ?? '')));
    if (read.some((one) => one === null) || new Set(read.map((one) => one[2])).size > 1) return null;
    const worth = read.map((one) => Number(one[1].replaceAll(',', '')));
    const most = Math.max(...worth);

    return most > 0 ? worth.map((one, i) => ({ share: one / most, estimate: /تقدير|estimate/u.test(read[i][3]) })) : null;
}

const HUES = [
    [/^\/(sales|orders|quotations|products|brands|subscriptions|targets)\b/, 'violet'], [/^\/(receivables|payables|collections)\b/, 'coral'],
    [/^\/(cash|bank|finance|expenses|profit|budget)/, 'azure'], [/^\/(inventory|stock|purchases|suppliers|shipments)/, 'amber'],
    [/^\/(customers|people|workforce|team)/, 'orchid'],
];
/** What an answer is about, by the first page the server read it from; nothing where it names none of these. */
export const hueOf = (sources) => HUES.find(([path]) => path.test(sources?.[0]?.href ?? ''))?.[1] ?? 'petrol';
