<script setup>
/* A value of a result as the engine gave it: formatted and never worked out again. What is not known says so, and is no nought. */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatNumber, quantityDecimals } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { valueOf } from '../../../lib/workforce/work.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A text, `{ en, ar }`, or `{ value, currency, unit, unknown, estimated }`. */
    value: { type: [Object, String, Number, Boolean], default: null },
    /** The kind of its column: `text`, `figure`, `day` or `link`. */
    kind: { type: String, default: 'figure' },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.work.result.${key}`);
const isSaid = computed(() => props.value !== null && typeof props.value === 'object' && !('value' in props.value) && ('en' in props.value || 'title' in props.value));
const it = computed(() => valueOf(props.value));
const isPath = computed(() => props.kind === 'link' && typeof props.value === 'string' && props.value.startsWith('/'));
const shown = computed(() => {
    if (typeof props.value === 'boolean') return word(props.value ? 'yes' : 'no');
    if (isSaid.value) return saidIn(props.value, locale.value) ?? props.value.title;
    if (props.kind === 'day' && typeof props.value === 'string') return formatDate(props.value, locale.value);
    if (it.value.kind === 'percent' || it.value.kind === 'share') return formatPercent(it.value.value, { locale: locale.value });
    if (it.value.kind === 'count') return formatNumber(it.value.value, { locale: locale.value, decimals: quantityDecimals(it.value.value) });

    return it.value.text;
});
const isFigure = computed(() => !isSaid.value && ['count', 'percent', 'share'].includes(it.value.kind));
</script>

<template>
  <OpenableLink v-if="isPath" class="value__open" :to="value">{{ word('open') }}</OpenableLink>
  <MoneyText v-else-if="it.kind === 'money' && !isSaid" :value="it.value" :currency="it.currency" />
  <span v-else-if="it.kind === 'none' && !isSaid" class="value__none">{{ word('unknownValue') }}</span>
  <span v-else :class="{ num: isFigure }"><bdi>{{ shown ?? '' }}</bdi></span>
  <template v-if="it.estimated">{{ ' ' }}<small class="value__none value__how">{{ word('estimated') }}</small></template>
</template>

<style scoped>
.value__none { color: var(--text-muted); }
.value__open { color: var(--brand-ink); font-weight: 500; }
.value__how { display: block; font-size: var(--type-1); }
</style>
