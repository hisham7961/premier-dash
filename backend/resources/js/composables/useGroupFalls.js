/*
 * The way from what the companies of a group sold to what is left for its owners, out of one report, and the words it is told in.
 *
 *     const { falls, words, say, share } = useGroupFalls(report);      <Falls v-if="falls" v-bind="falls" … />
 */
import { computed } from 'vue';
import { fallsOfReport } from '../lib/groupDrawing.js';
import { formatDecimal, formatPercent } from '../lib/money.js';
import { useI18n } from '../i18n/index.js';

export function useGroupFalls(report) {
    const { t, locale } = useI18n();
    const word = (key) => t(`consolidation.report.word.${key}`);
    const say = (value) => formatDecimal(String(value), { compact: true, decimals: Math.abs(Number(value)) < 1000 ? 0 : 1, locale: locale.value });
    const share = (percent) => formatPercent(percent, { locale: locale.value, decimals: 1 });
    const words = computed(() => ({
        others: word('others'), inside: word('inside'), differences: word('differences'), theirs: word('theirs'), ours: word('ours'),
        income: word('income'), group: word('group'), gross: word('gross'), result: word('result'), of: word('of'),
        worth: word('worth'), assets: word('assets'), against: word('against'),
    }));
    const falls = computed(() => (report.value ? fallsOfReport(report.value, { say, share, words: words.value, locale: locale.value }) : null));

    return { falls, words, say, share };
}
