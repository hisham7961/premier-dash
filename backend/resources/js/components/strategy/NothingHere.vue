<script setup>
/*
 * What a list of the center says while no row is drawn. Three different things: its own opening hides
 * what there is, something that was chosen fits nothing, or there is nothing yet. The first two lead on.
 */
import { computed } from 'vue';
import HiddenByOpening from '../legal/HiddenByOpening.vue';
import NothingYet from '../legal/NothingYet.vue';
import UiButton from '../UiButton.vue';
import { useI18n } from '../../i18n/index.js';
import { useStrategyView } from '../../composables/useStrategyView.js';

const props = defineProps({
    /** What `useStrategyList` gave. */
    list: { type: Object, required: true },
    /** Said where there is nothing yet. What fills it stands in the slot. */
    none: { type: String, required: true },
    /** Said where what is chosen fits nothing. */
    noneSo: { type: String, default: null },
    /** What the list opens with, as its own filter calls it. Null for one that opens whole. */
    opensWith: { type: String, default: null },
});

const { t } = useI18n();
const { isNarrowed: isFramed } = useStrategyView();
const isNarrowed = computed(() => props.list.isNarrowed.value || isFramed.value);
</script>

<template>
  <HiddenByOpening v-if="list.hidden.value > 0" :list="list" :opens-with="opensWith" />
  <NothingYet v-else :text="isNarrowed ? noneSo ?? t('strategy.parts.region.narrowed') : none">
    <UiButton v-if="list.isNarrowed.value" size="sm" @click="list.clear()">{{ t('strategy.parts.chart.showAll') }}</UiButton>
    <slot v-else-if="!isNarrowed" />
  </NothingYet>
</template>
