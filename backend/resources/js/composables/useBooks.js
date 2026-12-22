/*
 * Whose books the audit pages are reading, and a run over them that is still going.
 *
 * A legal entity may answer for several companies, and each keeps its own books. One is read at a
 * time, and the pages of the audit agree on which.
 */
import { computed, onBeforeUnmount, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { audit as api } from '../api/endpoints.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useEntityResource, useLegalEntity } from './useLegalScope.js';

/** How often a run under way is asked how far it has got. */
const EVERY = 4000;

/** `?company=12` in the address chooses it, so an alert opens on the books it is about. */
export function useBooksOf() {
    const auth = useAuthStore();
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();

    const named = Number(route.query.company);
    if (Number.isInteger(named) && named > 0) {
        filters.setBooksCompany(named);
        // The entities on offer are those of the companies chosen at the top. An alert about another
        // one would open on the wrong entity's books, so that company is chosen first. It names a
        // view and never a grant: a company the reader does not hold changes nothing.
        if (!filters.companies.includes(named) && auth.companies.some(({ id }) => id === named)) filters.setCompanies([named]);
    }

    const { entity } = useLegalEntity();

    return {
        /** Null leaves it to the server, which answers for the entity's first. */
        companyId: computed(() => {
            const links = entity.value?.company_links ?? [];

            // A choice made under another entity is not one this entity answers for.
            return links.some((link) => link.link_state === 'verified' && link.company_id === filters.booksCompany)
                ? filters.booksCompany
                : null;
        }),
        choose(id) {
            filters.setBooksCompany(id);
            router.replace({ query: { ...route.query, company: id } });
        },
    };
}

/**
 * Asks a resource again every few seconds while something it reports is still going, and stops with
 * the page. What is on screen stays there meanwhile.
 *
 * @param {{load: () => Promise<unknown>, state: import('vue').Ref<string>}} resource
 * @param {() => boolean} going
 */
export function useFollowing(resource, going) {
    let timer = null;
    const stop = () => clearTimeout(timer);

    watch([resource.state, going], () => {
        stop();
        if (resource.state.value === 'ready' && going()) timer = setTimeout(() => resource.load(), EVERY);
    }, { immediate: true });

    onBeforeUnmount(stop);
}

/**
 * The last time anybody looked back over a company's books, year by year, and where the next look
 * would begin: `{ run, formedOn }`, with no run where nobody has.
 *
 * A look back that was stopped is still the last one. What it settled before it stopped is known, and
 * the years it did not reach say so themselves.
 *
 * @param {() => number|null} companyId
 */
export function useHistoryRun(companyId) {
    const history = useEntityResource(async (entity, signal) => {
        const { data: runs, meta } = await api.runs(entity, { company_id: companyId(), span: 'history' }, signal);
        const run = runs.length === 0 ? null : (await api.run(entity, runs[0].id, signal)).data;

        return { run, formedOn: meta.formed_on, may: meta.may };
    }, companyId);

    useFollowing(history, () => history.data.value?.run?.state === 'open');

    return history;
}
