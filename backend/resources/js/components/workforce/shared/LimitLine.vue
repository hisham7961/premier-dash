<script setup>
/*
 * What was used of a limit, in money or in a count: tokens, pages, minutes, attempts. An amount nobody knows
 * is not nought, and no limit set is not one that is used up.
 */
import { computed } from 'vue';
import MoneyText from '../../MoneyText.vue';
import UiIcon from '../../UiIcon.vue';
import ProgressBar from '../../ProgressBar.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    label: { type: String, required: true },
    /** Decimal texts or numbers of the server, null where they are not known. */
    used: { type: [String, Number], default: null },
    limit: { type: [String, Number], default: null },
    /** For money. Both amounts are in it, or they do not stand on one line. */
    currency: { type: String, default: null },
    /** What was used is worked out beforehand and not settled yet. */
    estimated: { type: Boolean, default: false },
    /** The digits both amounts are told in, where they are kept in more. */
    decimals: { type: Number, default: null },
    /** Words in place of the amounts, for a limit nothing is counted against: each run has the whole of it. */
    says: { type: String, default: null },
});

const { t, locale } = useI18n();
const share = computed(() => (props.used === null || props.limit === null || Number(props.limit) <= 0 ? null : Math.min(100, (Number(props.used) / Number(props.limit)) * 100)));
const isOver = computed(() => props.used !== null && props.limit !== null && Number(props.used) >= Number(props.limit));
const count = (value) => formatNumber(value, { locale: locale.value });
</script>

<template>
  <div class="limit">
    <p class="limit__label">{{ label }}<span v-if="isOver" class="limit__over"><UiIcon name="alert" :size="14" />{{ t('workforce.parts.limit.over') }}</span></p>
    <p v-if="says !== null" class="limit__says"><span class="limit__used">{{ says }}</span></p>
    <p v-else class="limit__says">
      <span v-if="used === null">{{ t('workforce.parts.limit.unknown') }}</span>
      <MoneyText v-else-if="currency" class="limit__used" :value="used" :currency="currency" :decimals="decimals" /><span v-else class="limit__used num">{{ count(used) }}</span>
      <span v-if="limit === null">{{ t('workforce.parts.limit.none') }}</span>
      <span v-else>{{ t('workforce.parts.limit.of') }} <MoneyText v-if="currency" :value="limit" :currency="currency" :decimals="decimals" /><span v-else class="num">{{ count(limit) }}</span></span>
      <span v-if="used !== null && estimated">{{ t('workforce.parts.limit.estimated') }}</span>
    </p>
    <ProgressBar v-if="share !== null" :percent="share" :height="6" :tone="isOver ? 'danger' : 'brand'" aria-hidden="true" />
    <p v-if="$slots.default" class="limit__note"><slot /></p>
  </div>
</template>

<style scoped>
.limit { display: grid; gap: var(--space-1); }
.limit p { margin: 0; }
.limit__label { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.limit__over { display: inline-flex; align-items: center; gap: var(--space-1); font-weight: 500; color: var(--danger-text); }
.limit__says { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); font-size: var(--type-1); color: var(--text-muted); }
.limit__note { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.limit__used { font-size: var(--type-2); font-weight: 500; color: var(--text); }
</style>
