<script setup>
/* The latest results of an employee. Each opens on its own page, where it says what it rests on. */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import OneLine from '../shared/OneLine.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** What was asked already, where the page asked for it. */
    resource: { type: Object, default: null },
});

const FEW = 5;
const { t, locale } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const who = `d${props.one.id}`;
const read = props.resource ?? useWorkforceResource((ask) => ask('/results', { who, per_page: FEW }));
const rows = computed(() => read.data.value?.data ?? []);
const total = computed(() => read.data.value?.meta?.total ?? 0);
</script>

<template>
  <WorkforceRegion :title="word('results')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('resultsNone')">
    <LineRows :label="word('results')">
      <OneLine v-for="made in rows" :key="made.id" :name="made.is_closed_to_you ? word('closedWork') : made.title" :to="made.is_closed_to_you ? null : made.to">
        <template #under><bdi v-if="inLocale(made.first_line, 'text', locale)" class="says">{{ inLocale(made.first_line, 'text', locale) }}</bdi><time :datetime="made.at">{{ formatDateTime(made.at, locale) }}</time></template>
        <template #end><StateMark of="result" :state="made.state" /></template>
      </OneLine>
    </LineRows>
    <OpenableLink class="way" :to="{ path: '/workforce/results', query: { who } }">{{ word('resultsAll') }}<template v-if="total > rows.length"> ({{ formatNumber(total) }})</template></OpenableLink>
    <slot />
  </WorkforceRegion>
</template>

<style scoped>
.says { flex: 1 1 100%; color: var(--text-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text-2); }
</style>
