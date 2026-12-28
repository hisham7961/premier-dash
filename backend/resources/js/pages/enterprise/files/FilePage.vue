<script setup>
/* One file: what it holds, what has to be settled or confirmed, its first lines as they will be taken in, and the way in and back. */
import { computed, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FileShape from '../../../components/enterprise/files/FileShape.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import UiSelect from '../../../components/UiSelect.vue';
import UiTextArea from '../../../components/UiTextArea.vue';
import { TONES, isFigure, isUnderWay, readable } from '../../../lib/enterprise/files.js';
import { formatDate, formatDateRange, formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { useAct } from '../../../composables/useAct.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useUiStore } from '../../../stores/ui.js';
import { useI18n } from '../../../i18n/index.js';

const { t, tn, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const named = (one) => (one ? inLanguage(locale.value, one.name, one.name_ar) : null);
const said = (one) => inLanguage(locale.value, one.text, one.text_ar);
const number = (value) => formatNumber(value, { locale: locale.value });
const center = useEnterpriseApi();
const ui = useUiStore();
const at = `/files/${useRoute().params.id}`;

const read = useEnterpriseResource((ask) => ask(at));
/** What an act answered with stands for the file until it is read again. */
const answered = ref(null);
watch(read.data, () => { answered.value = null; });
const file = computed(() => (answered.value ?? read.data.value)?.data ?? null);
useWhileUnderWay(() => isUnderWay(file.value), () => read.load(), 3000);

const { busy, refusals, run } = useAct();
const doing = async (act, done = null) => { if (await run(async () => { answered.value = await act(); }) && done) ui.toast(done, 'success'); };

const may = (act) => file.value.may.includes(act);
const levels = computed(() => ['stops', 'asks', 'says'].map((level) => ({ level, findings: file.value.findings.filter((one) => one.level === level) })).filter(({ findings }) => findings.length > 0));
const asks = computed(() => file.value.findings.filter(({ level }) => level === 'asks'));
const confirmed = ref([]);
const because = ref('');
const given = reactive({});
watch(() => file.value?.digest, () => { confirmed.value = []; });
watch(() => file.value?.given, (now) => { Object.assign(given, now); }, { immediate: true });

const kinds = useEnterpriseResource((ask) => ask('/files'), { ready: () => file.value?.shape != null });
const showsShape = ref(false);
const needsShape = computed(() => file.value.may.includes('shape') && (showsShape.value || file.value.findings.some(({ code }) => ['shape_needed', 'headings_changed'].includes(code))));

const again = (body) => doing(() => center.put(at, body));
const confirmShape = (body) => doing(async () => { const answer = await center.put(`${at}/shape`, { ...body, ...(file.value.shape.used ? { instead: file.value.shape.used.id } : {}) }); showsShape.value = false; return answer; }, t('enterprise.files.shape.confirmed'));
const take = () => doing(() => center.post(`${at}/take`, { digest: file.value.digest, acknowledged: confirmed.value, ...(asks.value.length > 0 ? { because: because.value } : {}) }));
const letGo = () => doing(() => center.delete(at), word('letGoSaid'));
const mayTake = computed(() => asks.value.every(({ code }) => confirmed.value.includes(code)) && (asks.value.length === 0 || because.value.trim() !== ''));

const dialog = useDialog((answer) => { answered.value = answer; });
const undo = () => dialog.ask({
    title: word('undoTitle', { name: file.value.name }), body: word('undoBody'), action: word('undo'), danger: true, said: null,
    fields: [{ key: 'because', type: 'long', required: true, label: word('undoWhy') }], send: (body) => center.post(`${at}/undo`, body),
});

const facts = computed(() => {
    const { source, kind, format, from, to, account, looked, taken, undone, because: why, undone_because: whyBack } = file.value;
    const who = (one) => word('by', { name: one.by ?? '', when: formatDateTime(one.at, locale.value) });

    return [
        [word('about'), source?.name], [word('holds'), named(kind)], [word('format'), named(format)],
        [word('days'), from === null ? null : from === to ? formatDate(from, locale.value) : formatDateRange(from, to, locale.value)], [word('account'), account],
        [word('brought'), looked && who(looked)], [word('taken'), taken && who(taken)], [word('because'), why], [word('undone'), undone && who(undone)], [word('undoWhy'), whyBack],
    ].filter(([, value]) => value);
});
const COUNTS = ['read', 'fresh', 'changed', 'same', 'older', 'refused', 'gone'];
const counts = computed(() => (['looked', 'looking'].includes(file.value.state.key)
    ? (file.value.seen === null ? [] : [['read', file.value.seen.read], ['same', file.value.seen.there], ['refused', file.value.seen.refused]])
    : COUNTS.map((key) => [key, file.value.rows[key]])).filter(([key, count]) => key === 'read' || count > 0));

const statementColumns = computed(() => ['statement', 'days', 'opening', 'booked', 'closing', 'fits'].map((key) => ({ key, label: word({ booked: 'moved', fits: 'findings' }[key] ?? key), primary: key === 'statement', align: ['opening', 'closing', 'booked'].includes(key) ? 'end' : undefined })));
const statements = computed(() => file.value.statements.map((one, id) => ({ id, ...one })));
const sampleColumns = computed(() => [{ key: 'line', label: word('line') }, ...file.value.sample.columns.map((column, place) => ({ ...column, label: named(column), primary: place === 0, align: isFigure(column) ? 'end' : undefined }))]);
const sampleRows = computed(() => file.value.sample.rows.map(({ line, values }) => ({ id: line, line, ...values })));
const wordsOf = ({ words }) => words.map((one) => ({ value: one.key, label: named(one) }));
</script>

<template>
  <ResourceState v-if="file === null" :resource="read" page />
  <EnterprisePage v-else :title="file.name" :subtitle="named(file.source)" :whose="file.name">
    <template #actions>
      <StatusChip :tone="TONES[file.state.key] ?? 'neutral'" :label="named(file.state)" />
      <UiButton v-if="may('undo')" variant="danger-quiet" @click="undo">{{ word('undo') }}</UiButton>
    </template>

    <div class="file" aria-live="polite">
      <AlertBanner v-if="isUnderWay(file)" tone="info" :body="word(`working.${file.state.key}`)" />
      <AlertBanner v-else-if="file.why" :tone="file.state.key === 'stopped' ? 'danger' : 'info'" :body="said(file.why)" />
      <AlertBanner v-if="!file.may_read" tone="info" :body="word('notYours')" />
      <AlertBanner v-if="refusals.length > 0" tone="danger"><p v-for="line in refusals" :key="line" class="line">{{ line }}</p></AlertBanner>

      <dl class="facts"><div v-for="[label, value] in facts" :key="label"><dt>{{ label }}</dt><dd><bdi>{{ value }}</bdi></dd></div></dl>
      <dl v-if="counts.length > 0" class="counts"><div v-for="[key, count] in counts" :key="key"><dt>{{ word(`rows.${key}`) }}</dt><dd>{{ number(count) }}</dd></div></dl>

      <PageSection v-for="{ level, findings } in levels" :key="level" :title="word(level)">
        <ul class="findings" :class="`is-${level}`">
          <li v-for="one in findings" :key="one.code + one.text">
            <label v-if="level === 'asks' && may('take')" class="ask"><input v-model="confirmed" type="checkbox" :value="one.code" /><span>{{ said(one) }}</span></label>
            <template v-else>{{ said(one) }}</template>
          </li>
        </ul>
      </PageSection>

      <PageSection v-if="file.accounts.length > 1 && file.state.key === 'looked'" :title="word('accounts')">
        <div class="acts"><UiButton v-for="one in file.accounts" :key="one.account ?? ''" :disabled="busy || one.account === null" @click="again({ account: one.account })">{{ one.hint ? word('accountEnding', { hint: one.hint }) : word('unknownAccount') }} <bdi v-if="one.currency">{{ one.currency }}</bdi></UiButton></div>
      </PageSection>

      <FileShape v-if="needsShape && file.table !== null && kinds.data.value" :file="file" :kinds="kinds.data.value.data.kinds" :busy="busy" @look="again" @confirm="confirmShape" />
      <div v-else-if="may('shape') && file.table !== null && kinds.data.value" class="acts"><UiButton size="sm" @click="showsShape = true">{{ t('enterprise.files.shape.title') }}</UiButton></div>

      <PageSection v-if="file.asked.length > 0 && file.state.key === 'looked' && !needsShape" :title="word('given')">
        <form class="given" @submit.prevent="again({ given: { ...given } })">
          <UiField v-for="one in file.asked" :key="one.key" :label="named(one)" :for-id="`given-${one.key}`">
            <UiSelect v-if="one.type === 'one_of'" :id="`given-${one.key}`" v-model="given[one.key]" :placeholder="t('enterprise.files.shape.choose')" :options="wordsOf(one)" />
            <UiInput v-else :id="`given-${one.key}`" v-model="given[one.key]" :type="one.type === 'day' ? 'date' : 'text'" :numeric="isFigure(one)" />
          </UiField>
          <UiButton type="submit" :loading="busy">{{ word('lookAgain') }}</UiButton>
        </form>
      </PageSection>

      <PageSection v-if="statements.length > 0" :title="word('statements')">
        <DataTable :columns="statementColumns" :rows="statements" framed>
          <template #cell-statement="{ row }"><bdi>{{ row.statement ?? number(row.id + 1) }}</bdi></template>
          <template #cell-days="{ row }">{{ row.from === null ? '' : formatDateRange(row.from, row.to, locale) }}</template>
          <template #cell-opening="{ row }"><bdi v-if="row.opening" dir="ltr">{{ row.opening.amount }} {{ row.currency }}</bdi></template>
          <template #cell-booked="{ row }">{{ number(row.booked) }}<span v-if="row.pending > 0" class="under">{{ tn('enterprise.files.file.pending', row.pending) }}</span></template>
          <template #cell-closing="{ row }"><bdi v-if="row.closing" dir="ltr">{{ row.closing.amount }} {{ row.currency }}</bdi></template>
          <template #cell-fits="{ row }"><StatusChip :tone="row.fits === null ? 'neutral' : row.fits ? 'positive' : 'danger'" :label="word(row.fits === null ? 'fitsUnknown' : row.fits ? 'fits' : 'fitsNot')" /></template>
        </DataTable>
      </PageSection>

      <PageSection v-if="file.sample !== null && file.sample.rows.length > 0" :title="word('sample')" :subtitle="word('sampleHidden')">
        <DataTable :columns="sampleColumns" :rows="sampleRows" framed>
          <template v-for="column in file.sample.columns" :key="column.key" #[`cell-${column.key}`]="{ row }"><bdi :dir="isFigure(column) ? 'ltr' : undefined" class="value">{{ readable(row[column.key], column, locale, t) }}</bdi></template>
        </DataTable>
      </PageSection>

      <PageSection v-if="file.seen !== null && file.seen.lines.length > 0" :title="word('refused')" :subtitle="file.seen.refused > file.seen.lines.length ? word('refusedMore', { n: number(file.seen.lines.length), all: number(file.seen.refused) }) : null">
        <ul class="findings"><li v-for="one in file.seen.lines" :key="`${one.line}-${one.field?.name}`"><b>{{ word('line') }} {{ number(one.line) }}</b> <template v-if="one.field">{{ named(one.field) }}: </template>{{ said(one) }}</li></ul>
      </PageSection>

      <div v-if="may('take') || may('let_go')" class="decide">
        <UiField v-if="may('take') && asks.length > 0" :label="word('because')" :hint="word('becauseHint')" for-id="because" required><UiTextArea id="because" v-model="because" :rows="2" /></UiField>
        <div class="acts">
          <UiButton v-if="may('take')" variant="primary" :loading="busy" :disabled="!mayTake" @click="take">{{ word(file.state.key === 'stopped' ? 'continue' : 'take') }}</UiButton>
          <UiButton v-if="may('let_go')" :disabled="busy" @click="letGo">{{ word('letGo') }}</UiButton>
        </div>
        <p v-if="file.kept_until" class="t-body-sm quiet">{{ word('keptUntil', { when: formatDateTime(file.kept_until, locale) }) }}</p>
      </div>
    </div>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.file { display: grid; gap: var(--space-5); min-inline-size: 0; }
.file > * { min-inline-size: 0; }
.line { margin: 0; }
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0; }
.facts dt, .counts dt { font-size: var(--type-1); color: var(--text-muted); }
.facts dd { margin: var(--space-1) 0 0; font-size: var(--type-1); overflow-wrap: anywhere; }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-3) var(--space-6); margin: 0; padding-block: var(--space-4); border-block: 1px solid var(--border); }
.counts dd { margin: var(--space-1) 0 0; font-size: var(--type-4); font-weight: 500; font-variant-numeric: tabular-nums; }
.findings { list-style: none; margin: 0; padding: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.findings li { padding: var(--space-2) 0 var(--space-2); border-block-end: 1px solid var(--border); }
.is-stops li { border-inline-start: 3px solid var(--danger); padding-inline-start: var(--space-3); }
.is-asks li { border-inline-start: 3px solid var(--warning); padding-inline-start: var(--space-3); }
.ask { display: flex; gap: var(--space-2); align-items: start; cursor: pointer; min-block-size: 28px; }
.ask input { inline-size: 18px; block-size: 18px; margin-block-start: var(--space-1); flex: none; accent-color: var(--brand-ink); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.given { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-3); }
.given > :not(button) { flex: 1 1 200px; max-inline-size: 320px; }
.under { display: block; font-size: var(--type-1); color: var(--text-muted); }
.value { font-variant-numeric: tabular-nums; }
.decide { display: grid; gap: var(--space-3); padding-block-start: var(--space-4); border-block-start: 1px solid var(--border); }
.decide > :first-child:not(.acts) { max-inline-size: 640px; }
.quiet { margin: 0; color: var(--text-muted); }
</style>
