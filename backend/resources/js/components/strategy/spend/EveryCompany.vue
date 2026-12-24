<script setup>
/*
 * What holds for every company: the limits of free reading, the pause of all of it, and ceilings over
 * several. It is drawn for whoever administers the center, and for whoever is under a ceiling they may see.
 */
import { computed, ref } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import DataTable from '../../DataTable.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { UNITS, amountIn, ceilingFields, ceilingSays, limitFields, limitsFromBoxes, limitsInBoxes, pauseFields } from '../../../lib/strategy/spend.js';
import { formatDecimal } from '../../../lib/money.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useStrategyStore } from '../../../stores/strategy.js';
import { useUiStore } from '../../../stores/ui.js';

const emit = defineEmits(['changed']);
const { t, locale } = useI18n();
const store = useStrategyStore();
const ui = useUiStore();
const api = useStrategyApi('center');
const research = useStrategyResource((ask) => ask('/research'), { of: 'center' });
const now = computed(() => research.data.value?.data ?? null);
const isShown = computed(() => now.value !== null && (now.value.may.administer || now.value.ceilings.length > 0));
const say = (key, words) => t(`strategy.spend.everybody.${key}`, words);

const limitColumns = computed(() => [{ key: 'unit', label: t('strategy.spend.limits.unit') }, ...['run', 'day', 'month'].map((key) => ({ key, label: `${say('most')} ${t(`strategy.spend.windows.${key}`)}`, align: 'end', numeric: true }))]);
const limits = computed(() => UNITS.map((unit) => ({ id: unit, unit: t(`strategy.spend.units.${unit}`), ...Object.fromEntries(['run', 'day', 'month'].map((window) => [window, amountIn(unit, now.value.free_limits[unit][window], t, locale.value)])) })));

const ceilingColumns = computed(() => [...['name', 'companies', 'bound'].map((key) => ({ key, label: say(key) })), { key: 'state', label: t('strategy.spend.beside.state') }, { key: 'act', label: '' }]);
const ceilings = computed(() => now.value.ceilings.map((one) => ({
    ...one,
    companies: one.reaches_all ? say('all') : formatList(one.companies.map((company) => inLocale(company, 'name', locale.value)), locale.value),
    bound: formatList([
        one.month_usd === null ? null : `\u2066${formatDecimal(one.month_usd, { decimals: 2, locale: locale.value })} USD\u2069`,
        one.month_pages === null ? null : say('pagesOf', { count: formatNumber(one.month_pages, { locale: locale.value }) }),
        one.module ? inLocale(one.module, 'name', locale.value) : null,
    ].filter(Boolean), locale.value),
    raw: one,
})));

/** Which form is open: `limits`, `pause`, or a ceiling, `{}` for a new one. */
const open = ref(null);
const isCeiling = computed(() => typeof open.value === 'object' && open.value !== null);
const held = computed(() => (isCeiling.value && open.value.id ? { ...open.value, companies: open.value.companies.map(({ id }) => String(id)), module: open.value.module?.key ?? '', month_usd: open.value.month_usd === null ? '' : String(Number(open.value.month_usd)) } : { is_on: true, reaches_all: false }));
const companies = computed(() => store.companies.filter((one) => !one.closed).map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) })));
const form = computed(() => {
    if (open.value === 'limits') return { title: say('limits'), action: say('change'), said: say('changed'), fields: limitFields(t), held: limitsInBoxes(now.value.free_limits), send: (body) => api.put('/research/limits', { limits: limitsFromBoxes(body) }) };
    if (open.value === 'pause') return { title: t('strategy.spend.still.pauseAll'), body: t('strategy.spend.still.pauseBody'), action: t('strategy.spend.still.pause'), said: t('strategy.spend.still.paused'), fields: pauseFields(t), held: {}, send: (body) => api.put('/research/pause', body) };
    if (!isCeiling.value) return null;

    return {
        title: say('formTitle'), action: say('save'), said: say('saved'), held: held.value, fields: ceilingFields(t, companies.value, now.value.may.reach_all),
        send: (body) => (open.value.id ? api.put(`/research/ceilings/${open.value.id}`, ceilingSays(body, open.value)) : api.post('/research/ceilings', ceilingSays(body))),
    };
});
const { busy, refusals, run } = useAct();

async function changed() {
    await research.load();
    emit('changed');
}
async function goOn() {
    if (!await run(() => api.put('/research/pause', { what: null }))) return;
    ui.toast(t('strategy.spend.still.goesOn'));
    await changed();
}
</script>

<template>
  <template v-if="isShown">
    <PageSection framed :title="say('limits')" :subtitle="say('limitsNote')">
      <template v-if="now.may.administer" #actions>
        <UiButton v-if="now.pause" size="sm" :loading="busy" @click="goOn">{{ t('strategy.spend.still.goOnAll') }}</UiButton>
        <UiButton v-else size="sm" @click="open = 'pause'">{{ t('strategy.spend.still.pauseAll') }}</UiButton>
        <UiButton size="sm" @click="open = 'limits'">{{ say('change') }}</UiButton>
      </template>
      <DataTable :columns="limitColumns" :rows="limits" state="ready" />
    </PageSection>
    <p v-if="refusals.length > 0" role="alert">{{ refusals.join(' ') }}</p>

    <PageSection v-if="now.may.set_ceilings || ceilings.length > 0" framed :title="say('ceilings')" :subtitle="say('ceilingsNote')">
      <template v-if="now.may.set_ceilings" #actions><UiButton size="sm" @click="open = {}">{{ say('add') }}</UiButton></template>
      <DataTable :columns="ceilingColumns" :rows="ceilings" :state="ceilings.length === 0 ? 'empty' : 'ready'" :empty-text="say('noCeiling')">
        <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
        <!-- An amount stands first and is written from the left, so the direction of the sentence is said here. -->
        <template #cell-bound="{ row }"><span :dir="locale === 'ar' ? 'rtl' : 'ltr'">{{ row.bound }}</span></template>
        <template #cell-state="{ row }"><StatusChip :tone="row.is_on ? 'positive' : 'neutral'" :label="say(row.is_on ? 'on' : 'off')" /></template>
        <template #cell-act="{ row }"><UiButton v-if="now.may.set_ceilings" size="sm" @click="open = row.raw">{{ say('edit') }}</UiButton></template>
      </DataTable>
    </PageSection>

    <ActForm
      v-if="form" open size="lg" :title="form.title" :body="form.body" :action="form.action" :fields="form.fields" :held="form.held" :send="form.send" :said="form.said"
      @close="open = null" @done="changed"
    />
  </template>
</template>
