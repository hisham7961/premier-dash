<script setup>
/* The start of the center: the control tower of the company in view, or those of several beside each other. */
import { computed } from 'vue';
import CompanyTower from '../../../components/strategy/office/CompanyTower.vue';
import GroupTower from '../../../components/strategy/office/GroupTower.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import { TOWER_DAYS } from '../../../lib/strategy/office.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyView } from '../../../composables/useStrategyView.js';

const { t } = useI18n();
const word = (key) => t(`strategy.office.tower.${key}`);
const { scope } = useStrategyView();
const { filters, set } = useAddressFilters(['over']);
const days = computed(() => (TOWER_DAYS.includes(Number(filters.value.over)) ? Number(filters.value.over) : 30));
const choices = computed(() => TOWER_DAYS.map((value) => ({ value, label: word(`lastDays.${value}`) })));
</script>

<template>
  <StrategyPage :title="t('strategy.office.pages.tower')" :subtitle="scope?.kind === 'group' ? word('subtitle') : null">
    <template v-if="scope?.kind === 'group'" #actions><SegmentedTabs :model-value="days" :options="choices" :aria-label="word('days')" @update:model-value="set({ over: $event === 30 ? null : $event })" /></template>
    <GroupTower v-if="scope?.kind === 'group'" :days="days" />
    <CompanyTower v-else :days="days"><template #days><SegmentedTabs :model-value="days" :options="choices" :aria-label="word('days')" @update:model-value="set({ over: $event === 30 ? null : $event })" /></template></CompanyTower>
  </StrategyPage>
</template>
