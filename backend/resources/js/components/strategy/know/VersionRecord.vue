<script setup>
/* One version of the profile as it was made, and what it said otherwise than the one before it or another. */
import { computed, ref, useId, watch } from 'vue';
import DifferenceList from './DifferenceList.vue';
import OpenedRecord from './OpenedRecord.vue';
import SectionStatements from './SectionStatements.vue';
import Tile from '../../layout/Tile.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back']);
const { t, locale } = useI18n();
const ids = useId();
const word = (key, more) => t(`strategy.know.versions.${key}`, more);
const n = (value) => formatNumber(value, { locale: locale.value });

/** The one it is compared with, or null for the one before it. */
const against = ref(null);
watch(() => props.id, () => { against.value = null; });
const version = useStrategyResource((ask) => ask(`/profile/versions/${props.id}`, against.value ? { against: against.value } : {}), { also: () => [props.id, against.value] });
const others = computed(() => Array.from({ length: Math.min(props.id - 1, 50) }, (_, index) => ({ value: props.id - 1 - index, label: word('number', { n: n(props.id - 1 - index) }) })));
</script>

<template>
  <OpenedRecord v-slot="{ one }" :resource="version" :back="word('back')" @back="emit('back')">
    <Tile rank="lead" :title="isolateFigures(word('madeLine', { day: formatDateTime(one.made_at, locale), name: asWritten(one.made_by?.name ?? '') }))" :wide="12">
      <h3 class="name">{{ isolateFigures(word('number', { n: n(one.version) })) }}</h3>
      <p v-if="one.note" class="why"><bdi>{{ one.note }}</bdi></p>
    </Tile>
    <Tile v-if="one.against !== null" :title="word('against', { n: n(one.against) })" :wide="12">
      <template v-if="others.length > 1" #acts><UiField :label="word('compareWith')" :for-id="`${ids}-against`"><UiSelect :id="`${ids}-against`" :options="others" :model-value="against ?? id - 1" @update:model-value="against = Number($event)" /></UiField></template>
      <DifferenceList :changes="one.changes" :hidden="one.hidden" />
    </Tile>
    <SectionStatements :sections="one.sections" :withheld="one.withheld" :version="one.version" />
  </OpenedRecord>
</template>

<style scoped>
.name { margin: auto 0 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.why { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
</style>
