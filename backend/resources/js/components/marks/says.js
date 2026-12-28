/* How a mark writes its figure: short on the mark, whole where it is pointed at. What is not known is a dash here and a word beside it. */
import { useI18n } from '../../i18n/index.js';
import { formatNumber } from '../../lib/format.js';
import { formatDecimal, formatPercent } from '../../lib/money.js';

const isMissing = (value) => value === null || value === undefined || value === '';

/** @param {{kind?: 'money'|'count'|'percent', currency?: string|null, decimals?: number}} props */
export function useSays(props) {
    const { locale, t } = useI18n();
    const missing = () => t('metric.unavailable');
    const short = (value) => {
        if (isMissing(value)) return '–';
        if (props.kind === 'percent') return formatPercent(String(value), { locale: locale.value, decimals: 0 });

        return props.kind === 'count' ? formatNumber(value, { locale: locale.value, decimals: 0 }) : formatDecimal(String(value), { decimals: 0, locale: locale.value, compact: true });
    };
    const full = (value) => {
        if (isMissing(value)) return missing();
        if (props.kind === 'percent') return formatPercent(String(value), { locale: locale.value, decimals: 1 });

        return props.kind === 'count' ? formatNumber(value, { locale: locale.value, decimals: 0 }) : [formatDecimal(String(value), { decimals: props.decimals ?? 0, locale: locale.value }), props.currency].filter(Boolean).join(' ');
    };

    return { short, full, missing, locale, t };
}
