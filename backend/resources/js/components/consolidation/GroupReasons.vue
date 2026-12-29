<script setup>
/*
 * Why a figure or a whole report cannot be there yet, one reason a line, each with the page where it
 * is settled where this reader can open that page. A page that settles several of them is named once, over them.
 */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { said } from '../../lib/consolidation.js';
import { useSettling } from '../../composables/useSettling.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `[{ code, en, ar }]` */
    reasons: { type: Array, required: true },
});

const { locale } = useI18n();
const { pageOf, eachOnce } = useSettling();

const groups = computed(() => {
    const by = new Map();
    for (const reason of eachOnce(props.reasons)) {
        const page = pageOf(reason);
        const key = page?.key ?? '';
        if (!by.has(key)) by.set(key, { key, page, words: [] });
        by.get(key).words.push(said(reason, locale.value));
    }

    return [...by.values()];
});
</script>

<template>
  <div class="reasons">
    <section v-for="group in groups" :key="group.key" class="reasons__of">
      <ul><li v-for="(words, at) in group.words" :key="at">{{ isolateFigures(words) }}</li></ul>
      <router-link v-if="group.page" :to="group.page.to" class="reasons__page">{{ group.page.label }}</router-link>
    </section>
  </div>
</template>

<style scoped>
.reasons { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-4) var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.reasons__of { display: grid; align-content: start; justify-items: start; gap: var(--space-2); }
.reasons ul { display: grid; gap: var(--space-2); max-inline-size: 68ch; margin: 0; padding: 0; list-style: none; }
.reasons li { padding-inline-start: var(--space-4); border-inline-start: 3px solid var(--hue-line, var(--amber-hue)); }
.reasons__page { display: inline-flex; align-items: center; min-block-size: 36px; padding-inline: var(--space-4); border-radius: var(--corner-pill); background: var(--control); color: inherit; font-weight: var(--weight-word); text-decoration: none; }
.reasons__page:hover { text-decoration: underline; }
</style>
