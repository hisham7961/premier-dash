<script setup>
/*
 * Every process of the company and what was written about it: how it is agreed, how many targets it has and how many thoughts are open. Those
 * nobody wrote anything about are names in one line. Each is a press that opens it over the page.
 */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { useProcessWords } from '../../../lib/enterprise/processes.js';

const props = defineProps({
    processes: { type: Array, required: true },
    targets: { type: Array, required: true },
    thoughts: { type: Array, required: true },
    /** Whether the thoughts have come: without them nobody can say that nothing was written. */
    isKnown: { type: Boolean, default: true },
    /** The one that stands over it. */
    chosen: { type: String, default: null },
});
defineEmits(['open']);
const { tn, word, say, day, locale } = useProcessWords();
const told = computed(() => props.processes.map((one) => {
    const targets = props.targets.filter(({ process, state }) => process === one.key && ['approved', 'proposed'].includes(state)).length;
    const thoughts = props.thoughts.filter(({ process, state }) => process.key === one.key && state === 'open').length;
    const says = [
        one.stands ? word('agreedSince', { day: day(one.stands.approved_at) }) : null, one.waits ? word('changeWaits') : null,
        targets > 0 ? tn('enterprise.ops.targetsOf', targets) : null, thoughts > 0 ? tn('enterprise.ops.thoughtsOf', thoughts) : null,
    ].filter(Boolean).map((its, n) => (n > 0 ? amidLine(its) : its));

    return { key: one.key, name: say(one.name), says };
}));
const written = computed(() => told.value.filter(({ says }) => says.length > 0).map((one) => ({ ...one, marked: one.key === props.chosen, about: [inOneLine(one.says, locale.value)] })));
const unwritten = computed(() => told.value.filter(({ says }) => says.length === 0));
</script>

<template>
  <Tile :title="word('every')" :wide="12">
    <RowList v-if="written.length > 0" :rows="written" bare>
      <template #acts="{ row }"><UiButton v-if="row.key !== chosen" size="sm" variant="secondary" :aria-label="word('openIt', { name: row.name })" @click="$emit('open', row.key)">{{ word('open') }}</UiButton></template>
    </RowList>
    <template v-if="unwritten.length > 0">
      <p v-if="isKnown" class="none">{{ word('unwrittenOnes') }}</p>
      <ul>
        <li v-for="one in unwritten" :key="one.key"><UiButton size="sm" variant="secondary" :aria-current="one.key === chosen ? 'true' : null" :class="{ 'is-open': one.key === chosen }" @click="$emit('open', one.key)">{{ one.name }}</UiButton></li>
      </ul>
    </template>
  </Tile>
</template>

<style scoped>
.none { margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
ul { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; }
.is-open { outline: 2px solid var(--text); outline-offset: -2px; }
</style>
