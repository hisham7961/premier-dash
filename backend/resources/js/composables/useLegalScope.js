/*
 * What a page of the Legal & Compliance Center is about: which legal entity, which filing period,
 * and an answer that follows both. `components/legal/README.md` shows how a page puts them
 * together.
 */
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { EVERY, followedOver } from '../lib/everyCompany.js';
import { registerOf } from '../lib/legalTrail.js';
import { filingPeriodFor, filingPeriods } from '../lib/filingPeriods.js';
import { useAuthStore } from '../stores/auth.js';
import { useFilterStore } from '../stores/filters.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { followed } from './useCompanyResource.js';

/** Loaded in the one way every page of the application loads. */
export { followed, useCompanyResource } from './useCompanyResource.js';

/** The address of a list as it opens. The third page of one company's letters is no page of another's. */
export const fromTheFirstPage = (query) => Object.fromEntries(Object.entries(query).filter(([name]) => !/(^|\.)page$/.test(name)));

/**
 * Choices whose address has not arrived yet. Until it has, the address names the entity just left, and a
 * part of the page that is drawn in the meantime would choose that one again.
 */
let onTheirWay = 0;

/** The page of a record that is open, by its address: one company's, and no other has it under its number. */
let openRecord = null;

/**
 * The entity being read, kept from page to page.
 *
 * `?entity=7` in the address chooses it, so a link from a task or an alert opens on the entity it
 * was about. The address names a view and never a grant: `useNamedEntity` has brought the entity
 * into view before the page opens, or the page is not opened on another one. `?entity=all` asks for
 * every one the reader may open (`useEveryEntity`).
 */
export function useLegalEntity() {
    const directory = useLegalEntityStore();
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();
    const here = route.path;

    const take = (named) => {
        if (named === EVERY) filters.setEveryEntity();
        if (/^[1-9]\d*$/.test(named ?? '')) filters.setEntity(Number(named));
    };

    // Following a link out of the page changes the address before the page is gone. The record it
    // leads to chooses its own company.
    watch(() => route.query.entity, (named) => { if (route.path === here && onTheirWay === 0) take(named); }, { immediate: true, flush: 'sync' });

    directory.ensure();
    watch(() => filters.companies, () => directory.ensure());

    return {
        entity: computed(() => directory.entity),
        entityId: computed(() => directory.entity?.id ?? null),
        /**
         * One of them by its number, or `all`. Another company's list starts again from its first page, and
         * whoever chooses another company beside a record comes to that company's list of such records.
         */
        choose(chosen) {
            const register = openRecord === route.path ? registerOf(router, route) : null;
            take(String(chosen));
            onTheirWay += 1;

            return router.replace(register
                ? { path: register.path, query: { ...register.query, entity: chosen } }
                : { query: { ...fromTheFirstPage(route.query), entity: chosen } }).finally(() => { onTheirWay -= 1; });
        },
    };
}

/**
 * Reading a list over every company the reader may open, in place of the one chosen.
 *
 * It is chosen where a company is and stays from page to page. A page that reads one company at a
 * time leaves the choice as it is, shows the company chosen before it, and says so. Several at once
 * are a permission of their own, and somebody from outside works for one entity at a time: neither
 * is asked for here, and the server refuses it whatever the address says.
 */
export function useEveryEntity() {
    const auth = useAuthStore();
    const directory = useLegalEntityStore();
    const filters = useFilterStore();
    const may = computed(() => !auth.isFromOutside && auth.can('reports.view_combined'));

    return {
        /** It was asked for, whether or not the reader may. */
        asked: computed(() => filters.everyEntity),
        may,
        /** There is more than one to read, so there is something to choose. */
        offered: computed(() => may.value && (filters.everyEntity || directory.mayOpen > 1)),
        every: computed(() => filters.everyEntity && may.value),
    };
}

/** What a page calls each part of the center's view, and what the server calls it. */
const PARTS = { place: 'jurisdiction_id', activity: 'activity_code', day: 'as_of', form: 'legal_form' };

