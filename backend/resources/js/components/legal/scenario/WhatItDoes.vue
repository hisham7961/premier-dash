<script setup>
/*
 * What the scenario does to sales, to profit and to what is left after tax: for the company it is
 * about, and for the companies seen together.
 *
 * What nobody has stated is a list of its own, beside the way back to the question that asks for it.
 * A table that waits for some of it says so once.
 */
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { computed } from 'vue';
import { whatItDoes } from '../../../lib/scenarioTables.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    reader: { type: Object, required: true },
    mayChange: { type: Boolean, default: false },
});
defineEmits(['change']);

const { t } = useI18n();
const does = computed(() => whatItDoes(props.answer, props.reader));
</script>

<template>
  <PageSection v-for="table in does.tables" :key="table.key" :title="table.title"><FigureTable :table="table" /></PageSection>
  <PageSection v-if="does.unknown.length > 0" :title="t('legal.scenario.effect.unknown')" :subtitle="t('legal.scenario.effect.unknownNote')">
    <template v-if="mayChange" #actions>
      <UiButton size="sm" @click="$emit('change')">{{ t('legal.scenario.form.change') }}</UiButton>
    </template>
    <RowList :rows="does.unknown" />
  </PageSection>
  <ListNotes :notes="does.notes" />
</template>
