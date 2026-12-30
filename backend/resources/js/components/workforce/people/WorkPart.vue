<script setup>
/* What somebody has in hand in this office, the latest first, with the way to all of it. */
import { computed } from 'vue';
import LineRows from '../shared/LineRows.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import OrderRow from '../shared/OrderRow.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    /** Whose work: `d12` or `u7`. */
    who: { type: String, required: true },
    /** The words of its page: `employee` or `person`. */
    words: { type: String, default: 'employee' },
    /** What was asked already, where the page asked for it. */
    resource: { type: Object, default: null },
});

const FEW = 6;
const { t } = useI18n();
const word = (key) => t(`workforce.people.${props.words}.${key}`);
const read = props.resource ?? useWorkforceResource((ask) => ask('/orders', { who: props.who, stage: 'open', per_page: FEW }));
const rows = computed(() => (read.data.value?.data ?? []).map((one) => (one.is_closed_to_you ? { ...one, title: word('closedWork') } : one)));
const total = computed(() => read.data.value?.meta?.total ?? rows.value.length);
</script>

<template>
  <WorkforceRegion :title="word('work')" :resource="read" :is-empty="(answer) => answer.data.length === 0" :empty="word('workNone')">
    <LineRows :label="word('work')"><OrderRow v-for="one in rows" :key="one.id" :order="one" own /></LineRows>
    <OpenableLink class="way" :to="{ path: '/workforce/work', query: { who } }">{{ word('workAll') }}<template v-if="total > rows.length"> ({{ formatNumber(total) }})</template></OpenableLink>
    <slot />
  </WorkforceRegion>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
