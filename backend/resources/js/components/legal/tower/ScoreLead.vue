<script setup>
/*
 * The share of duties shown to be met, and what it was counted over.
 *
 * Where no approved rules reach, the answer is a word: a share of nothing would read as a clean one. Under it stand the duties
 * themselves, each a column, and every question the server answered of them a row; past the fifty it names, the counts stand by themselves.
 */
import { computed } from 'vue';
import Abacus from '../../marks/Abacus.vue';
import NoteLine from '../../ui/NoteLine.vue';
import LeadArea from '../../layout/LeadArea.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isAvailable, unavailableText } from '../../../lib/metric.js';

const props = defineProps({
    score: { type: Object, default: null },
    scope: { type: Object, default: null },
    asOf: { type: String, default: null },
    facts: { type: Array, default: () => [] },
    /** The duties by how they stand: `[{ key, name, hue, metric, isUnsure }]`, and all of them. */
    stands: { type: Array, default: () => [] },
    all: { type: Object, default: null },
});

const { t, tn, locale } = useI18n();
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });

const known = computed(() => isAvailable(props.score));
/** What the share is a share of, right under it. */
const over = computed(() => (props.score?.meta?.denominator === undefined ? null : t('legal.tower.scoreDenominator', { counted: count(props.score.meta.numerator), total: count(props.score.meta.denominator) })));
/** Each duty by its number, as long as the server named all of them. */
const things = computed(() => (props.all?.meta?.obligation_ids ?? []).map((id) => ({ key: id, to: `/legal/status/${id}` })));
const isNamed = computed(() => things.value.length > 0 && things.value.length === Number(props.all?.value));
const rows = computed(() => props.stands.map(({ metric, ...one }) => ({ ...one, say: count(metric.value), value: metric.value, has: metric.meta?.obligation_ids ?? [] })));

const counted = computed(() => {
    const over = props.score?.meta ?? {};

    return [
        over.excluded_applicability_unknown > 0 && t('legal.tower.excludedUnknown', { n: count(over.excluded_applicability_unknown) }),
        over.excluded_not_applicable > 0 && t('legal.tower.excludedNotApplicable', { n: count(over.excluded_not_applicable) }),
        over.uncovered > 0 && tn('legal.tower.onNoRule', over.uncovered),
        props.scope?.jurisdictions > 0 && t('legal.tower.placesWithRules', { covered: count(props.scope.jurisdictions_covered), total: count(props.scope.jurisdictions) }),
        props.asOf && t('legal.tower.asOfLine', { date: formatDate(props.asOf, locale.value) }),
    ].filter(Boolean);
});
</script>

<template>
  <LeadArea
    :label="t('legal.tower.scoreLabel')"
    :metric="score"
    kind="percent"
    :statement="known ? null : t('legal.tower.scoreUnknown')"
    :finding="isolateFigures(known ? over ?? '' : unavailableText(score, t, locale)) || null"
    :facts="isNamed ? facts : [...facts, ...rows.map((one) => ({ key: one.key, label: one.name, metric: stands.find(({ key }) => key === one.key).metric, kind: 'count' }))]"
    :to="{ name: 'legal.status' }"
    form="bay" across even :reach="72" :rows="[450, 236]" beside-first
  >
    <Abacus v-if="isNamed" :label="t('legal.tower.standsOf')" :things="things" :rows="rows" :name-of="(one) => t('legal.tower.dutyNo', { n: one.key })" />
    <template #foot><NoteLine :notes="counted" class="counted" /></template>
    <template v-if="$slots.beside" #beside><slot name="beside" /></template>
    <template v-if="$slots.others" #others><slot name="others" /></template>
  </LeadArea>
</template>

<style scoped>
/* These are counts and no sentences: none ends at a stop, so the room between them tells one from the next. */
.counted :deep(p + p) { margin-inline-start: var(--space-4); }
</style>
