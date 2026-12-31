<script setup>
/*
 * By what each kind of bill is divided over the articles: a thread from the bill to its measure, whole where a rule holds, thin where the
 * bill says it itself, broken where a rule waits for a yes. In a hand the measures lead and the bills stand under them.
 */
import { computed } from 'vue';
import Threads from '../../marks/Threads.vue';
import { ITSELF, SHARE } from '../../../lib/enterprise/supplyRules.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({ bills: { type: Array, required: true }, drivers: { type: Array, required: true } });
const chosen = defineModel({ type: String, default: null });
const { t, locale } = useI18n();
const isHand = useNarrow('row');
const word = (key, values) => t(`enterprise.supply.${key}`, values);
const say = (title) => sentenceOf(title, locale.value);
const ends = computed(() => [{ key: ITSELF, name: word('itself') }, ...props.drivers.filter(({ value }) => value !== SHARE).map(({ value, title }) => ({ key: value, name: say(title) }))]);
const nameOf = (key) => ends.value.find((end) => end.key === key)?.name;
const rows = computed(() => props.bills.map(({ value, title, rule, asked }) => {
    const now = rule?.by?.value ?? ITSELF;

    return {
        key: value, name: say(title), now,
        ends: [{ key: now, look: rule ? 'firm' : 'usual' }, ...(asked && asked.by.value !== now ? [{ key: asked.by.value, look: 'open' }] : [])],
        says: [nameOf(now), asked ? word('askedBy', { what: say(asked.by.title) }) : null].filter(Boolean).join('. '),
    };
}));
const groups = computed(() => ends.value.map((end) => ({ ...end, rows: rows.value.filter(({ now }) => now === end.key) })).filter((end) => end.rows.length > 0));
</script>

<template>
  <dl v-if="isHand" class="by">
    <div v-for="end in groups" :key="end.key">
      <dt :class="{ 'by__itself': end.key === ITSELF }">{{ end.name }}</dt>
      <dd><button v-for="row in end.rows" :key="row.key" type="button" :aria-pressed="row.key === chosen" @click="chosen = row.key === chosen ? null : row.key">{{ row.name }}</button></dd>
    </div>
  </dl>
  <Threads v-else v-model="chosen" :rows="rows" :ends="ends" :label="word('bills')" />
</template>

<style scoped>
.by { display: grid; gap: var(--space-4); margin: 0; }
.by dt { font-size: var(--type-3); font-weight: var(--weight-name); }
.by .by__itself { font-size: var(--type-2); font-weight: 400; color: var(--text-2); }
.by dd { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: var(--space-2) 0 0; }
.by button { min-block-size: 44px; padding: 0 var(--space-4); font: inherit; font-size: var(--type-1); color: inherit; background: var(--up); border: 0; border-radius: var(--corner-pill); cursor: pointer; }
.by button[aria-pressed='true'] { background: var(--signal); color: var(--on-signal); font-weight: var(--weight-name); }
</style>
