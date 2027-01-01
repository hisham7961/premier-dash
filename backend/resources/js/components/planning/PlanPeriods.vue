<script setup>
/*
 * The periods of one plan, each against what was planned for it: how much of the plan is reached, the figure and the
 * plan it is of, how far that is from the plan and whether it is good news, and how much of the period has passed.
 * Under them stands what the server said of a period, each sentence once.
 *
 * Nothing is worked out here. Over and under are not good and bad: the server says which, and never the sign.
 */
import { computed } from 'vue';
import Bullet from '../charts/Bullet.vue';
import NoteLine from '../ui/NoteLine.vue';
import OpenableLink from '../legal/OpenableLink.vue';
import VarianceText from '../VarianceText.vue';
import { figure, isolateFigures } from '../figureText.js';
import { formatDate, formatDateRange } from '../../lib/format.js';
import { formatDecimal } from '../../lib/money.js';
import { isAvailable } from '../../lib/metric.js';
import { whyMissing } from '../../lib/figureNotes.js';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    /** One subject of the answer: `{ subject, periods, year }`. */
    entry: { type: Object, required: true },
    label: { type: String, required: true },
    decimals: { type: Number, default: 3 },
    /** What the page has to say of this plan, in the same line as what the server said of its periods. */
    more: { type: Array, default: () => [] },
});
const { t, locale } = useI18n();
const opens = useOpenable();

const money = (metric) => (isAvailable(metric) ? figure(formatDecimal(String(metric.value), { decimals: metric.decimals ?? props.decimals, locale: locale.value }), metric.currency) : null);
/** Days that have not begun are not said to have passed. */
const passed = (period) => (period?.days_total == null || period.is_future ? null : period.is_complete ? t('budgets.periodComplete') : t('budgets.daysElapsed', { elapsed: period.days_elapsed, total: period.days_total }));

/** The share of the plan reached, in the server's own percent: earned of a plan for revenue, spent of a plan for costs. */
const shareOf = (one) => [one.achievement_percent, one.consumption_percent].find(isAvailable)?.value ?? null;
const rows = computed(() => props.entry.periods.map((one) => ({
    key: one.id,
    name: formatDateRange(one.period?.start, one.period?.end, locale.value),
    value: isAvailable(one.actual) ? one.actual.value : null,
    plan: one.budget?.value ?? null,
    expected: one.expected_to_date?.value ?? null,
    isShort: one.status === 'over' || one.status === 'at_risk',
    said: [
        t(`budgets.status.${one.status}`, {}, one.status),
        money(one.actual) === null ? null : t('budgets.reached', { actual: money(one.actual), plan: money(one.budget) ?? '—' }),
        shareOf(one) === null ? null : t('budgets.ofPlan', { percent: shareOf(one) }),
        money(one.expected_to_date) === null || one.period?.is_complete ? null : `${t('budgets.expectedToDate')} ${money(one.expected_to_date)}`,
        passed(one.period),
    ].filter(Boolean),
    variance: one.variance,
    favourable: one.favourable,
})));

/** An amount two people agreed on has a version, and the page with all of them where this reader may open it. */
const versionSaid = ({ number, approved_at: at }) => (at ? t('budgets.version', { number, day: formatDate(at, locale.value) }) : t('budgets.versionWasThere', { number }));
const versionAt = ({ id, legal_entity_id: entity }) => opens(`/enterprise/budgets/${id}?entity=${entity}`);
/** The sentence is its own key: two periods approved in the same version say the same and lead to the same place. */
const versions = computed(() => new Map(props.entry.periods.filter(({ version }) => version && versionAt(version)).map(({ version }) => [versionSaid(version), versionAt(version)])));
const basis = (metric) => (locale.value === 'ar' ? (metric?.basis_ar ?? metric?.basis) : metric?.basis);
/** Why a figure of a period is not known: what came, what was planned, what was expected by now. */
const missing = computed(() => whyMissing(props.entry.periods.flatMap(({ actual, budget, expected_to_date: expected }) => [
    { label: t('budgets.actual'), metric: actual }, { label: t('budgets.planned'), metric: budget }, { label: t('budgets.expectedToDate'), metric: expected },
]), { t, locale: locale.value }));
const notes = computed(() => [...new Set(props.entry.periods.flatMap((one) => [one.note, one.version ? versionSaid(one.version) : null, basis(one.actual), basis(one.expected_to_date)]).concat(missing.value, props.more).filter(Boolean))]);
</script>

<template>
  <Bullet :items="rows" :currency="entry.subject.currency" :decimals="decimals" :label="label" :plan-name="t('budgets.planned')" :height="Math.max(140, rows.length * 84)">
    <template #note="{ item }">
      <span v-for="part in item.said" :key="part" class="told">{{ isolateFigures(part) }}</span>
      <span class="told told--far"><VarianceText :metric="item.variance" :favourable="item.favourable" /></span>
    </template>
  </Bullet>
  <NoteLine class="note" :notes="notes" marked>
    <template #default="{ note }">
      <OpenableLink v-if="versions.has(note)" :to="versions.get(note)">{{ note }}</OpenableLink>
      <template v-else>{{ isolateFigures(String(note)) }}</template>
    </template>
  </NoteLine>
</template>

<style scoped>
/* The sign that opens the numbers stands right above: the two are pressed apart. */
.note { margin-block-start: var(--space-2); }
.told { display: inline-block; margin-inline-end: var(--space-4); }
.told--far { display: inline-flex; align-items: baseline; gap: var(--space-2); color: var(--text-2); }
.told--far :deep(.verdict) { display: inline; }
</style>
