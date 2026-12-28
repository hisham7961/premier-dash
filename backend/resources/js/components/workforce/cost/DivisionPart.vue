<script setup>
/* How a group divides what its office spent among its companies: the rule of today, its parts, and what stays undivided. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import MoneyText from '../../MoneyText.vue';
import UiButton from '../../UiButton.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { amidLine, asWritten, inLocale } from '../../../lib/bilingual.js';
import { digitsFor, divisionFields, divisionSays } from '../../../lib/workforce/cost.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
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
const isByParts = computed(() => props.division.rule?.how === 'by_parts');
const columns = computed(() => [
    { key: 'name', label: say('company') }, ...(isByParts.value ? [{ key: 'parts', label: say('part'), numeric: true, align: 'end' }] : []), { key: 'amount', label: `${t('workforce.cost.parts.total')} (USD)`, numeric: true, align: 'end' },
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
        title: say('change'), body: say('changeBody'), action: say('changeAct'), said: say('done'), size: 'lg',
        fields: divisionFields(companies, data.today, t),
        send: (body) => api.post('/costs/division', divisionSays(body)),
    };
}, 'divide');
</script>

<template>
  <WorkforceRegion :title="say('title')">
    <template v-if="mayDivide" #actions><UiButton size="sm" :loading="dialog.opening.value === 'divide'" @click="change">{{ say('change') }}</UiButton></template>
    <p class="rule"><span v-for="line in rule" :key="line">{{ isolateFigures(line) }}</span> <bdi v-if="division.rule?.because">{{ division.rule.because }}</bdi></p>
    <p v-for="line in ahead" :key="line" class="rule">{{ isolateFigures(line) }}</p>
    <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :totals="{ amount: division.total }" :totals-label="say('total')" framed>
      <template #cell-parts="{ row }">{{ row.parts === null || row.parts === undefined ? '' : formatNumber(row.parts, { locale }) }}</template>
      <template #cell-amount="{ row }"><MoneyText :value="row.amount" currency="USD" :decimals="digits" :show-currency="false" /></template>
    </DataTable>
    <LegalDialog :dialog="dialog" />
  </WorkforceRegion>
</template>

<style scoped>
.rule { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); overflow-wrap: anywhere; }
</style>
