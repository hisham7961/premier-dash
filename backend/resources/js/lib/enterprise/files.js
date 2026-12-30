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
