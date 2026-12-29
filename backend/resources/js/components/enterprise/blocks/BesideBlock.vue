<script setup>
/* Two to five things beside each other, by the same questions. The better of them is told by a word, and only where the server says which. */
import { computed } from 'vue';
import CompareTable from '../../strategy/CompareTable.vue';
import ViewFigure from '../ViewFigure.vue';
import WhyMissing from '../WhyMissing.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { t, locale } = useI18n();
const things = computed(() => props.block.things.map((thing) => ({ key: thing.key, name: sentenceOf(thing.title, locale.value), to: thing.link })));
const lines = computed(() => props.block.questions.map((one) => ({ key: one.key, label: sentenceOf(one.title, locale.value), facts: one.values, better: one.better })));
const figures = computed(() => lines.value.flatMap(({ label, facts }) => things.value.map(({ key, name }) => ({ label: [label, name].join(t('enterprise.ground.apart')), metric: facts[key] ?? null })).filter(({ metric }) => metric)));
</script>

<template>
  <div class="beside">
    <CompareTable :things="things" :lines="lines" :caption="sentenceOf(block.title, locale)">
      <template v-for="one in lines" :key="one.key" #[`cell-${one.key}`]="{ fact, thing, line }">
        <span class="beside__value"><ViewFigure :metric="fact" /><span v-if="line.better === thing.key" class="beside__better">{{ t('enterprise.ground.better') }}</span></span>
      </template>
    </CompareTable>
    <WhyMissing :figures="figures" />
  </div>
</template>

<style scoped>
.beside { --box-inset: 0px; --box-ground: none; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.beside__value { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); }
.beside__better { font-size: var(--type-0); font-weight: var(--weight-name); color: var(--good); }
</style>
