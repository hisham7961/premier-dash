<script setup>
/*
 * What is on record about a related party besides the declaration: each fact with its days and its source, and the act for another.
 */
import DatedRecords from '../DatedRecords.vue';
import Paper from '../Paper.vue';
import UiButton from '../../UiButton.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    party: { type: Object, required: true },
    /** The facts as they are said on the page. */
    facts: { type: Array, required: true },
    acts: { type: Object, required: true },
    mayWrite: { type: Boolean, default: false },
});
const { t } = useI18n();
</script>

<template>
  <Paper :title="t('legal.crossBorder.party.facts')" :subtitle="t('legal.crossBorder.party.factsNote')">
    <template v-if="mayWrite" #actions><UiButton size="sm" variant="ghost" @click="acts.learn(party)">{{ t('legal.crossBorder.party.addFact') }}</UiButton></template>
    <DatedRecords v-if="facts.length > 0" :records="facts" :may-write="mayWrite" @confirm="(fact) => acts.confirmFact(party, fact)" @end="(fact) => acts.endFact(party, fact)" />
    <p v-else class="quiet">{{ t('legal.crossBorder.party.noFacts') }}</p>
  </Paper>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
