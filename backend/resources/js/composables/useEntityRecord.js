/*
 * One company's record, for every part of a page about it: what is on record, what may be done to
 * it, and one place that says "something was written" so that all of them ask again.
 *
 * The company is the one in the address. It is never the one the reader last chose, because what is
 * typed here is written to it.
 */
import { computed, inject, provide, ref, watch } from 'vue';
import { entityRecord as api, legal, legalWork } from '../api/endpoints.js';
import { formatDate } from '../lib/format.js';
import { inLanguage, today } from '../lib/legalRisk.js';
import { BOOKS_RIGHTS } from '../lib/ownBooks.js';
import { useAuthStore } from '../stores/auth.js';
import { useI18n } from '../i18n/index.js';
import { need, useLegalCatalogue } from '../stores/legalCatalogue.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { useDialog } from './useDialog.js';
import { useFilterStore } from '../stores/filters.js';
import { useResource } from './useResource.js';

const KEY = Symbol('entity record');

/** @param {import('vue').Ref<number|null>} entityId the company the page is about */
export function provideEntityRecord(entityId) {
    const auth = useAuthStore();
    const catalogue = useLegalCatalogue();
    const directory = useLegalEntityStore();
    const filters = useFilterStore();
    const { t, tn, locale } = useI18n();

    const facts = useResource((signal) => api.facts(entityId.value, { history: 1 }, signal));
    const decisions = useResource((signal) => legal.governanceActs(entityId.value, { record_state: 'recorded' }, signal));
    const people = useResource((signal) => legalWork.holders({ kind: 'lifecycle_stage', entity: entityId.value }, signal));
    const version = ref(0);

    const may = {
        write: auth.can('legal.manage_entities'),
        /** To say that an authority acted, or that it did not after all. */
        attest: auth.can('legal.approve_actions'),
        /** The number a tax authority gave it, and its registrations for a tax. */
        taxNumber: auth.can('tax.manage_registrations'),
        parties: auth.can('legal.view_sensitive_parties'),
        money: auth.can('finance.view'),
        /** Anything at all in the books it keeps here. No engagement opens that to somebody from outside. */
        get entries() { return !auth.isFromOutside && ['finance.view', ...BOOKS_RIGHTS].some((one) => auth.canAt(one, entityId.value)); },
        /** To say who does what in them. The server says of whom and of what. */
        givesBooks: auth.can('admin.manage_users') && !auth.isFromOutside,
        papers: auth.can('legal.manage_documents'),
    };

    directory.ensure();
    watch(() => filters.companies, () => directory.ensure());
    catalogue.ensureKinds();

    watch(entityId, () => {
        [facts, decisions, people].forEach((resource) => resource.clear());
        // A page that offers a choice of companies has none until the list is here.
        if (entityId.value === null) return;
        facts.load();
    }, { immediate: true });

    /** What the forms offer. It is asked for when the first of them opens, and not with the page. */
    const ready = () => Promise.all([catalogue.needRecords(), need(decisions), need(people)]);

    const words = computed(() => ({ t, tn, locale: locale.value, today: today() }));

    /**
     * The facts together with the words they are drawn in, as a `ResourceState` takes them. Until
     * both are here nothing may say that there are none of a kind.
     */
    const held = {
        data: computed(() => (catalogue.kindsState === 'ready' ? facts.data.value : null)),
        state: computed(() => [facts.state.value, catalogue.kindsState].find((state) => ['error', 'forbidden', 'off', 'offline'].includes(state))
            ?? (facts.state.value === 'ready' && catalogue.kindsState === 'ready' ? 'ready' : 'loading')),
        error: facts.error,
        load: () => Promise.all([catalogue.ensureKinds(), facts.load()]),
    };

    /** Something about this company was written, so everything on the page about it is asked again. */
    function changed() {
        version.value += 1;
        facts.load();
        decisions.clear();
        directory.load();
    }

    /** The company's own row, or null while the list is on its way and where it is out of reach. */
    const company = computed(() => {
        const row = directory.rows.find(({ id }) => id === entityId.value);

        return row ? { ...row, jurisdiction_id: row.jurisdiction?.id ?? null } : null;
    });

    const record = {
        entityId, company, facts, held, may, version, words, catalogue, changed, ready,

        /** The one form this page has open. The page draws it, and every part of the page asks for it. */
        dialog: useDialog(changed),

        people: computed(() => people.data.value?.data ?? []),

        /** A paper in this company's own archive, found by its title. */
        paper: (more = {}) => ({
            key: 'evidence_document_id', type: 'pick', label: t('legal.record.paper'), hint: t('legal.record.paperHint'),
            search: async (typed) => (await api.papers(entityId.value, { q: typed })).data
                .filter((paper) => !paper.withheld && !paper.masked)
                .map((paper) => ({
                    value: paper.id, label: inLanguage(locale.value, paper.title, paper.title_ar) ?? '',
                    note: paper.issued_on ? formatDate(paper.issued_on, locale.value) : null,
                }))
                .filter(({ label }) => label.toLowerCase().includes(typed.toLowerCase())).slice(0, 20),
            ...more,
        }),

        /** The recorded decisions a change can have come of, or no field where there is none. */
        decision: (fits, more = {}) => {
            const rows = (decisions.data.value?.data ?? []).filter((act) => !act.masked && fits(act));

            return rows.length === 0 ? [] : [{
                key: 'caused_by_act_id', type: 'choice', label: t('legal.record.decision'), wide: true,
                options: rows.map((act) => ({
                    value: String(act.id),
                    label: [inLanguage(locale.value, act.title, act.title_ar), act.decided_on ? formatDate(act.decided_on, locale.value) : null].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
                })),
                ...more,
            }];
        },
    };

    provide(KEY, record);

    return record;
}

export const useEntityRecord = () => inject(KEY);

/**
 * Something about this company: `loader(entityId, signal)`, asked again after every change to its record.
 *
 * @param {() => unknown} also whatever else the answer depends on
 * @param {object} [given] the record, for the page that provides it
 */
export function useAbout(loader, also = () => null, given = null) {
    const { entityId, version } = given ?? useEntityRecord();
    const resource = useResource((signal) => loader(entityId.value, signal));

    watch([entityId, also], () => {
        resource.clear();
        if (entityId.value !== null) resource.load();
    }, { immediate: true });
    watch(version, () => resource.load());

    return resource;
}
