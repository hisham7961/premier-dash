/*
 * Whose books the audit pages are reading, and a run over them that is still going.
 *
 * A legal entity may answer for several companies, and each keeps its own books. One is read at a
 * time, and the pages of the audit agree on which.
 */
import { computed, onBeforeUnmount, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { audit as api } from '../api/endpoints.js';
import { booksOfCompany } from '../lib/legalEntities.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { useEntityResource, useLegalEntity } from './useLegalScope.js';

/** How often a run under way is asked how far it has got. */
const EVERY = 4000;

/** How often a paper is, that waits its turn to be read or for the malware scan. */
export const WHILE_A_FILE_WAITS = 15000;

/**
 * The legal entity and the books an address of the audit names, `?entity=2&company=12`, chosen before
 * anything is asked. An alert, a task or a link somebody was sent opens on what it is about, whatever
 * the reader had open.
 */
export function useNamedBooks() {
    const directory = useLegalEntityStore();
    const filters = useFilterStore();
    const { query } = useRoute();
    const named = Number(query.company);

    if (Number.isInteger(named) && named > 0) {
        filters.setBooksCompany(named);
        // A link about a company alone opens on the entity that company keeps the books of.
        if (query.entity === undefined) filters.setEntity(booksOfCompany(directory.rows, named)?.id ?? filters.entity);
    }

    return useLegalEntity();
}

/** Which of the entity's books are being read. */
export function useBooksOf() {
    const auth = useAuthStore();
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();
    const { entity, entityId } = useNamedBooks();

    const open = computed(() => (entity.value?.company_links ?? [])
        .filter((link) => link.link_state === 'verified' && auth.companies.some(({ id }) => id === link.company_id))
        .map((link) => link.company_id));

    // A choice made under another entity is not one this entity answers for.
    const chosen = computed(() => (open.value.includes(filters.booksCompany) ? filters.booksCompany : null));

    return {
        entityId,
        /** Null leaves it to the server, which answers for the entity's first. */
        companyId: chosen,
        /** What a link to another page of the audit carries, to open there on these books for anybody. */
        address: computed(() => ({ entity: entityId.value ?? undefined, company: chosen.value ?? open.value[0] })),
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
 * @param {number} every  milliseconds between two answers
 */
export function useFollowing(resource, going, every = EVERY) {
    let timer = null;
    const stop = () => clearTimeout(timer);

    watch([resource.state, going], () => {
        stop();
        if (resource.state.value === 'ready' && going()) timer = setTimeout(() => resource.load(), every);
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
