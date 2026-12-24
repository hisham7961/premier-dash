/*
 * What the pages about the company itself share: the names of every code, what this reader may do here,
 * and the record an address opens.
 */
import { computed, inject, provide } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { factWords } from '../lib/strategy/know.js';
import { inLocale } from '../lib/bilingual.js';
import { useI18n } from '../i18n/index.js';
import { useStrategyResource } from './useStrategyView.js';

const KNOW = Symbol('know');

/** Called once by a page, which draws what needs it inside `<ResourceState :resource="know.choices">`. */
export function provideKnow() {
    const { t, locale } = useI18n();
    const choices = useStrategyResource((ask) => ask('/profile/choices'));
    const lists = computed(() => choices.data.value?.data ?? {});

    /** The name of a code in one of the lists of the server, or null where it has none. */
    const nameOf = (list, code) => inLocale(lists.value[list]?.find(({ value }) => value === code), 'name', locale.value);
    const know = {
        choices,
        nameOf,
        may: computed(() => lists.value.may ?? { profile: false, assets: false }),
        optionsOf: (list) => (lists.value[list] ?? []).map((one) => ({ value: one.value, label: inLocale(one, 'name', locale.value) })),
        /** A statement in words: `{ title, text, notes }`. */
        wordsOf: (statement) => factWords(statement, { t, locale: locale.value, nameOf }),
    };
    provide(KNOW, know);

    return know;
}

export const useKnow = () => inject(KNOW);

/** The record that stands in the address of its list: `/strategy/assets?asset=4`. */
export function useOpened(name, goesWith = []) {
    const route = useRoute();
    const router = useRouter();
    const here = route.path;
    const id = computed((before) => {
        if (route.path !== here) return before ?? null;

        return /^\d+$/.test(route.query[name] ?? '') ? Number(route.query[name]) : null;
    });
    const at = (value) => ({ path: here, query: { ...route.query, ...Object.fromEntries(goesWith.map((one) => [one, undefined])), [name]: value === null ? undefined : String(value) } });

    return { id, at, open: (value) => router.push(at(value)), close: () => router.push(at(null)) };
}
