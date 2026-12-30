/*
 * Something read over every legal entity the reader may see, narrowed by filters in the address.
 *
 * `useLegalList` answers for the one entity the center remembers. A calendar and an inbox are asked
 * about all of them first, so `?entity=7` is one filter here among others and chooses nothing for
 * the pages beside this one. `?entity=all`, which the pages beside it write for every one of them, is
 * what they are asked about anyway.
 */
import { computed, shallowRef, watch } from 'vue';
import { useAddressFilters } from './useAddressFilters.js';
import { useCompanyResource, useLegalView } from './useLegalScope.js';
import { useFilterStore } from '../stores/filters.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { EVERY } from '../lib/everyCompany.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

/**
 * @param {(params: object, signal: AbortSignal) => Promise<object>} loader
 * @param {string[]} names the filters this page understands, `entity` among them where it has it
 * @param {Array<'place'|'activity'|'day'>} follows what the whole center is narrowed to that this page follows
 */
export function useAcrossEntities(loader, names, follows = []) {
    const directory = useLegalEntityStore();
    const { t, locale } = useI18n();
    const { asked: named, filters: written, address, set, clear } = useAddressFilters(names);
    const asked = computed(() => Object.fromEntries(Object.entries(named.value).filter(([name, value]) => name !== 'entity' || value !== EVERY)));
    const filters = computed(() => (written.value.entity === EVERY ? { ...written.value, entity: '' } : written.value));
    const { view, viewed, forget } = useLegalView(follows);

    const resource = useCompanyResource(
        (signal) => loader({ ...view.value, ...asked.value }, signal),
        () => JSON.stringify([view.value, asked.value]),
    );

    /** The last whole answer. What was on screen stays there while a filter brings another. */
    const answer = shallowRef(null);
    watch(resource.data, (value) => { if (value) answer.value = value; }, { immediate: true });
    const chosen = useFilterStore();
    watch(() => chosen.companies, () => { answer.value = null; }, { flush: 'sync' });

    directory.ensure();

    return {
        resource,
        answer,
        filters,
        /** "Every entity", then each by name. One entity is no choice, so there is none to draw. */
        entities: computed(() => (directory.rows.length < 2 ? [] : [
            { value: '', label: t('legal.across.everyEntity') },
            ...directory.rows.map((row) => ({ value: String(row.id), label: row.display_name || inLocale(row, 'name', locale.value) })),
        ])),
        narrowed: computed(() => Object.keys(asked.value).length + Object.keys(view.value).length),
        viewed,
        address,
        set,
        clear() {
            forget();

            return clear();
        },
    };
}
