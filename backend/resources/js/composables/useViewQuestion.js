/*
 * What a page told by the server is asked, kept in its address, so that it can be sent to a colleague, who sees what
 * they may.
 *
 * Days, currency and tax are the choice a reader takes along through the product. Where the address names none, that
 * choice holds and is written into it; where it names them, they become it. Whoever is sent the address is therefore
 * asked the same, whatever they last chose themselves.
 */
import { computed, provide, ref, shallowRef, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useAddressFilters } from './useAddressFilters.js';
import { useResource } from './useResource.js';
import { enterpriseViews } from '../api/enterpriseViews.js';
import { FILTERS, NARROWING, OF_EVERY_VIEW, OWN_CURRENCY, TAX } from '../lib/enterprise/filters.js';
import { useAuthStore } from '../stores/auth.js';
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
        const chosen = currency === OWN_CURRENCY ? null : currency;
        if (currency && store.currency !== chosen) store.setCurrency(chosen);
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
        const { currency = days.currency, ...said } = address.asked.value;

        return { ...days, ...said, currency: currency === OWN_CURRENCY ? undefined : currency, ...(isOfOthers.value ? Object.fromEntries(Object.keys(sayingNothing).map((name) => [name, undefined])) : {}), companies: companies() };
    });

    /** The same for the same question, whether its days came from the address or from what was chosen before. */
    const isAskedAs = () => JSON.stringify(Object.entries(asked.value).filter(([, value]) => value !== undefined && value !== null).sort(([one], [other]) => (one < other ? -1 : 1)));

    const resource = useResource((signal) => enterpriseViews.show(view(), asked.value, signal), { ready: () => companies() !== null, also: isAskedAs });
    /** What there is to choose, of the last answer: it stays while another is asked for and where that one fails, or a choice could not be taken back. */
    const known = shallowRef(null);
    watch(resource.data, (answer) => { if (answer?.data) known.value = { view: answer.data.view, choices: answer.data.choices }; }, { flush: 'sync' });
    const auth = useAuthStore();
    watch(() => JSON.stringify([view(), companies(), auth.user?.id, auth.user?.authority, ['forbidden', 'off'].includes(resource.state.value)]), () => { known.value = null; }, { flush: 'sync' });

    // Another company or another page is another question: nothing of the one before stays in sight for a moment.
    watch(() => [view(), companies()], resource.clear, { flush: 'sync' });
    watch(() => JSON.stringify([view(), isAskedAs()]), () => { if (companies() !== null) resource.load(); }, { immediate: true });

    /*
     * What is asked and does not stand in the address is written there, once the address says whose page it is. A step
     * on the way back is none of these: it is the same page, with its question said.
     */
    const here = route.path;
    const unsaid = () => Object.fromEntries(Object.entries({ view: view(), ...store.query, currency: store.currency ?? OWN_CURRENCY })
        .filter(([name, value]) => name !== 'companies' && value && route.query[name] === undefined));
    watch(() => [route.query, companies(), isOfOthers.value], () => {
        const isSaid = companies() !== null && route.path === here && !isOfOthers.value && String(route.query.entities ?? route.query.entity ?? companies()) === companies();
        if (isSaid && Object.keys(unsaid()).length > 0) address.set(unsaid());
    }, { immediate: true, flush: 'post' });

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
        address.set({ page: null, currency: currency ?? OWN_CURRENCY, tax_basis: tax });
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
        beginAgain() {
            store.setRange('last_30_days');
            store.setCurrency(null);
            store.setTaxBasis('excluding_tax');
            address.clear();
        },
        /** Out of a page that is not there, to the one its area opens with. */
        leave: () => address.set({ ...sayingNothing, view: null }),
    };
    provide('enterprise.question', question);

    return { ...question, resource, known };
}
