<script setup>
/* The briefing of today, and how this reader wants to be told of the ones to come. */
import { computed } from 'vue';
import BriefingSettings from '../../../components/strategy/office/BriefingSettings.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TodaysBrief from '../../../components/strategy/office/TodaysBrief.vue';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const word = (key) => t(`strategy.office.briefing.${key}`);
const { filters, set } = useAddressFilters(['show']);
const show = computed(() => (filters.value.show === 'settings' ? 'settings' : 'today'));
const choices = computed(() => ['today', 'settings'].map((value) => ({ value, label: word(value) })));
</script>

<template>
  <StrategyPage :title="t('strategy.office.pages.briefing')" :subtitle="word('subtitle')">
    <template #actions><SegmentedTabs :model-value="show" :options="choices" :aria-label="word('views')" @update:model-value="set({ show: $event === 'today' ? null : $event })" /></template>
    <BriefingSettings v-if="show === 'settings'" />
    <TodaysBrief v-else />
  </StrategyPage>
</template>
