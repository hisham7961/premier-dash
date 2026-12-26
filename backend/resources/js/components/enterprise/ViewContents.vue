<script setup>
/*
 * What an area has to read, as a short table of contents: beside the page where there is room, above it on a phone. A
 * page that is unusual for this kind of business stands last and can be opened like any other.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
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

/* On a phone the list is wider than the screen, and the page one reads has to be the one in sight. */
const list = ref(null);
watch(() => props.open, async () => {
    await nextTick();
    list.value?.querySelector?.('[aria-current]')?.scrollIntoView?.({ block: 'nearest', inline: 'center' });
}, { immediate: true });
</script>

<template>
  <nav ref="list" class="contents" :aria-label="t('enterprise.ground.contents.label')">
    <template v-for="(some, nth) in [usual, unusual]" :key="nth">
      <p v-if="nth === 1 && some.length > 0" class="contents__apart">{{ t('enterprise.ground.contents.unusual') }}</p>
      <ul v-if="some.length > 0 || (nth === 0 && besides.length > 0)">
        <li v-for="view in some" :key="view.key">
          <RouterLink :to="to(view)" :aria-current="view.key === open ? 'page' : undefined">{{ sentenceOf(view.title, locale) }}</RouterLink>
        </li>
        <template v-if="nth === 0"><li v-for="page in besides" :key="page.to"><RouterLink :to="page.to">{{ page.name }}</RouterLink></li></template>
      </ul>
    </template>
  </nav>
</template>

<style scoped>
.contents { display: flex; align-items: center; gap: 6px; overflow-x: auto; scrollbar-width: thin; padding-block: 4px; }
.contents ul { display: flex; gap: 6px; margin: 0; padding: 0; list-style: none; }
.contents a { display: inline-flex; align-items: center; min-height: 40px; padding: 0 12px; border-radius: 8px; color: var(--text-muted); font-size: 14px; text-decoration: none; white-space: nowrap; }
.contents a:hover { color: var(--text); background: var(--surface-sunken); }
.contents a[aria-current] { color: var(--brand-ink); background: var(--surface-sunken); font-weight: 600; }
.contents__apart { flex: none; margin: 0; padding-inline: 8px; font-size: 12.5px; color: var(--text-muted); }

@media (min-width: 768px) {
  .contents, .contents ul { flex-wrap: wrap; }
  .contents { overflow: visible; }
}

/* Beside the page only where the menu, the areas and the page still have their room. */
@media (min-width: 1680px) {
  .contents { display: block; position: sticky; inset-block-start: 16px; overflow: visible; }
  .contents ul { flex-flow: column nowrap; gap: 2px; }
  .contents a { width: 100%; padding-block: 8px; white-space: normal; line-height: 1.4; }
  .contents__apart { padding: 14px 12px 4px; }
}
</style>
