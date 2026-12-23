<script setup>
/*
 * What companies of the group sold to each other, both sides together. A pair is proposed from what is
 * recorded and says why; it is taken out of a report once somebody has verified it, and what the two
 * sides do not agree on stays in sight.
 */
import { computed, ref, useId, watch } from 'vue';
import AmountCell from '../../components/consolidation/AmountCell.vue';
import DataTable from '../../components/DataTable.vue';
import DocumentCell from '../../components/consolidation/DocumentCell.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import GroupPage from '../../components/consolidation/GroupPage.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LoneDocuments from '../../components/consolidation/LoneDocuments.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import ResourceState from '../../components/ResourceState.vue';
import SegmentedTabs from '../../components/SegmentedTabs.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiSelect from '../../components/UiSelect.vue';
import { isolateFigures } from '../../components/figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { asWritten } from '../../lib/bilingual.js';
import { MATCH_TONES, monthsThatAreOver, said } from '../../lib/consolidation.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { useAct } from '../../composables/useAct.js';
import { useAddressFilters } from '../../composables/useAddressFilters.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useResource } from '../../composables/useResource.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const { id, group, may, reload } = useGroup();
const field = useId();
const { asked, filters, set, clear } = useAddressFilters(['state', 'company_id', 'from', 'to', 'page', 'match']);
const { busy, refusals, run, forget } = useAct();
const word = (key, params) => t(`consolidation.matches.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });

const ALONE = 'alone';
const state = computed(() => filters.value.state || 'candidate');
const decides = computed(() => may.value.prepare && !group.value.archived_at);
/** The one a report led to, on its own. */
const one = computed(() => filters.value.match);

const listed = useResource(async (signal) => {
    if (one.value) return { data: [(await api.match(id.value, one.value, signal)).data], meta: null };

    const { state: _, match: __, ...others } = asked.value;

    return api.matches(id.value, { ...others, state: state.value }, signal);
});
const ticked = ref([]);
watch(asked, (now, before) => {
    ticked.value = [];
    forget();
    if (state.value === ALONE && !one.value) return;
    if (now.state !== before?.state || now.match !== before?.match) listed.clear();
    listed.load();
}, { immediate: true });

const counts = ref(null);
watch(() => listed.data.value?.meta?.counts, (now) => { if (now) counts.value = now; });
const states = computed(() => ['candidate', 'verified', 'refused', ALONE].map((value) => ({
    value,
    label: counts.value && value in counts.value ? word('counted', { what: word(`states.${value}`), n: number(counts.value[value]) }) : word(`states.${value}`),
})));
const companies = computed(() => [{ value: '', label: word('everyCompany') }, ...group.value.companies.map((company) => ({ value: company.id, label: company.name }))]);
const span = computed(() => ({ ...monthsThatAreOver(), ...(filters.value.from ? { from: filters.value.from } : {}), ...(filters.value.to ? { to: filters.value.to } : {}) }));

const rows = computed(() => listed.data.value?.data ?? []);
const meta = computed(() => listed.data.value?.meta ?? null);
const columns = computed(() => [
    ...(decides.value && !one.value && state.value === 'candidate' ? [{ key: 'tick', label: word('choose'), width: '64px' }] : []),
    { key: 'sold', label: word('sold'), primary: true },
    { key: 'bought', label: word('bought') },
    { key: 'difference', label: word('difference'), numeric: true, sentence: true },
    { key: 'basis', label: word('basis'), prose: true },
    { key: 'act', label: '', align: 'end' },
]);

/* ── What a person decides ── */
const toast = (text, tone = 'success') => useUiStore().toast(text, tone);
/** Why some of several were left as they were, by the pair each is about. */
const left = ref([]);

async function after(done) {
    left.value = [];
    await done?.();
    ticked.value = [];
    reload();
    await listed.load();
}

const decide = async (match, to, note = null) => {
    if (await run(() => api.decideMatch(id.value, match.id, { state: to, ...(note ? { note } : {}) }))) {
        await after();
        toast(word(`is.${to}`));
    }
};

const refuseDialog = useDialog((answer) => after(() => { left.value = answer?.data.left ?? []; }));
const refuse = (ids) => refuseDialog.ask({
    title: tn('consolidation.matches.refuseTitle', ids.length, { n: number(ids.length) }),
    action: word('refuse'),
    body: word('refuseBody'),
    fields: [{ key: 'note', type: 'long', label: word('note') }],
    send: ({ note }) => api.decideMatches(id.value, { ids, state: 'refused', ...(note ? { note } : {}) }),
    said: word('is.refused'),
});

const verifyTicked = async () => {
    let answer = null;
    if (await run(async () => { answer = await api.decideMatches(id.value, { ids: ticked.value, state: 'verified' }); })) {
        await after(() => { left.value = answer.data.left; });
        if (answer.data.done.length > 0) toast(tn('consolidation.matches.verifiedMany', answer.data.done.length, { n: number(answer.data.done.length) }));
    }
};
const leftSaid = computed(() => left.value.map(({ id: which, reasons }) => {
    const match = rows.value.find((row) => row.id === which);

    return `${match?.sold?.name ? asWritten(match.sold.name) : word('onePair')}: ${reasons.map((reason) => said(reason, locale.value)).join(' ')}`;
}));

const tick = (match, on) => { ticked.value = on ? [...ticked.value, match.id] : ticked.value.filter((held) => held !== match.id); };
const tickAll = (on) => { ticked.value = on ? rows.value.map((match) => match.id) : []; };

/* ── Looking for them ── */
const finding = useDialog(async ({ data }) => {
    reload();
    toast(data.proposed > 0 ? tn('consolidation.matches.found', data.proposed, { n: number(data.proposed) }) : word('foundNone'), data.proposed > 0 ? 'success' : 'info');
    if (state.value === 'candidate' && !one.value) await listed.load();
    else set({ state: null, match: null, page: null });
});
const find = () => finding.ask({
    title: word('findTitle'), action: word('find'), body: word('findBody'),
    held: span.value,
    fields: [{ key: 'from', type: 'date', label: word('from'), required: true }, { key: 'to', type: 'date', label: word('to'), required: true }],
    send: (body) => api.findMatches(id.value, body), said: '',
});
const paired = () => {
    reload();
    set({ state: null, page: null });
};
</script>

<template>
  <GroupPage :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="decides" size="sm" variant="primary" @click="find">{{ word('find') }}</UiButton>
    </template>

    <NothingYet v-if="!may.see_figures" :text="t('consolidation.noFigures')" />
    <template v-else>
      <p v-if="one" class="only"><button type="button" class="link" @click="clear">{{ word('showAll') }}</button></p>
      <template v-else>
        <SegmentedTabs :model-value="state" :options="states" :aria-label="word('state')" class="states" @update:model-value="set({ state: $event === 'candidate' ? null : $event, page: null })" />
        <FilterBar>
          <UiField :label="word('company')" :for-id="`${field}-company`"><UiSelect :id="`${field}-company`" :model-value="filters.company_id" :options="companies" @update:model-value="set({ company_id: $event, page: null })" /></UiField>
          <UiField :label="word('from')" :for-id="`${field}-from`"><UiInput :id="`${field}-from`" type="date" :model-value="state === ALONE ? span.from : filters.from" @update:model-value="set({ from: $event, page: null })" /></UiField>
          <UiField :label="word('to')" :for-id="`${field}-to`"><UiInput :id="`${field}-to`" type="date" :model-value="state === ALONE ? span.to : filters.to" @update:model-value="set({ to: $event, page: null })" /></UiField>
        </FilterBar>
      </template>

      <LoneDocuments v-if="state === ALONE && !one" :span="span" :company="filters.company_id" @paired="paired" />
      <ResourceState v-else :resource="listed" :rows="7">
        <div v-if="rows.length > 0" class="matches">
          <p v-if="columns[0].key === 'tick' && rows.length > 1" class="all">
            <label><input type="checkbox" class="tick" :checked="ticked.length === rows.length" @change="tickAll($event.target.checked)" /> {{ word('chooseAll') }}</label>
          </p>
          <div class="framed">
            <DataTable :columns="columns" :rows="rows">
              <template #cell-tick="{ row }"><input type="checkbox" class="tick" :checked="ticked.includes(row.id)" :aria-label="word('chooseOne', { name: row.sold?.name ?? '' })" @change="tick(row, $event.target.checked)" /></template>
              <template #cell-sold="{ value }"><DocumentCell :document="value" /></template>
              <template #cell-bought="{ value }"><DocumentCell :document="value" /></template>
              <template #cell-difference="{ value }"><AmountCell v-if="value" :metric="value" signed /><span v-else class="aside">{{ word('noDifference') }}</span></template>
              <template #cell-basis="{ row }">
                <span>{{ said(row.basis, locale) }}</span>
                <span v-for="remark in row.remarks" :key="remark.code" class="aside" :class="{ 'aside--open': remark.code === 'changed_since' }">{{ said(remark, locale) }}</span>
                <span v-if="row.decided_by" class="aside">{{ isolateFigures(word('decidedBy', { name: asWritten(row.decided_by), on: formatDate(row.decided_at, locale) })) }}</span>
                <span v-if="row.decision_note" class="aside"><bdi>{{ row.decision_note }}</bdi></span>
              </template>
              <template #cell-act="{ row }">
                <span class="acts">
                  <StatusChip v-if="one" :tone="MATCH_TONES[row.state.code]" :label="said(row.state, locale)" />
                  <template v-if="decides">
                    <UiButton v-if="row.state.code !== 'verified' || !row.counts" size="sm" :disabled="busy" @click="decide(row, 'verified')">{{ word('verify') }}</UiButton>
                    <UiButton v-if="row.state.code === 'candidate'" size="sm" variant="ghost" :disabled="busy" @click="refuse([row.id])">{{ word('refuse') }}</UiButton>
                    <UiButton v-if="row.state.code !== 'candidate'" size="sm" variant="ghost" :disabled="busy" @click="decide(row, 'candidate')">{{ word('undo') }}</UiButton>
                  </template>
                </span>
              </template>
            </DataTable>
          </div>
          <TablePager v-if="meta?.last_page > 1" :meta="meta" :per-page-options="[meta.per_page]" @page="set({ page: $event })" />
        </div>
        <NothingYet v-else :text="word(`none.${state}`)"><UiButton v-if="decides && state === 'candidate'" size="sm" @click="find">{{ word('find') }}</UiButton></NothingYet>
      </ResourceState>

      <RefusalNote :reasons="[...refusals, ...leftSaid]" />
      <div v-if="ticked.length > 0" class="hand" role="status">
        <p>{{ isolateFigures(tn('consolidation.matches.ticked', ticked.length, { n: number(ticked.length) })) }}</p>
        <UiButton size="sm" :disabled="busy" @click="refuse(ticked)">{{ word('refuse') }}</UiButton>
        <UiButton size="sm" variant="primary" :loading="busy" @click="verifyTicked">{{ word('verify') }}</UiButton>
      </div>
    </template>
    <LegalDialog :dialog="finding" />
    <LegalDialog :dialog="refuseDialog" />
  </GroupPage>
</template>

<style scoped>
.states { align-self: flex-start; }
.only, .all { margin: 0; font-size: 13.5px; color: var(--text-muted); }
.all label { display: inline-flex; align-items: center; gap: 8px; min-height: 32px; cursor: pointer; }
.link { min-height: 32px; padding: 0; border: 0; background: none; font: inherit; font-weight: 600; color: var(--brand-ink); cursor: pointer; }
.link:hover { text-decoration: underline; }
.matches { display: grid; gap: 10px; }
.tick { width: 18px; height: 18px; accent-color: var(--brand-500); }
.aside { display: block; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
.aside--open { font-weight: 600; color: var(--warning-text); }
.acts { display: inline-flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 6px; }
.hand {
    position: sticky;
    inset-block-end: 12px;
    z-index: 1;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    padding: 10px 14px;
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
}
.hand p { flex: 1 1 12rem; margin: 0; font-size: 14px; font-weight: 600; color: var(--text); }
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
}
</style>
