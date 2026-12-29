<script setup>
/*
 * What an area has to read, in one row over it. A page that is unusual for this kind of business stands apart under "more"
 * and can be opened like any other. What the page being read is asked and narrowed by stands at the end of the row (`end`).
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import PagesRow from '../frame/PagesRow.vue';
import { TAKEN_ALONG } from '../../lib/enterprise/filters.js';
import { sentenceOf } from '../../lib/strategy/words.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** As the server offers them. */
    views: { type: Array, required: true },
    /** The pages of their own that belong to the area as well: `{to, name}`. */
    besides: { type: Array, default: () => [] },
    /** The key of the one that is open, null where there is none. */
    open: { type: String, default: null },
});
const { t, locale } = useI18n();
const route = useRoute();
const usual = computed(() => props.views.filter(({ fits }) => fits !== false));
const unusual = computed(() => props.views.filter(({ fits }) => fits === false));

/** The days and the companies go along. What a page was narrowed to belongs to that page. */
const to = (view) => ({ path: route.path, query: { ...Object.fromEntries(Object.entries(route.query).filter(([name]) => ['entity', 'entities', ...TAKEN_ALONG].includes(name))), view: view.key } });

const pages = computed(() => [
    ...usual.value.map((view) => ({ key: view.key, to: to(view), label: sentenceOf(view.title, locale.value), current: view.key === props.open })),
    ...props.besides.map((page) => ({ to: page.to, label: page.name, current: false })),
    ...unusual.value.map((view) => ({ key: view.key, to: to(view), label: sentenceOf(view.title, locale.value), current: view.key === props.open, apart: t('enterprise.ground.contents.unusual') })),
]);
</script>

<template>
  <PagesRow look="tabs" :pages="pages" :label="t('enterprise.ground.contents.label')"><template v-if="$slots.end" #end><slot name="end" /></template></PagesRow>
</template>
