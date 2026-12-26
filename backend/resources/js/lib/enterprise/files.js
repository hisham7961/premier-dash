/* How a file stands, as the colour of its mark, and the days and figures of what it holds. */
import { formatDate, formatDateTime } from '../format.js';
import { inLanguage } from '../legalWords.js';

export const TONES = { looking: 'info', looked: 'warning', taking: 'info', taken: 'positive', stopped: 'danger', undoing: 'info', undone: 'neutral', let_go: 'neutral' };

export const isUnderWay = (file) => ['looking', 'taking', 'undoing'].includes(file?.state.key);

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
