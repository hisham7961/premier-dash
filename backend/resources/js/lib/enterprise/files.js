/* How a file stands, as the colour of its mark, and the days and figures of what it holds. */
import { formatDate, formatDateTime } from '../format.js';
import { inLanguage } from '../legalWords.js';

export const TONES = { looking: 'info', looked: 'warning', taking: 'info', taken: 'positive', stopped: 'danger', undoing: 'info', undone: 'neutral', let_go: 'neutral' };

export const isUnderWay = (file) => ['looking', 'taking', 'undoing'].includes(file?.state.key);

/** How a file is drawn: taken in is whole, taken back or never taken in is broken, and the rest waits. */
export const LOOKS = { taken: 'in', undone: 'back', let_go: 'back' };

/** The sources as they want a hand: one whose file waits, then by how far it is brought, then those whose files name no days, and last what nothing came for. */
export function byReach(sources, files) {
    const waits = new Set(files.filter(({ state }) => ['looked', 'stopped'].includes(state.key)).map(({ source }) => source?.id));
    const rank = (one) => (waits.has(one.id) ? 0 : one.covered_to ? 1 : one.has_files ? 2 : 3);

    return [...sources].sort((one, other) => rank(one) - rank(other) || String(one.covered_to ?? '').localeCompare(String(other.covered_to ?? '')));
}

const FIGURES = ['money', 'rate', 'quantity', 'decimal', 'integer'];

export const isFigure = ({ type }) => FIGURES.includes(type);

/** One value of a first line, as a person reads it. An amount stays digit for digit what will be taken in. */
export function readable(value, column, locale, t) {
    if (value === null || value === undefined || value === '') return null;
    if (column.type === 'day') return formatDate(value, locale);
    if (column.type === 'moment') return formatDateTime(value, locale);
    if (column.type === 'flag') return t(value === '1' ? 'app.yes' : 'app.no');
    const word = column.words?.find(({ key }) => key === value);

    return word ? inLanguage(locale, word.name, word.name_ar) : value;
}

/**
 * What became of the lines of a file, or what would become of them: `read` is how many there are, `parts` come to that many,
 * in the order they are drawn, and `beside` counts what stands no longer because of it, which are no lines of its own. A part
 * without a figure (`says`) is what is left over: the server counts it only once the file is in.
 *
 * @returns {{ read: number|null, parts: { key: string, n: number, hue: string, look: string, says: boolean }[], beside: { key: string, n: number }[] }}
 */
export function linesOf({ state, rows, seen }) {
    const part = (key, n, hue, look = 'full', says = true) => ({ key, n: Math.max(0, n), hue, look, says });
    const drawn = (read, parts, beside = []) => ({ read, parts: parts.filter(({ n }) => n > 0), beside: beside.filter(({ n }) => n > 0) });

    if (['looking', 'looked', 'let_go'].includes(state.key)) {
        if (!seen) return drawn(state.key === 'let_go' ? rows.read : null, []);

        return drawn(seen.read, [part('rest', seen.read - seen.there - seen.refused, 'teal', state.key === 'let_go' ? 'empty' : 'open', false), part('same', seen.there, 'graphite'), part('refused', seen.refused, 'coral', 'empty')]);
    }
    const back = state.key === 'undone' ? 'empty' : 'full';

    return drawn(rows.read, [
        part('fresh', rows.fresh, 'teal', back), part('changed', rows.changed, 'azure', back), part('same', rows.same, 'graphite'), part('older', rows.older, 'graphite', 'empty'), part('refused', rows.refused, 'coral', 'empty'),
        part('ahead', ['taking', 'stopped'].includes(state.key) ? (seen?.read ?? 0) - rows.read : 0, 'teal', 'open', false),
    ], [{ key: 'gone', n: rows.gone }]);
}

/** Lines that are left out for one reason are one entry: the field, why, and the numbers of its lines. */
export function byReason(lines) {
    const found = new Map();
    for (const { line, field, text, text_ar: textAr } of lines) {
        const key = `${field?.name ?? ''}|${text}`;
        if (!found.has(key)) found.set(key, { key, field, text, text_ar: textAr, lines: [] });
        found.get(key).lines.push(line);
    }

    return [...found.values()];
}

/** The columns of the first lines that differ from line to line, and apart from them those that say one thing in all, or nothing. */
export function columnsOf({ columns, rows }) {
    if (rows.length < 3) return { differ: columns, alike: [], blank: [] };
    const values = ({ key }) => new Set(rows.map((row) => row.values[key] ?? ''));
    const blank = columns.filter((one) => values(one).size === 1 && values(one).has(''));
    const alike = columns.filter((one) => !isFigure(one) && values(one).size === 1 && !values(one).has(''));
    const differ = columns.filter((one) => !blank.includes(one) && !alike.includes(one));

    return differ.length > 1 ? { differ, alike, blank } : { differ: columns, alike: [], blank: [] };
}

/** A file that waits for the word of whoever takes it in and for nothing else. */
export const isClean = ({ state, may, findings }) => state.key === 'looked' && may.includes('take') && findings.every(({ level }) => level === 'says');
