<script setup>
/*
 * What holds for every company: the limits of free reading with the pause of all of it, and beside them the ceilings over several, each with
 * its amount large. It is drawn for whoever administers the center, and for whoever is under a ceiling they may see.
 */
import { computed, ref } from 'vue';
import ActForm from '../../legal/ActForm.vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDecimal } from '../../../lib/money.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';

import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { UNITS, amountIn, ceilingFields, ceilingSays, limitFields, limitsFromBoxes, limitsInBoxes, pauseFields } from '../../../lib/strategy/spend.js';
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

const ceilings = computed(() => now.value.ceilings.map((one) => {
    const pages = one.month_pages === null ? null : say('pagesOf', { count: formatNumber(one.month_pages, { locale: locale.value }) });
    const money = one.month_usd === null ? null : t('strategy.spend.budgets.month', { amount: `\u2066${formatDecimal(one.month_usd, { decimals: 2, locale: locale.value })} USD\u2069` });

    return {
        id: one.id, name: one.name, raw: one, isOn: one.is_on, bound: money ?? pages,
        about: [
            money ? pages : null, one.reaches_all ? say('all') : formatList(one.companies.map((company) => asWritten(inLocale(company, 'name', locale.value))), locale.value),
            one.module ? inLocale(one.module, 'name', locale.value) : null, say(one.is_on ? 'on' : 'off'),
        ].filter(Boolean).join('. '),
    };
}));

/** Which form is open: `limits`, `pause`, or a ceiling, `{}` for a new one. */
const open = ref(null);
const isCeiling = computed(() => typeof open.value === 'object' && open.value !== null);
const held = computed(() => (isCeiling.value && open.value.id ? { ...open.value, companies: open.value.companies.map(({ id }) => String(id)), module: open.value.module?.key ?? '', month_usd: open.value.month_usd === null ? '' : String(Number(open.value.month_usd)) } : { is_on: true, reaches_all: false }));
const companies = computed(() => store.companies.filter((one) => !one.closed).map((one) => ({ value: String(one.id), label: inLocale(one, 'name', locale.value) })));
const form = computed(() => {
    if (open.value === 'limits') return { title: say('limits'), action: say('change'), said: say('changed'), fields: limitFields(t, locale.value), held: limitsInBoxes(now.value.free_limits), send: (body) => api.put('/research/limits', { limits: limitsFromBoxes(body) }) };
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
  <div v-if="isShown" class="every">
    <Tile v-if="now.may.set_ceilings || ceilings.length > 0" :title="say('ceilings')" :wide="12">
      <p class="note">{{ say('ceilingsNote') }}</p>
      <ul v-if="ceilings.length > 0" class="ceilings">
        <li v-for="one in ceilings" :key="one.id" :class="{ 'is-off': !one.isOn }">
          <strong>{{ isolateFigures(one.bound ?? '') }}</strong>
          <p><b><bdi>{{ one.name }}</bdi></b><span>{{ isolateFigures(one.about) }}</span></p>
          <UiButton v-if="now.may.set_ceilings" size="sm" @click="open = one.raw">{{ say('edit') }}</UiButton>
        </li>
      </ul>
      <p v-else class="note">{{ say('noCeiling') }}</p>
      <template v-if="now.may.set_ceilings" #foot><UiButton size="sm" @click="open = {}">{{ say('add') }}</UiButton></template>
    </Tile>

    <!-- What a company may read for nothing is set once and read seldom: it is open only while everything rests, for that is ended here. -->
    <FoldedPart :label="say('limits')" :says="say('limitsNote')" :open="Boolean(now.pause)">
      <DataTable :columns="limitColumns" :rows="limits" state="ready" />
      <template v-if="now.may.administer">
        <div class="acts">
          <UiButton size="sm" @click="open = 'limits'">{{ say('change') }}</UiButton>
          <UiButton v-if="now.pause" size="sm" variant="primary" :loading="busy" @click="goOn">{{ t('strategy.spend.still.goOnAll') }}</UiButton>
          <UiButton v-else size="sm" variant="ghost" @click="open = 'pause'">{{ t('strategy.spend.still.pauseAll') }}</UiButton>
        </div>
        <RefusalNote :reasons="refusals" />
      </template>
    </FoldedPart>

    <ActForm
      v-if="form" open size="lg" :title="form.title" :body="form.body" :action="form.action" :fields="form.fields" :held="form.held" :send="form.send" :said="form.said"
      @close="open = null" @done="changed"
    />
  </div>
</template>

<style scoped>
.every { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.every > * { grid-column: auto; }
.note { margin: 0 0 var(--space-3); max-inline-size: 40rem; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-4); }
.ceilings { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.ceilings li { display: grid; justify-items: start; gap: var(--space-2); }
.ceilings strong { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.ceilings .is-off strong { color: var(--text-3); }
.ceilings p { display: grid; gap: var(--space-1); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ceilings b { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
@media (min-width: 720px) { .ceilings li { grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) auto; align-items: center; justify-items: stretch; column-gap: var(--space-5); } }
</style>
