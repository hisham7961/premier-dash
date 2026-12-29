/*
 * Where each thing a report waits for is settled, for this reader: the page of the group it is on, or none where that page is not theirs
 * or where it is settled in the books themselves.
 */
import { settledOn } from '../lib/consolidation.js';
import { useAuthStore } from '../stores/auth.js';
import { useGroup } from './useGroup.js';
import { useI18n } from '../i18n/index.js';

export function useSettling() {
    const { t } = useI18n();
    const auth = useAuthStore();
    const { group, may } = useGroup();
    const opens = (page) => (['entries', 'matches'].includes(page) ? may.value.see_figures : true) && (page === 'matches' || group.value.holds_all);

    /** @returns {{ key: string, to: object, label: string }|null} */
    function pageOf(reason) {
        // The end of a company's financial year is on the legal record, which has its own key.
        if (reason.code === 'year_end_not_known') {
            return auth.can('legal.view') ? { key: 'entities', to: { name: 'legal.entities' }, label: t('consolidation.toEntities') } : null;
        }
        const { page, list } = settledOn(reason) ?? {};

        return page && opens(page)
            ? { key: `${page}-${list ?? ''}`, to: { path: `/finance/consolidation/${group.value.id}/${page}`, query: list ? { state: list } : {} }, label: t(list === 'contacts' ? 'consolidation.matches.states.contacts' : `consolidation.tabs.${page}`) }
            : null;
    }

    /** Two companies can lack the same thing, and it is said once. */
    const eachOnce = (reasons) => [...new Map(reasons.map((reason) => [reason.en, reason])).values()];

    /** How many of them each page settles, the page with the most first; what no page here settles comes last, without a way. */
    function pagesOf(reasons) {
        const pages = new Map();
        for (const reason of eachOnce(reasons)) {
            const page = pageOf(reason) ?? { key: '', to: null, label: t('consolidation.report.elsewhere') };
            pages.set(page.key, { ...page, count: (pages.get(page.key)?.count ?? 0) + 1 });
        }

        return [...pages.values()].sort((a, b) => Boolean(b.to) - Boolean(a.to) || b.count - a.count);
    }

    return { pageOf, eachOnce, pagesOf };
}
