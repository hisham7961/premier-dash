<script setup>
/* Each figure as it is and as it would be. Those that stay the same are left out, and those the reader may not see are counted. */
import { computed } from 'vue';
import CompareTable from '../../strategy/CompareTable.vue';
import ViewFigure from '../ViewFigure.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ compared: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key) => t(`enterprise.trust.${key}`);
const things = computed(() => ['before', 'after'].map((key) => ({ key, name: word(key) })));
const other = computed(() => props.compared.rows.filter(({ is_other: isOther }) => isOther)
    .map(({ figure, name, before, after }) => ({ key: figure, label: name[locale.value] ?? name.en, facts: { before, after } })));
</script>

<template>
  <p v-if="other.length === 0" class="quiet">{{ word('noOther') }}</p>
  <CompareTable v-else :things="things" :lines="other" :caption="word('wouldChange')">
    <template v-for="one in other" :key="one.key" #[`cell-${one.key}`]="{ fact }"><ViewFigure :metric="fact" /></template>
  </CompareTable>
  <p v-if="compared.left_out > 0" class="quiet">{{ tn('enterprise.trust.leftOut', compared.left_out) }}</p>
</template>

<style scoped>
.quiet { margin: var(--space-2) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
