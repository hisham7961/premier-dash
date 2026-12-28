<script setup>
/* What research never opens and never suggests: added here with a reason, or left out by the profile, which is changed there. */
import { computed } from 'vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import DataTable from '../../../components/DataTable.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RefusalNote from '../../../components/legal/RefusalNote.vue';
import RowList from '../../../components/legal/RowList.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { optionsFrom } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import TheRest from '../../../components/strategy/TheRest.vue';
import { useTheRest } from '../../../composables/useTheRest.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.look.exclusions.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const left = useStrategyResource((ask) => ask('/exclusions'));
const answer = computed(() => left.data.value?.data ?? null);
const all = computed(() => (answer.value ? [...answer.value.in_force, ...answer.value.lifted] : []));
const rest = useTheRest(() => all.value, async (page) => { const { data } = await center.get('/exclusions', { page }); return [...data.in_force, ...data.lifted]; }, (one) => one.id ?? one.key);
const mayWatch = computed(() => auth.can('strategy.manage_watchlists'));
const dialog = useDialog(() => left.load());
const add = () => dialog.ask({
    title: word('add'), body: word('addNote'), action: word('leaveOut'), said: word('isLeftOut'), send: (body) => center.post('/exclusions', body),
    fields: [
        { key: 'kind', type: 'choice', label: t('strategy.look.kind'), required: true, options: optionsFrom(answer.value.kinds, locale.value) },
        { key: 'name', type: 'text', label: word('name'), hint: word('nameHint'), required: true },
        { key: 'because', type: 'long', label: word('because'), required: true },
    ],
});
async function lift(row) {
    if (!await run(() => center.post(`/exclusions/${row.id}/lift`, {}))) return;
    useUiStore().toast(word('lifted', { name: row.name }), 'success');
    await left.load();
}

const columns = computed(() => [
    { key: 'name', label: word('name'), prose: true },
    { key: 'kind', label: t('strategy.look.kind') },
    { key: 'because', label: word('because'), prose: true },
    { key: 'by', label: word('by'), nothing: (row) => row.by === '–' },
    ...(mayWatch.value ? [{ key: 'act', label: word('act') }] : []),
]);
const rows = computed(() => rest.rows.value.filter((one) => !one.lifted_at).map((one) => ({
    ...one, id: one.id ?? one.key, own: one.from === 'research', kind: said(one.kind, locale.value), because: one.because ?? word('ofTheProfile'),
    by: one.added_by ? word('byOn', { name: asWritten(one.added_by.name), day: day(one.added_on) }) : day(one.added_on) ?? '–',
})));
const lifted = computed(() => rest.rows.value.filter((one) => one.lifted_at).map((one) => ({
    key: one.id, name: one.name, about: [[said(one.kind, locale.value), one.because].filter(Boolean).join('. '), one.lifted_by ? word('liftedBy', { name: one.lifted_by.name, day: day(one.lifted_at) }) : word('liftedOn', { day: day(one.lifted_at) })],
})));
</script>

<template>
  <StrategyPage :title="t('strategy.look.pages.exclusions')" :subtitle="word('subtitle')">
    <template #actions><UiButton v-if="mayWatch" variant="primary" :disabled="answer === null" @click="add">{{ word('add') }}</UiButton></template>
    <RefusalNote :reasons="refusals" />
    <CenterRegion framed :title="word('title')" :resource="left" :is-empty="(all) => all.data.in_force.length === 0" :empty="word('none')">
      <DataTable :columns="columns" :rows="rows" :most="25">
        <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
        <template #cell-because="{ row }"><bdi>{{ row.because }}</bdi></template>
        <!-- A name and a day in one sentence of the page, and so in its direction whatever the name is written in. -->
        <template #cell-by="{ row }">{{ row.by }}</template>
        <template #cell-act="{ row }">
          <UiButton v-if="row.own" size="sm" :disabled="busy" @click="lift(row)">{{ word('lift') }}</UiButton>
          <OpenableLink v-else class="way" to="/strategy/knowledge">{{ word('toProfile') }}</OpenableLink>
        </template>
      </DataTable>
    </CenterRegion>
    <FoldedPart v-if="answer && lifted.length > 0" :label="word('liftedOnes', { n: formatNumber(left.data.value.meta?.lifted ?? lifted.length, { locale }) })"><RowList bare :rows="lifted" /></FoldedPart>
    <TheRest v-if="answer" :shown="rest.rows.value.filter(({ id }) => id !== null).length" :total="left.data.value.meta?.total ?? 0" :next="rest.next" />
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
</style>
