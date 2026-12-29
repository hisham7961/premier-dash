<script setup>
/*
 * What a policy says: the currency of the group as the one thing everything else is turned into, and beside it the rate each kind of figure
 * takes on the way there. Under a line, whose rates they are and how years and other owners are treated.
 */
import { computed } from 'vue';
import { asCell } from '../../lib/consolidation.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ policy: { type: Object, required: true } });

const { t, locale } = useI18n();
const say = (key) => ({ key, label: t(`consolidation.policy.${key}`), value: asCell(props.policy[key], locale.value), note: key === 'rate_source' ? props.policy.rate_company?.name : null });
const rates = computed(() => ['balances_rate', 'flows_rate', 'equity_rate'].map(say));
const rules = computed(() => ['rate_source', 'period_alignment', 'minority_method'].map(say));
</script>

<template>
  <div class="policy">
    <div class="policy__into"><span>{{ t('consolidation.policy.currency') }}</span><b class="big num">{{ policy.currency }}</b></div>
    <dl class="policy__rates">
      <div v-for="one in rates" :key="one.key"><dt>{{ one.label }}</dt><dd :class="{ 'policy__none': !one.value }">{{ one.value ?? t('consolidation.policy.notSaid') }}</dd></div>
    </dl>
    <dl class="policy__rules">
      <div v-for="one in rules" :key="one.key"><dt>{{ one.label }}</dt><dd :class="{ 'policy__none': !one.value }">{{ one.value ?? t('consolidation.policy.notSaid') }}<small v-if="one.note"><bdi>{{ one.note }}</bdi></small></dd></div>
    </dl>
  </div>
</template>

<style scoped>
.policy { display: grid; grid-template-columns: minmax(13rem, 4fr) minmax(0, 8fr); gap: var(--space-5) var(--space-6); }
.policy__into { display: flex; flex-direction: column; justify-content: space-between; gap: var(--space-6); padding: var(--space-4) var(--space-5); border-radius: var(--corner-inner); background: var(--violet-fill); color: var(--violet-on); font-size: var(--type-1); }
.policy__into b { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); text-align: start; }
.policy dl { margin: 0; }
.policy dt { font-size: var(--type-1); color: var(--text-3); }
.policy dd { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.policy dd small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.policy dd.policy__none { font-weight: var(--weight-text); color: var(--watch); }
.policy__rates { display: grid; }
.policy__rates > div { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); align-items: baseline; gap: var(--space-1) var(--space-4); padding-block: var(--space-4); }
.policy__rates > div + div { border-block-start: 1px solid var(--line); }
.policy__rules { grid-column: 1 / -1; display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: var(--space-4) var(--space-6); padding-block-start: var(--space-5); border-block-start: 1px solid var(--line); }
.policy__rules dt { margin-block-end: var(--space-1); }
.policy .policy__rules dd { font-size: var(--type-2); }
@media (max-width: 720px) {
    .policy { grid-template-columns: minmax(0, 1fr); }
    .policy__into { flex-direction: row; align-items: center; }
    .policy__into b { font-size: var(--type-5); }
    .policy__rates > div { grid-template-columns: minmax(0, 1fr); padding-block: var(--space-3); }
}
</style>
