<script setup>
/* How many wait, by how grave they are, each the way to those: open incidents unless another page is named. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import { formatNumber } from '../../../lib/format.js';
import { openOf } from '../../../lib/strategy/guard.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ critical, high, medium, low }`, without those there are none of. */
    open: { type: Object, required: true },
    /** Only those of one guardian. */
    guardian: { type: String, default: null },
    page: { type: String, default: '/strategy/incidents' },
});
const { t, locale } = useI18n();
/** The colours of the mark on a row. */
const TONES = { critical: 'danger', high: 'warning', medium: 'info', low: 'neutral' };
const kinds = computed(() => openOf(props.open).map(({ severity, count }) => ({
    severity, tone: TONES[severity], label: `${t(`strategy.parts.severity.${severity}`)} ${formatNumber(count, { locale: locale.value })}`,
    to: { path: props.page, query: { severity, ...(props.guardian ? { guardian: props.guardian } : {}) } },
})));
</script>

<template>
  <span class="counts"><OpenableName v-for="one in kinds" :key="one.severity" class="counts__one" :to="one.to"><StatusChip :tone="one.tone" :label="one.label" /></OpenableName></span>
</template>

<style scoped>
.counts { display: inline-flex; flex-wrap: wrap; gap: var(--space-2); }
.counts__one { display: inline-flex; align-items: center; min-height: 28px; text-decoration: none; }
</style>
