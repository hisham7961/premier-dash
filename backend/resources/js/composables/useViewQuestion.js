/*
 * What a page told by the server is asked, kept in its address, so that it can be sent to a colleague, who sees what
 * they may.
 *
 * Days, currency and tax are the choice a reader takes along through the product. Where the address names none, that
 * choice holds; where it names them, they become it.
 */
import { computed, provide, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAddressFilters } from './useAddressFilters.js';
import { useResource } from './useResource.js';
import { enterpriseViews } from '../api/enterpriseViews.js';
import { FILTERS, NARROWING, OF_EVERY_VIEW, TAX } from '../lib/enterprise/filters.js';
import { RANGE_PRESETS, useFilterStore } from '../stores/filters.js';

/**
 * @param {() => string} view its key
 * @param {() => string|null} companies as the address of the server names them, `3,5` or `all`; null while none is chosen
 */
export function useViewQuestion(view, companies) {
    const store = useFilterStore();
    const address = useAddressFilters([...OF_EVERY_VIEW, ...FILTERS]);

    watch(() => address.asked.value, ({ range, start, end, currency, tax_basis: tax }) => {
        if (range === 'custom' && start && end && (store.start !== start || store.end !== end)) store.setCustomRange(start, end);
        else if (RANGE_PRESETS.includes(range) && store.range !== range) store.setRange(range);
        if (currency && store.currency !== currency) store.setCurrency(currency);
        if (TAX.includes(tax) && store.taxBasis !== tax) store.setTaxBasis(tax);
    }, { immediate: true, flush: 'sync' });

    /*
     * What a page was narrowed to is a record or a word of the companies it was chosen for. For others it is not asked
     * for from the first moment on, and is taken out of the address as soon as the address says the others.
     */
    const isOfOthers = ref(false);
    const route = useRoute();
    const sayingNothing = Object.fromEntries(['page', ...NARROWING].map((name) => [name, null]));
    watch(companies, (_now, before) => { if (before !== null && NARROWING.some((name) => address.asked.value[name] !== undefined)) isOfOthers.value = true; }, { flush: 'sync' });
    watch(() => [route.query.entity, route.query.entities, isOfOthers.value], async () => {
        if (!isOfOthers.value || String(route.query.entities ?? route.query.entity ?? companies()) !== companies()) return;
        await address.set(sayingNothing);
        isOfOthers.value = false;
    });

    const asked = computed(() => {
        const { companies: _accounts, ...days } = store.query;

        return { ...days, ...address.asked.value, ...(isOfOthers.value ? Object.fromEntries(Object.keys(sayingNothing).map((name) => [name, undefined])) : {}), companies: companies() };
    });

    const resource = useResource((signal) => enterpriseViews.show(view(), asked.value, signal), {
        ready: () => companies() !== null, also: () => address.asked.value,
    });

    // Another company or another page is another question: nothing of the one before stays in sight for a moment.
    watch(() => [view(), companies()], resource.clear, { flush: 'sync' });
    watch(() => JSON.stringify([view(), asked.value]), () => { if (companies() !== null) resource.load(); }, { immediate: true });

    /** Any other choice begins at the first page of its rows, and so does another order. */
    const narrow = (changes) => address.set({ page: null, ...changes });
    /** The days go with the reader, and stand in the address besides. */
    function chooseDays({ range, start = null, end = null }) {
        if (range === 'custom') store.setCustomRange(start, end);
        else store.setRange(range);
        address.set({ page: null, range, start, end });
    }
    /** So do the currency and the tax. `null` is every amount in its own currency. */
    function chooseMoney({ currency = store.currency, tax_basis: tax = store.taxBasis }) {
        store.setCurrency(currency);
        store.setTaxBasis(tax);
        address.set({ page: null, currency, tax_basis: tax === 'excluding_tax' ? null : tax });
    }

    const question = {
        asked,
        narrow,
        chooseDays,
        chooseMoney,
        /** Something on the page narrows it besides days and companies, so that nothing found is not nothing there. */
        isNarrowed: computed(() => NARROWING.some((name) => address.asked.value[name] !== undefined)),
        widen: () => address.set(sayingNothing),
        /** Without anything the address says of it, where the server cannot read what it says. */
        beginAgain: () => { store.setRange('last_30_days'); address.clear(); },
    };
    provide('enterprise.question', question);

    return { ...question, resource };
}