/**
 * The country, the activity, the day and the legal form the center is narrowed to, as the parameters
 * of a request.
 *
 * A page names the ones its answer follows, here and in `LegalPage`'s `follows`, and sends no other:
 * a server asked for a country it does not narrow by would answer for every one of them. A legal form
 * chooses among companies, so a list of one company takes none.
 *
 * @param {Array<'place'|'activity'|'day'|'form'>} follows
 * @param {() => boolean} several whether the answer is about more than one company
 */
export function useLegalView(follows, several = () => true) {
    const filters = useFilterStore();
    const view = computed(() => {
        const chosen = filters.legalQuery;

        return Object.fromEntries(followedOver(follows, several()).map((part) => PARTS[part]).filter((name) => name in chosen).map((name) => [name, chosen[name]]));
    });

    return {
        view,
        /** Something is left out by it, so an empty page is not one that has nothing on record. */
        viewed: computed(() => Object.keys(view.value).length > 0),
        /** Back to every place, every activity, every form and today, as far as this page follows them. */
        forget: () => filters.setLegalView({
            ...(follows.includes('place') ? { jurisdiction: null } : {}),
            ...(follows.includes('activity') ? { activity: null } : {}),
            ...(follows.includes('day') ? { asOf: null } : {}),
            ...(follows.includes('form') ? { legalForm: null } : {}),
        }),
    };
}

/**
 * A link can name what it is about: the place and the activity, `?jurisdiction_id=12&activity_code=trading`
 * from a figure counted by them, and the filing period, `?period=2026-Q4` from an amount of that quarter.
 * Each becomes the center's own choice, and leaves the address, where it would outlast the next one.
 */
export function useNamedView() {
    const filters = useFilterStore();
    const route = useRoute();
    const router = useRouter();

    watch(() => [route.query.jurisdiction_id, route.query.activity_code, route.query.period], ([place, activity, period]) => {
        const view = {
            ...(/^[1-9]\d*$/.test(place ?? '') ? { jurisdiction: Number(place) } : {}),
            ...(/^[a-z0-9]/i.test(activity ?? '') ? { activity } : {}),
        };
        const isPeriod = /^\d{4}(-Q[1-4])?$/.test(period ?? '');
        if (Object.keys(view).length === 0 && !isPeriod) return;

        filters.setLegalView(view);
        if (isPeriod) filters.setFilingPeriod(period);
        const { jurisdiction_id: _place, activity_code: _activity, period: _period, ...query } = route.query;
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
 * Something about the chosen legal entity: `loader(entityId, signal)`.
 *
 * `also` returns whatever else the answer depends on — the period, a filter. On a page whose list can
 * be read over every company at once, `several` asks this over all of them with it, and the loader is
 * given `all` for a number; `alone` is what is read of one company only, and rests meanwhile.
 */
export function useEntityResource(loader, also = () => null, { several = false, alone = false } = {}) {
    const { entityId } = useLegalEntity();
    const { every } = useEveryEntity();
    const whose = computed(() => (every.value && (several || alone) ? (alone ? null : EVERY) : entityId.value));

    return followed(
        () => whose.value !== null,
        (signal) => loader(whose.value, signal),
        [whose, also],
    );
}

/**
 * Whose record is open: the number of the legal entity it was opened for.
 *
 * Where other companies are chosen at the top of the page and that one is no longer among them, the page
 * goes to the register the record is kept in, which shows the company then in view. The record itself is
 * never asked for under a company that does not have it.
 */
export function useRecordOwner() {
    const directory = useLegalEntityStore();
    const { entityId } = useLegalEntity();
    const route = useRoute();
    const router = useRouter();
    const here = route.path;
    const owner = ref(entityId.value);

    openRecord = here;
    watch([entityId, () => directory.state, () => route.query.entity], ([id, state, named]) => {
        if (route.path !== here || state !== 'ready' || onTheirWay > 0 || id === owner.value) return;
        // The first to be known, or the one the address has come to name.
        if (owner.value === null || String(id) === named) owner.value = id;
        else router.replace(registerOf(router, route));
    });

    return owner;
}

/** One record of the chosen legal entity: `loader(entityId, signal)`, `also` as in `useEntityResource`. */
export function useRecordResource(loader, also = () => null) {
    const owner = useRecordOwner();

    return followed(() => owner.value !== null, (signal) => loader(owner.value, signal), [owner, also]);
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
