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
    /** A dot for each of them before its number, in the hue of how grave it is: for a row of a drawing. */
    dots: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
/** The colours of the mark on a row. */
const TONES = { critical: 'danger', high: 'warning', medium: 'info', low: 'neutral' };
/** So many dots are told apart in a row; the number beside them says the whole. */
const MOST = 24;
const kinds = computed(() => openOf(props.open).map(({ severity, count }) => ({
    severity, count, tone: TONES[severity], label: `${t(`strategy.parts.severity.${severity}`)} ${formatNumber(count, { locale: locale.value })}`,
    to: { path: props.page, query: { severity, ...(props.guardian ? { guardian: props.guardian } : {}) } },
})));
</script>

<template>
  <span class="counts"><OpenableName v-for="one in kinds" :key="one.severity" class="counts__one" :to="one.to"><span v-if="dots" class="counts__dots" :class="`is-${one.severity}`"><i v-for="n in Math.min(one.count, MOST)" :key="n" aria-hidden="true" /><small>{{ one.label }}</small></span><StatusChip v-else :tone="one.tone" :label="one.label" /></OpenableName></span>
</template>

<style scoped>
.counts { display: inline-flex; flex-wrap: wrap; gap: var(--space-2); }
.counts__one { display: inline-flex; align-items: center; min-height: 28px; text-decoration: none; }
.counts__dots { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1); --mark: var(--graphite); }
.counts__dots i { width: 7px; height: 7px; border-radius: var(--corner-pill); background: var(--mark); }
.counts__dots small { margin-inline-start: var(--space-1); font-size: var(--type-1); font-variant-numeric: tabular-nums; }
.counts__dots.is-critical { --mark: var(--coral); }
.counts__dots.is-high { --mark: var(--amber); }
.counts__dots.is-medium { --mark: var(--sky); }
.counts__dots.is-low { --mark: var(--text-3); }
</style>
