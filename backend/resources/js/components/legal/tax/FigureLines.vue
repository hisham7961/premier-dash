<script setup>
/*
 * A few figures of one thing under one another, each beside its name: the first the largest, or with `total` the last, under the one
 * hairline a sum has. Why one is missing and what an estimate rests on is said once beneath.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ key, label, metric, kind? }` */
    figures: { type: Array, required: true },
    total: Boolean,
    basis: Boolean,
});

const { t, locale } = useI18n();
const notes = computed(() => figureNotes(props.figures, { t, locale: locale.value, basis: props.basis }).map(({ text, labels, all }) => (all ? text : `${formatList(labels, locale.value)}: ${text}`)));
</script>

<template>
  <div class="lines" :class="{ 'lines--total': total }">
    <dl>
      <div v-for="one in figures" :key="one.key"><dt>{{ one.label }}</dt><dd><FigureText :metric="one.metric" :kind="one.kind ?? 'money'" /></dd></div>
    </dl>
    <NoteLine v-if="notes.length > 0" marked :notes="notes" />
  </div>
</template>

<style scoped>
.lines { display: grid; gap: var(--space-3); min-width: 0; }
.lines dl { display: grid; gap: var(--space-2); margin: 0; font-size: var(--type-1); }
.lines dl > div { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 0 var(--space-4); }
.lines dt { color: var(--text-2); }
.lines dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.lines:not(.lines--total) dl > div:first-child dd, .lines--total dl > div:last-child dd { font-size: var(--type-4); font-weight: var(--weight-figure); }
.lines--total dl > div:last-child:not(:first-child) { padding-block-start: var(--space-2); border-block-start: 1px solid var(--edge); }
</style>
