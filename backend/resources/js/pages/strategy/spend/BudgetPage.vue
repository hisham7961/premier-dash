<script setup>
/*
 * Research budget and use: what is left this month, what it went to, who asked for more, and what stands
 * still. With several companies in view they stand side by side, and what holds for every company is below
 * for whoever sets it.
 */
import { computed } from 'vue';
import CompaniesBeside from '../../../components/strategy/spend/CompaniesBeside.vue';
import EveryCompany from '../../../components/strategy/spend/EveryCompany.vue';
import FigureStrip from '../../../components/FigureStrip.vue';
import LeadFigure from '../../../components/LeadFigure.vue';
import ModelAdvice from '../../../components/strategy/spend/ModelAdvice.vue';
import PageSection from '../../../components/PageSection.vue';
import ResearchBudgets from '../../../components/strategy/spend/ResearchBudgets.vue';
import ResearchUse from '../../../components/strategy/spend/ResearchUse.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StandsStill from '../../../components/strategy/spend/StandsStill.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import TrendChart from '../../../components/TrendChart.vue';
import { formatDecimal } from '../../../lib/money.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const { scope } = useStrategyView();

const budget = useStrategyResource((ask) => ask('/budget'));
const isSeveral = computed(() => scope.value?.kind === 'group');
const now = computed(() => (isSeveral.value ? null : budget.data.value?.data ?? null));
const money = computed(() => now.value?.money ?? {});

const written = (metric) => `\u2066${formatDecimal(metric.value, { decimals: metric.decimals, locale: locale.value })} ${metric.currency}\u2069`;

/** The company counts in another currency than the providers. */
const here = computed(() => {
    const own = money.value.left_here ?? money.value.spent_here;
    if (!own) return null;

    return own.state === 'ok' ? t('strategy.spend.lead.here', { amount: written(own) }) : t('strategy.spend.lead.noRateHere', { currency: now.value.choices.currencies.at(-1) });
});

const lead = computed(() => {
    const { is_allowed: isAllowed, limit, left, spent } = money.value;
    if (!isAllowed) return { label: t('strategy.spend.lead.paid'), statement: t('strategy.spend.lead.nothing'), note: t('strategy.spend.lead.nothingNote') };
    if (left === null) return { label: t('strategy.spend.lead.noLimit'), metric: spent, note: here.value };

    return { label: t('strategy.spend.lead.left'), metric: left, note: [t('strategy.spend.lead.leftNote', { limit: written(limit), days: now.value.days_left }), here.value].filter(Boolean).join(' ') };
});

const figures = computed(() => ['spent', 'reported', 'estimated', 'held', 'expected'].map((key) => ({ key, label: t(`strategy.spend.figures.${key}`), metric: money.value[key] })));
const wasSpent = computed(() => Number(money.value.spent?.value) > 0);
const days = computed(() => (now.value?.by_day ?? []).map((one) => ({ bucket: one.day, value: one.cost })));

const mayAdvise = computed(() => auth.can('ai.manage'));
</script>

<template>
  <StrategyPage :title="t('strategy.spend.title')" :subtitle="t('strategy.spend.subtitle')">
    <ResourceState :resource="budget" :rows="6">
      <CompaniesBeside v-if="isSeveral" :rows="budget.data.value.data" />
      <template v-else-if="now">
        <StandsStill :pauses="now.pauses" :may-manage="now.may.manage" @changed="budget.load()" />

        <LeadFigure :label="lead.label" :metric="lead.metric" :statement="lead.statement">
          <p class="note">{{ lead.note }}</p>
        </LeadFigure>
        <FigureStrip v-if="money.is_allowed || wasSpent" :figures="figures" basis />

        <ResearchBudgets :budgets="now.budgets" :choices="now.choices" :may="now.may" @changed="budget.load()" />
        <ResearchUse :now="now" />

        <PageSection v-if="wasSpent" framed :title="t('strategy.spend.days.title')">
          <TrendChart :points="days" currency="USD" :decimals="money.spent.decimals" :label="t('strategy.spend.days.label')" grain="day" :partial-from="days.length - 1" />
        </PageSection>
      </template>
    </ResourceState>

    <EveryCompany @changed="budget.load()" />
    <ModelAdvice v-if="mayAdvise" />
  </StrategyPage>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); max-width: 46rem; }
</style>
