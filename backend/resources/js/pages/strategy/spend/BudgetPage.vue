<script setup>
/*
 * Research budget and use: what is left this month as one room with its days under it, what stands still or waits for an answer beside it on
 * the signal, and the limit that is nearest. Then the budgets, and what they and the free reading were taken for. With several companies in
 * view they stand side by side, and what holds for every company is below for whoever sets it.
 */
import { computed, ref } from 'vue';
import CompaniesBeside from '../../../components/strategy/spend/CompaniesBeside.vue';
import EveryCompany from '../../../components/strategy/spend/EveryCompany.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import ModelAdvice from '../../../components/strategy/spend/ModelAdvice.vue';
import MonthRoom from '../../../components/strategy/spend/MonthRoom.vue';
import ResearchBudgets from '../../../components/strategy/spend/ResearchBudgets.vue';
import LimitsClose from '../../../components/strategy/spend/LimitsClose.vue';
import ResearchSources from '../../../components/strategy/spend/ResearchSources.vue';
import ResearchUse from '../../../components/strategy/spend/ResearchUse.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SpendSignal from '../../../components/strategy/spend/SpendSignal.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UseScales from '../../../components/strategy/look/UseScales.vue';
import { amountIn } from '../../../lib/strategy/spend.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatDecimal } from '../../../lib/money.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource, useStrategyView } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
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

    return { label: t('strategy.spend.lead.left'), metric: left, note: [t('strategy.spend.lead.leftOf', { limit: written(limit), days: tn('strategy.markets.units.days', now.value.days_left, { n: now.value.days_left }) }), here.value].filter(Boolean).join(' ') };
});

const wasSpent = computed(() => Number(money.value.spent?.value) > 0);
/** What went, of what it is made up, and what is still to come. */
const figures = computed(() => (money.value.is_allowed || wasSpent.value ? ['spent', 'reported', 'estimated', 'held', 'expected'].map((key) => ({ key, label: t(`strategy.spend.figures.${key}`), metric: money.value[key] })).filter(({ key, metric }) => metric && (key !== 'held' || Number(metric.value) > 0)) : []));
/** What the estimates among them rest on, and why one of them is not known. */
const basis = computed(() => figureNotes(figures.value, { t, locale: locale.value, basis: true }).map(({ text }) => text).join(' '));

/** The first that waits stands on the signal, unless research stands still: that is said before it. */
const isStill = computed(() => Boolean(now.value.pauses.everywhere || now.value.pauses.company || now.value.pauses.used_up.length > 0));
const waiting = computed(() => (isStill.value ? null : now.value.budgets.waiting[0] ?? null));
const asksUs = computed(() => isStill.value || waiting.value !== null);
const papers = ref(null);
const isPausing = ref(false);
const mayPause = computed(() => now.value?.may.manage && !now.value.pauses.company);

/** Every limit of the month, the one that comes nearest first: it is the one that would stop the reading. */
const limits = computed(() => now.value.units.filter(({ month }) => month.most > 0 || month.taken > 0).sort((a, b) => b.month.taken / (b.month.most || Infinity) - a.month.taken / (a.month.most || Infinity)).map(({ unit, month, expected }) => {
    const amount = (value) => amountIn(unit, value, t, locale.value);

    return { key: unit, name: t(`strategy.spend.units.${unit}`), count: amount(month.taken), used: month.taken, most: month.most, expected: expected.state === 'unavailable' ? null : expected.value, says: month.most === null ? null : t('strategy.spend.limits.ofMost', { most: amount(month.most), left: amount(month.left) }) };
}));

/** In a hand the row of the company is full: stopping the reading stands at the head of what it would keep. */
const narrow = useNarrow('row');
const mayAdvise = computed(() => auth.can('ai.manage'));
</script>

<template>
  <StrategyPage :title="t('strategy.spend.title')" :subtitle="t('strategy.spend.subtitle')">
    <template #actions><UiButton v-if="mayPause && !narrow" size="sm" @click="isPausing = true">{{ t('strategy.spend.still.pause') }}</UiButton></template>
    <ResourceState :resource="budget" :rows="6">
      <CompaniesBeside v-if="isSeveral" :rows="budget.data.value.data" />
      <template v-else-if="now">
        <Gripping form="step" :rows="[230, 170]" :wide="8">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="lead.label" :wide="12" :grips="grips">
              <template v-if="mayPause && narrow" #acts><UiButton size="sm" @click="isPausing = true">{{ t('strategy.spend.still.pause') }}</UiButton></template>
              <p v-if="lead.metric" class="big lead"><FigureText :metric="lead.metric" /></p>
              <p v-else class="lead lead--says">{{ lead.statement }}</p>
              <p class="note">{{ isolateFigures(lead.note ?? '') }}</p>
              <MonthRoom :money="money" :days="now.by_day" :days-left="now.days_left" />
              <template v-if="figures.length > 0" #foot>
                <dl class="went"><div v-for="one in figures" :key="one.key" :class="`is-${one.key}`"><dt>{{ one.label }}</dt><dd><FigureText :metric="one.metric" /></dd></div></dl>
                <p v-if="basis" class="note">{{ isolateFigures(basis) }}</p>
              </template>
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile v-if="!asksUs && limits.length > 0" :title="t('strategy.spend.limits.title')" hue="sky" :wide="12" :grips="grips"><UseScales :scales="limits" slim /></Tile>
            <SpendSignal
              v-else v-model:asking="isPausing" :pauses="now.pauses" :waiting="waiting" :sources="now.choices.sources" :may-manage="now.may.manage" :grips="grips"
              @changed="budget.load()" @act="(what) => papers.decide(what, waiting)"
            />
          </template>
          <Tile v-if="asksUs && limits.length > 0" :title="t('strategy.spend.limits.title')" hue="sky" :wide="12"><UseScales :scales="limits" slim /></Tile>
          <SpendSignal v-else-if="limits.length > 0" v-model:asking="isPausing" :pauses="now.pauses" :sources="now.choices.sources" :may-manage="now.may.manage" @changed="budget.load()" />
        </Gripping>

        <div class="papers">
          <ResearchBudgets ref="papers" :budgets="now.budgets" :choices="now.choices" :may="now.may" :besides="waiting?.id" @changed="budget.load()"><LimitsClose :units="now.units" /></ResearchBudgets>
          <ResearchSources :now="now" />
        </div>
        <ResearchUse :now="now" />
      </template>
    </ResourceState>

    <EveryCompany @changed="budget.load()" />
    <ModelAdvice v-if="mayAdvise" />
  </StrategyPage>
</template>

<style scoped>
.lead { margin: 0; font-size: clamp(2.75rem, 5vw, 4.25rem); }
.lead--says { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.note { margin: var(--space-2) 0 0; max-inline-size: 46rem; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.went { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-5); margin: 0; font-size: var(--type-2); }
.went dt { font-size: var(--type-1); color: var(--text-3); }
.went dd { margin: var(--space-1) 0 0; font-weight: var(--weight-figure); }
.papers { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.papers > :deep(*) { min-inline-size: 0; margin: 0; }
@media (min-width: 1240px) { .papers { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
