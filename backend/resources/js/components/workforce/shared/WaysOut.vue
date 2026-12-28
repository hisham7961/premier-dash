<script setup>
/* What is missing, each by its name, and the way to where it is given for whoever may open that page. What is told in full above brings its way only. */
import { computed } from 'vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';

const props = defineProps({
    /** `[{ key, text, text_ar, open, open_ar, to }]` */
    ways: { type: Array, default: () => [] },
});

const { locale } = useI18n();
const opens = useOpenable();
/** Several rights are given on one page: the way there is offered once, behind the last of them. */
const lines = computed(() => {
    const all = (props.ways ?? []).map((one) => ({ key: one.key, says: inLocale(one, 'text', locale.value), open: inLocale(one, 'open', locale.value), to: one.to === null ? null : opens(one.to) }));

    return all.map((one, at) => ({ ...one, to: all.slice(at + 1).some(({ to }) => to !== null && to === one.to) ? null : one.to })).filter(({ says, to }) => says || to);
});
</script>

<template>
  <ul v-if="lines.length > 0" class="ways">
    <li v-for="one in lines" :key="`${one.key} ${one.says}`">
      <template v-if="one.says">{{ isolateFigures(one.says) }}{{ ' ' }}</template>
      <router-link v-if="one.to" class="ways__there" :to="one.to">{{ one.open }}</router-link>
    </li>
  </ul>
</template>

<style scoped>
.ways { display: grid; gap: var(--space-1); max-width: 70ch; margin: 0; padding: 0; list-style: none; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.ways__there { display: inline-flex; align-items: center; min-height: 32px; color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
