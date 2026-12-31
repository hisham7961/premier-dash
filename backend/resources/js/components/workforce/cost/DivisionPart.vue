<script setup>
/*
 * How a group divides what its office spent among its companies: the rule of today as its sentence over the amount as one band, a piece
 * for each company and hatched what stays undivided, and beside it the companies with their part and their amount. While nothing was spent the companies stand there by name alone.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MoneyText from '../../MoneyText.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { amidLine, asWritten, inLocale } from '../../../lib/bilingual.js';
import { digitsFor, divisionFields, divisionSays } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { ORDER } from '../../../lib/designTokens.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useWorkforceApi, useWorkforceView } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    division: { type: Object, required: true },
    mayDivide: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const api = useWorkforceApi();
const { office } = useWorkforceView();
const dialog = useDialog(() => emit('changed'));
const say = (key, words) => t(`workforce.cost.division.${key}`, words);

const digits = computed(() => digitsFor(props.division.shares.map(({ amount }) => amount), props.division.undivided, props.division.total));
const rows = computed(() => [
    ...props.division.shares.map((one) => ({ id: one.company, name: inLocale(one, 'name', locale.value), parts: props.division.rule?.how === 'by_parts' ? props.division.rule.parts[one.company] ?? null : null, amount: one.amount })),
    ...(Number(props.division.undivided) === 0 ? [] : [{ id: 'undivided', name: say('undivided'), parts: null, amount: props.division.undivided }]),
]);
/** A company keeps its hue from the band to its name. What is undivided has none. */
const hueOf = ({ id }) => (id === 'undivided' ? 'graphite' : ORDER[props.division.shares.findIndex(({ company }) => company === id) % ORDER.length]);
const band = computed(() => rows.value.filter(({ amount }) => Number(amount) > 0));
/** How wide a piece is: of a hundred, because amounts under a dollar would leave the band short of its room. */
const weightOf = ({ amount }) => (Number(amount) / band.value.reduce((sum, one) => sum + Number(one.amount), 0)) * 100;
/** Nothing was spent: who would carry it is said, and no row of noughts. */
const isNone = computed(() => Number(props.division.total) === 0);
const isByParts = computed(() => props.division.rule?.how === 'by_parts');
/** In a hand the part a company bears stands under its name, and its amount beside it. */
const isSmall = useNarrow('row');
const columns = computed(() => [
    { key: 'name', label: say('company') }, ...(isByParts.value && !isSmall.value ? [{ key: 'parts', label: say('part'), numeric: true, align: 'end' }] : []), { key: 'amount', label: `${t('workforce.cost.parts.total')} (USD)`, numeric: true, align: 'end' },
]);
const rule = computed(() => {
    const its = props.division.rule;
    if (its === null) return [say('noRule')];

    return [say('since', { how: say(`hows.${its.how}`), day: formatDate(its.from_on, locale.value) }), its.by ? say('by', { name: asWritten(its.by) }) : null].filter(Boolean);
});
const ahead = computed(() => props.division.ahead.map((one) => say('ahead', { how: amidLine(say(`hows.${one.how}`)), day: formatDate(one.from_on, locale.value) })));

const change = () => dialog.ask(async () => {
    const { data } = await api.get('/costs/budgets/choices');
    const companies = (office.value?.companies ?? []).map((one) => ({ id: one.id, name: asWritten(inLocale(one, 'name', locale.value)) }));

    return {
        title: say('change'), about: rule.value[0], body: say('changeBody'), action: say('changeAct'), said: say('done'), size: 'lg',
        fields: divisionFields(companies, data.today, t),
        send: (body) => api.post('/costs/division', divisionSays(body)),
    };
}, 'divide');
</script>

<template>
  <WorkforceRegion :title="say('title')">
    <template v-if="mayDivide" #actions><UiButton size="sm" :loading="dialog.opening.value === 'divide'" @click="change">{{ say('change') }}</UiButton></template>
    <div class="divided">
      <div class="divided__rule">
        <p v-for="(line, n) in rule" :key="line" :class="{ divided__how: n === 0 }">{{ isolateFigures(line) }}</p>
        <p v-if="division.rule?.because"><bdi>{{ division.rule.because }}</bdi></p>
        <p v-for="line in ahead" :key="line">{{ isolateFigures(line) }}</p>
        <div v-if="band.length > 0" class="divided__band" aria-hidden="true"><Stretch v-for="one in band" :key="one.id" :look="one.id === 'undivided' ? 'open' : 'full'" :hue="hueOf(one)" :style="{ flexGrow: weightOf(one) }" /></div>
      </div>
      <ul v-if="isNone" class="divided__who"><li v-for="row in rows" :key="row.id"><span class="divided__name" :class="`hue-${hueOf(row)}`"><bdi>{{ row.name }}</bdi></span><small v-if="isByParts && row.parts !== null">{{ say('part') }} {{ formatNumber(row.parts, { locale }) }}</small></li></ul>
      <DataTable v-else-if="rows.length > 0" short :columns="columns" :rows="rows" :totals="{ amount: division.total }" :totals-label="say('total')">
      <template #cell-name="{ row }"><span class="divided__name" :class="[`hue-${hueOf(row)}`, { 'is-open': row.id === 'undivided' }]">{{ row.name }}</span><small v-if="isSmall && row.parts !== null" class="divided__of">{{ say('part') }} {{ formatNumber(row.parts, { locale }) }}</small></template>
      <template #cell-parts="{ row }">{{ row.parts === null || row.parts === undefined ? '' : formatNumber(row.parts, { locale }) }}</template>
      <template #cell-amount="{ row }"><MoneyText :value="row.amount" currency="USD" :decimals="digits" :show-currency="false" /></template>
      </DataTable>
    </div>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.divided { container: divided / inline-size; display: grid; gap: var(--space-4) var(--space-7); }
.divided > * { min-inline-size: 0; }
.divided__rule { display: flex; flex-direction: column; gap: var(--space-1); }
.divided p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.divided .divided__how { font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.divided__band { display: flex; gap: var(--space-1); flex: 1 1 auto; min-block-size: 56px; max-block-size: var(--band-high, 56px); margin-block-start: var(--space-4); }
.divided__band > * { flex: 1 1 0; min-inline-size: 14px; block-size: auto; }
.divided__who { display: flex; flex-wrap: wrap; align-content: center; gap: var(--space-2) var(--space-6); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); line-height: var(--leading-body); }
.divided__who small { margin-inline-start: var(--space-2); font-size: var(--type-1); color: var(--text-3); }
.divided__name::before { content: ''; display: inline-block; inline-size: 12px; block-size: 12px; margin-inline-end: var(--space-2); border-radius: var(--corner-mark); background: var(--hue); }
.divided__name.is-open::before { background: none; box-shadow: inset 0 0 0 2px var(--hue); }
.divided__of { display: block; padding-inline-start: calc(12px + var(--space-2)); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
@media (min-width: 1080px) { .divided { --band-high: 120px; grid-template-columns: minmax(0, 5fr) minmax(0, 6fr); } }
</style>
