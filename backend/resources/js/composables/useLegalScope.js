/*
 * What a page of the Legal & Compliance Center is about: which legal entity, which filing period,
 * and an answer that follows both. `components/legal/README.md` shows how a page puts them
 * together.
 */
import { computed, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { filingPeriodFor, filingPeriods } from '../lib/filingPeriods.js';
import { useFilterStore } from '../stores/filters.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { useResource } from './useResource.js';

/**
 * The entity being read, kept from page to page.
 *
 * `?entity=7` in the address chooses it, so a link from a task or an alert opens on the entity it
 * was about. The address names a view and never a grant: `useNamedEntity` has brought the entity
 * into view before the page opens, or the page is not opened on another one.
 */
export function useLegalEntity() {
    const directory = useLegalEntityStore();
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();

    const named = Number(route.query.entity);
    if (Number.isInteger(named) && named > 0) filters.setEntity(named);

    directory.ensure();
    watch(() => filters.companies, () => directory.ensure());

    return {
        entity: computed(() => directory.entity),
        entityId: computed(() => directory.entity?.id ?? null),
        choose(id) {
            filters.setEntity(id);
            router.replace({ query: { ...route.query, entity: id } });
        },
    };
}

/** What a page calls each part of the center's view, and what the server calls it. */
const PARTS = { place: 'jurisdiction_id', activity: 'activity_code', day: 'as_of' };

/**
 * The country, the activity and the day the center is narrowed to, as the parameters of a request.
 *
 * A page names the ones its answer follows, here and in `LegalPage`'s `follows`, and sends no other:
 * a server asked for a country it does not narrow by would answer for every one of them.
 *
 * @param {Array<'place'|'activity'|'day'>} follows
 */
export function useLegalView(follows) {
    const filters = useFilterStore();
    const view = computed(() => {
        const chosen = filters.legalQuery;

        return Object.fromEntries(follows.map((part) => PARTS[part]).filter((name) => name in chosen).map((name) => [name, chosen[name]]));
    });

    return {
        view,
        /** Something is left out by it, so an empty page is not one that has nothing on record. */
        viewed: computed(() => Object.keys(view.value).length > 0),
        /** Back to every place, every activity and today, as far as this page follows them. */
        forget: () => filters.setLegalView({
            ...(follows.includes('place') ? { jurisdiction: null } : {}),
            ...(follows.includes('activity') ? { activity: null } : {}),
            ...(follows.includes('day') ? { asOf: null } : {}),
        }),
    };
}

/**
 * A link can name the place it is about: `?jurisdiction_id=12`, from a figure counted by country. It
 * becomes the center's place, and leaves the address, where it would outlast the next choice.
 */
export function useNamedPlace() {
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();

    watch(() => route.query.jurisdiction_id, (named) => {
        if (!/^[1-9]\d*$/.test(named ?? '')) return;

        filters.setLegalView({ jurisdiction: Number(named) });
        const { jurisdiction_id: _, ...query } = route.query;
        router.replace({ query, hash: route.hash });
    }, { immediate: true, flush: 'sync' });
}

/** The filing period being read: the same one on every page that takes one. */
export function useFilingPeriod() {
    const filters = useFilterStore();
    const periods = filingPeriods();

    return {
        periods,
        period: computed(() => filingPeriodFor(periods, filters.filingPeriod)),
        choose: (key) => filters.setFilingPeriod(key),
    };
}

/**
 * A `useResource` that asks again whenever the question changes.
 *
 * The old answer goes first: one company's figures must never stand under another one's name, even
 * for the moment the new ones take. `load()` on what comes back asks the same question again and
 * leaves the answer on screen meanwhile.
 *
 * @param {() => boolean} ready whether there is a question to ask yet
 * @param {(signal: AbortSignal) => Promise<object>} loader
 * @param {Array<() => unknown>} question what the answer depends on
 */
export function followed(ready, loader, question) {
    const resource = useResource(loader);

    watch(question, () => {
        resource.clear();
        if (ready()) resource.load();
    }, { immediate: true });

    return resource;
}

/**
 * Something about the chosen legal entity: `loader(entityId, signal)`.
 *
 * `also` returns whatever else the answer depends on — the period, a filter.
 */
export function useEntityResource(loader, also = () => null) {
    const { entityId } = useLegalEntity();

    return followed(
        () => entityId.value !== null,
        (signal) => loader(entityId.value, signal),
        [entityId, also],
    );
}

/** Something about the companies selected at the top of the page: `loader(signal)`. */
export function useCompanyResource(loader, also = () => null) {
    const filters = useFilterStore();

    return followed(() => true, loader, [() => filters.companies, also]);
}

/**
 * The record an address names: `/legal/documents/12`.
 *
 * Kept while the page is being left, because the address changes before the page is gone and that is
 * not a new record to ask for.
 */
export function useRecordId(param) {
    const route = useRoute();

    return computed((before) => route.params[param] ?? before);
}
