<script setup>
/* The figures of a term, each field beside its name. One that is not in the words of the contract carries its mark, so that it is looked for there. */
import { computed } from 'vue';
import UiIcon from '../../UiIcon.vue';
import { useTermSays } from '../../../lib/enterprise/termSays.js';

const props = defineProps({
    term: { type: Object, required: true },
    /** The fields of its kind as the server names them. */
    fields: { type: Array, required: true },
});
const { word, linesOf } = useTermSays();
const unsaid = computed(() => new Set((props.term.not_in_passage ?? []).map(String)));
const lines = computed(() => linesOf(props.term, props.fields).map((line) => ({ ...line, isUnsaid: line.raw.some((one) => unsaid.value.has(one)) })));
</script>

<template>
  <dl class="numbers">
    <div v-for="line in lines" :key="line.key" :class="{ 'is-unsaid': line.isUnsaid }"><dt>{{ line.title }}<span v-if="line.isUnsaid" class="numbers__mark" :title="word('notThere')"><UiIcon name="alert" :size="14" /><span class="sr-only">{{ word('notThere') }}</span></span></dt><dd v-for="(words, at) in line.said" :key="at"><bdi>{{ words }}</bdi></dd></div>
  </dl>
</template>

<style scoped>
.numbers { display: grid; gap: var(--space-2); margin: 0; }
.numbers > div { display: grid; grid-template-columns: minmax(8rem, 2fr) 3fr; gap: var(--space-1) var(--space-4); padding-block-end: var(--space-2); border-block-end: 1px solid var(--border); }
.numbers > div:last-child { border: 0; padding: 0; }
.numbers__mark { display: inline-flex; margin-inline-start: var(--space-2); color: var(--amber-ink); vertical-align: middle; }
dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
dd { grid-column: 2; margin: 0; font-size: var(--type-2); font-weight: var(--weight-word); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
@media (max-width: 480px) { .numbers > div { grid-template-columns: 1fr; } dd { grid-column: 1; } }
</style>
