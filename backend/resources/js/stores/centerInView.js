/*
 * What is in view in a center: which company, or which several, and what it is narrowed to. The strategic center and
 * the connectivity center are two stores made of this.
 *
 * A center has no scope of its own beside the application's. The company is the legal entity that is
 * chosen everywhere (`filters.entity`), choosing one brings its books into view, and somebody who chooses
 * other companies outside finds the center on one of those. The days, the tax basis and the currency are
 * the ones every page has. Kept here is only what no other page knows: several companies asked for by
 * name, and what belongs to one of them, such as a brand or a market.
 *
 * The address says the same (`useCenterAddress`). Neither is a permission: the server is asked again
 * each time, and a company that is not in its list is not opened whatever the address says.
 */
import { computed, ref, watch } from 'vue';
import { useResource } from '../composables/useResource.js';
import { RANGE_PRESETS, useFilterStore } from './filters.js';

/**
 * What `defineStore` takes for one.
 *
 * @param {object} center
 * @param {string} center.keptAs under which name the choice is kept for the session
 * @param {(signal: AbortSignal) => Promise<object>} center.ask gives `{ data: { is_on, companies: [{ id, name, name_ar, is_on, closed, books }] } }`
 * @param {{KEPT_HERE: string[], OF_A_COMPANY: string[], daysIn: Function, readable: Function}} center.filters what it can be narrowed to
 */
