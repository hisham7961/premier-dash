/* How long something lasts, in days, hours and minutes, each named only where there are some: 190 minutes are 3 hours and 10 minutes. */
import { formatList, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const UNITS = [['days', 1440], ['hours', 60], ['minutes', 1]];

export function useSpans() {
    const { t, tn, locale } = useI18n();
    const span = (minutes) => {
        if (minutes === null || minutes === undefined) return t('enterprise.keep.notAgreed');
        if (minutes === 0) return t('enterprise.keep.nothingAtAll');
        const parts = UNITS.map(([unit, size], at) => [unit, Math.floor((at === 0 ? minutes : minutes % UNITS[at - 1][1]) / size)]).filter(([, n]) => n > 0);

        return formatList(parts.map(([unit, n]) => tn(`enterprise.keep.lasts.${unit}`, n, { n: formatNumber(n, { locale: locale.value }) })), locale.value);
    };

    /** What typed minutes come to, once they are an hour or more. */
    const spanOf = (typed) => (Number.isInteger(Number(typed)) && Number(typed) >= 60 ? span(Number(typed)) : null);

    return { span, spanOf };
}
