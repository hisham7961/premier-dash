/* How long something lasts, in the largest unit it is a whole number of. */
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const UNITS = [['days', 1440], ['hours', 60], ['minutes', 1]];

export function useSpans() {
    const { t, tn, locale } = useI18n();
    const span = (minutes) => {
        if (minutes === null || minutes === undefined) return t('enterprise.keep.notAgreed');
        if (minutes === 0) return t('enterprise.keep.nothingAtAll');
        const [unit, size] = UNITS.find(([, whole]) => minutes % whole === 0);

        return tn(`enterprise.keep.lasts.${unit}`, minutes / size, { n: formatNumber(minutes / size, { locale: locale.value }) });
    };

    /** What typed minutes come to, once they are an hour or more. */
    const spanOf = (typed) => (Number.isInteger(Number(typed)) && Number(typed) >= 60 ? span(Number(typed)) : null);

    return { span, spanOf };
}
