/*
 * Opening a notice and taking one on, wherever notices are listed.
 */
import { ref } from 'vue';
import { notifications as api } from '../api/endpoints.js';
import { useAct } from './useAct.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useI18n } from '../i18n/index.js';
import { useUiStore } from '../stores/ui.js';

/** @param {() => unknown} again reads the list again, once somebody took a matter on */
export function useNotices(again) {
    const { t } = useI18n();
    const auth = useAuthStore();
    const filters = useFilterStore();
    const { busy, refusals, run } = useAct();
    const taking = ref(null);

    /** Opening one is reading it. Whether that was kept must not hold the reader back. */
    function open(item, event) {
        if (!item.read_at) api.markRead({ ids: [item.id] }).catch(() => {});

        // Opened in another tab, it leaves this one as it is.
        const company = event.defaultPrevented && !auth.isFromOutside ? filters.bringIntoView(item.companies ?? []) : null;
        if (company === null) return;

        const { display_name: shown, name } = auth.companies.find(({ id }) => id === company) ?? {};
        useUiStore().toast(t('notifications.nowShowing', { company: shown ?? name ?? '' }));
    }

    async function takeOn(item) {
        taking.value = item.id;
        if (await run(() => api.acknowledge(item.id))) await again();
    }

    return {
        open,
        takeOn,
        busyWith: (item) => busy.value && taking.value === item.id,
        refusedOn: (item) => (taking.value === item.id ? refusals.value : []),
    };
}