export const centerInView = ({ keptAs: STORAGE_KEY, ask, filters: { KEPT_HERE, OF_A_COMPANY, daysIn, readable } }) => {
    const nothing = () => ({ of: null, ...Object.fromEntries(KEPT_HERE.map((name) => [name, null])) });

    function restored() {
        try {
            const { kept, group } = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '{}');

            return {
                kept: { ...nothing(), of: Number.isInteger(kept?.of) ? kept.of : null, ...Object.fromEntries(KEPT_HERE.map((name) => [name, readable(name, kept?.[name])])) },
                group: Array.isArray(group) && group.length > 0 && group.every(Number.isInteger) ? group : null,
            };
        } catch {
            return { kept: nothing(), group: null };
        }
    }

    return () => {
        const filters = useFilterStore();
        /** Somebody is in the center. Outside it a change of company asks nothing here. */
        const isOpen = ref(false);
        const center = useResource((signal) => ask(signal), { ready: () => isOpen.value });

        const { kept: before, group: together } = restored();
        const kept = ref(before);
        const several = ref(together);
        /** The company an address names, until the list says whether it is theirs. */
        const named = ref(null);
        const refused = ref(null);

        const isOn = computed(() => center.data.value?.data?.is_on === true);
        /** Those the reader may know of, each with why it is closed to them, if it is. */
        const companies = computed(() => center.data.value?.data?.companies ?? []);
        const isOpenFor = (one) => isOn.value && one.closed === null && one.is_on;

        const isChosenOutside = ({ books }) => books.length === 0 || books.some((id) => filters.companies.includes(id));

        const company = computed(() => {
            const chosen = companies.value.find(({ id }) => id === filters.entity);
            if (chosen && isChosenOutside(chosen)) return chosen;
            const near = companies.value.filter(({ books }) => books.some((id) => filters.companies.includes(id)));

            return near.find(isOpenFor) ?? companies.value.find(isOpenFor) ?? near[0] ?? companies.value[0] ?? null;
        });

        /** Several beside one another, by name, as far as they are open. */
        const group = computed(() => {
            const open = (several.value ?? []).filter((id) => companies.value.some((one) => one.id === id && isOpenFor(one)));

            return open.length > 0 ? open : null;
        });

        /** Those of the choice that are on the list, open or not: the server leaves out whoever is closed and says why. */
        const asked = computed(() => (group.value === null ? null : several.value.filter((id) => companies.value.some((one) => one.id === id))));

        function choose(id) {
            filters.setEntity(id);
            filters.bringIntoView(companies.value.find((one) => one.id === id)?.books ?? []);
        }

        const chooseSeveral = (ids) => { several.value = ids === null || ids.length === 0 ? null : [...ids].sort((a, b) => a - b); };

        // Before anything is drawn: the page of an address never opens on another company than the one it names.
        watch([named, () => center.state.value, companies], () => {
            if (named.value === null || center.state.value !== 'ready') return;
            const id = named.value;
            const isTheirs = companies.value.some((one) => one.id === id);
            refused.value = isTheirs ? null : id;
            named.value = null;
            if (isTheirs) choose(id);
        }, { flush: 'sync' });

        const holds = (name) => !OF_A_COMPANY.includes(name) || kept.value.of === (company.value?.id ?? null);

        /** What a filter stands on, or null where it is not narrowed by it. */
        const valueOf = (name) => {
            if (name === 'days') return filters.range;
            if (name === 'basis') return filters.taxBasis;
            if (name === 'currency') return filters.currency;

            return holds(name) ? kept.value[name] : null;
        };

        /** @param {object} changes by name of the filter; `days` is `{ range, start, end }`. `of` is whose they are, where it is not the company in view */
        function narrow({ days, basis, currency, ...own }, of = company.value?.id ?? null) {
            if (days?.range === 'custom') filters.setCustomRange(days.start, days.end);
            else if (days && RANGE_PRESETS.includes(days.range)) filters.setRange(days.range);
            if (basis !== undefined) filters.setTaxBasis(basis);
            if (currency !== undefined) filters.setCurrency(currency);
            if (Object.keys(own).length === 0) return;

            // What was chosen of another company does not come along with a choice of this one.
            const foreign = kept.value.of !== of && OF_A_COMPANY.some((name) => name in own);
            kept.value = { ...kept.value, ...(foreign ? { ...Object.fromEntries(OF_A_COMPANY.map((name) => [name, null])), of } : {}), ...own };
        }

        /** The filters of these names as an address has them: only those that are set. */
        const inAddress = (names) => Object.fromEntries(names.flatMap((name) => {
            if (name !== 'days') return [[name, valueOf(name)]];

            return filters.isCustom ? [['range', 'custom'], ['start', filters.start], ['end', filters.end]] : [['range', filters.range]];
        }).filter(([, value]) => value !== null));

        /** The same as a request has them, which calls the tax basis what every other address does. */
        const inRequest = (names) => {
            const { basis, ...rest } = inAddress(names);

            return basis === undefined ? rest : { ...rest, tax_basis: basis };
        };

        /** Takes from an address what it names, and leaves everything else as it was chosen. */
        function read(query, names, { alone = false } = {}) {
            const id = /^[1-9]\d*$/.test(query.entity ?? '') ? Number(query.entity) : null;
            refused.value = null;
            if (id !== null) {
                if (alone) several.value = null;
                if (id !== company.value?.id || center.state.value !== 'ready') named.value = id;
            }

            const said = Object.fromEntries(names.filter((name) => name !== 'days').map((name) => [name, readable(name, query[name])]).filter(([, value]) => value !== null));
            const days = names.includes('days') ? daysIn(query, RANGE_PRESETS) : null;
            narrow({ ...said, ...(days === null ? {} : { days }) }, id ?? company.value?.id ?? kept.value.of);
        }

        watch([kept, several], () => {
            try {
                sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ kept: kept.value, group: several.value }));
            } catch {
                // Without storage the choice lasts as long as the page does.
            }
        });

        function enter() {
            isOpen.value = true;
            if (center.state.value === 'idle') center.load();
        }

        function leave() {
            isOpen.value = false;
        }

        function reset() {
            kept.value = nothing();
            several.value = named.value = refused.value = null;
            center.clear();
        }

        return {
            state: center.state, error: center.error, told: center.data, ofACompany: OF_A_COMPANY, isOn, companies, company, group, asked, refused, named, isOpenFor,
            choose, chooseSeveral, valueOf, narrow, inAddress, inRequest, read, enter, leave, reset,
            reload: () => center.load(),
            forgetNamed: () => { refused.value = null; },
        };
    };
};
