<script setup>
/* What one version says that another does not, line by line: what it was, what it is now, and whether it needs a yes. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList, formatNumber, quantityDecimals } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { amountOf, unitOfChange } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({
    plan: { type: Number, required: true },
    from: { type: Number, required: true },
    /** The later of the two. What a target and an expected value are counted in stands in its lines. */
    version: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.difference.${key}`, values);
const read = useStrategyResource((ask) => ask(`/plans/${props.plan}/difference`, { from: props.from, to: props.version.version }), { also: () => [props.plan, props.from, props.version.version] });

const DAYS = ['starts_on', 'ends_on', 'due_on', 'target_on', 'baseline_on'];
const FIGURES = ['target', 'expected'];
/** Codes the server sends, with the family of their words. */
const CODES = { likelihood: 'strategy.parts.severity', effect: 'strategy.parts.severity', basis: 'strategy.parts.project.bases', budget_basis: 'strategy.parts.project.bases', over: 'strategy.plans.form.spans', better: 'strategy.plans.form.betters', priority: 'strategy.plans.form.priorities' };

function written(field, value, line) {
    if (value === null || value === undefined || value === '' || (Array.isArray(value) && value.length === 0)) return word('nothing');
    if (field === 'evidence_ids') return word('evidence', { n: formatNumber(value.length, { locale: locale.value }) });
    if (Array.isArray(value)) return formatList(value.map((one) => (field === 'milestones' ? word('milestone', { name: asWritten(one.slice(11)), day: formatDate(one.slice(0, 10), locale.value) }) : field === 'countries' ? countryName(one, locale.value) : typeof one === 'object' ? sentenceOf(one, locale.value) : asWritten(one))), locale.value);
    if (typeof value === 'object') return sentenceOf(value, locale.value);
    if (DAYS.includes(field)) return formatDate(value, locale.value);
    if (FIGURES.includes(field)) return amountOf(value, line, locale.value);
    if (field === 'tolerance') return formatPercent(value, { locale: locale.value, decimals: Math.min(quantityDecimals(value), 2) });
    if (field === 'country') return countryName(value, locale.value);

    return CODES[field] ? t(`${CODES[field]}.${value}`) : asWritten(String(value));
}

const rows = computed(() => (read.data.value?.data.changes ?? []).map((one) => ({
    key: `${one.part}/${one.key}`, one, name: one.name ? `${word(`parts.${one.part}`)}: ${asWritten(one.name)}` : word(`parts.${one.part}`),
    state: word(`hows.${one.how}`), tone: { added: 'positive', removed: 'warning', changed: 'info' }[one.how],
    about: one.how === 'changed'
        ? one.fields.map(({ field, was, now }) => (field === 'project' ? word('project') : word('change', { field: word(`fields.${field}`), was: written(field, was, unitOfChange(props.version, one, 'was')), now: written(field, now, unitOfChange(props.version, one, 'now')) })))
        : [],
})));
</script>

<template>
  <CenterRegion :title="word('title', { from, to: version.version })" :resource="read" :is-empty="(all) => all.data.changes.length === 0" :empty="word('none')" :withheld="(all) => all.data.withheld">
    <template #default>
      <p v-if="read.data.value.data.is_material" class="difference__needs">{{ isolateFigures(word('material')) }}</p>
      <RowList :rows="rows">
        <template #within="{ row }"><StatusChip v-if="row.one.is_material" tone="warning" :label="word('needsApproval')" /></template>
      </RowList>
    </template>
  </CenterRegion>
</template>

<style scoped>
.difference__needs { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
</style>
