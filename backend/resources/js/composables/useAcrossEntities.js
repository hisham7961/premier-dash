/*
 * Something read over every legal entity the reader may see, narrowed by filters in the address.
 *
 * `useLegalList` answers for the one entity the center remembers. A calendar and an inbox are asked
 * about all of them first, so `?entity=7` is one filter here among others and chooses nothing for
 * the pages beside this one.
 */
import { computed, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useCompanyResource } from './useLegalScope.js';
import { useLegalEntityStore } from '../stores/legalEntities.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';

/**
 * @param {(params: object, signal: AbortSignal) => Promise<object>} loader
 * @param {string[]} names the filters this page understands, `entity` among them where it has it
 */
export function useAcrossEntities(loader, names) {
    const route = useRoute();
    const router = useRouter();
    const directory = useLegalEntityStore();
    const { t, locale } = useI18n();

    const here = route.path;

    // Following a link out of the page changes the address before the page is gone. That is not a
    // new question to ask of it.
    const asked = computed((before) => (route.path !== here && before
        ? before
        : Object.fromEntries(names.filter((name) => route.query[name]).map((name) => [name, String(route.query[name])]))));

    const resource = useCompanyResource((signal) => loader(asked.value, signal), () => JSON.stringify(asked.value));

    /** The last whole answer. What was on screen stays there while a filter brings another. */
    const answer = shallowRef(null);
    watch(resource.data, (value) => { if (value) answer.value = value; }, { immediate: true });

    directory.ensure();

    function address(changes) {
        const query = { ...asked.value, ...changes };

        return { path: here, query: Object.fromEntries(Object.entries(query).filter(([, value]) => value !== undefined && value !== null && value !== '')) };
    }

    return {
        resource,
        answer,
        filters: computed(() => Object.fromEntries(names.map((name) => [name, asked.value[name] ?? '']))),
        /** "Every entity", then each by name. One entity is no choice, so there is none to draw. */
        entities: computed(() => (directory.rows.length < 2 ? [] : [
            { value: '', label: t('legal.across.everyEntity') },
            ...directory.rows.map((row) => ({ value: String(row.id), label: row.display_name || inLocale(row, 'name', locale.value) })),
        ])),
        narrowed: computed(() => Object.keys(asked.value).length),
        address,
        set: (changes) => router.replace(address(changes)),
        clear: () => router.replace({ path: here, query: {} }),
    };
}
