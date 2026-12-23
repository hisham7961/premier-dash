<script setup>
/*
 * One comparison of a legal entity's past tax periods with the rules of their own dates: what
 * differed, and which periods could not be compared and why.
 *
 * It goes forward a few periods at a time, only while somebody who may do so is looking at it.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AskDialog from '../../components/legal/audit/AskDialog.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FinishRequest from '../../components/legal/audit/FinishRequest.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingFound from '../../components/legal/audit/NothingFound.vue';
import PageSection from '../../components/PageSection.vue';
import PeriodFinding from '../../components/legal/audit/PeriodFinding.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import ReasonList from '../../components/legal/audit/ReasonList.vue';
import RecordState from '../../components/legal/RecordState.vue';
import RefusalNote from '../../components/legal/RefusalNote.vue';
import UiButton from '../../components/UiButton.vue';
import { audit as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { useAct } from '../../composables/useAct.js';
import { useNamedBooks } from '../../composables/useBooks.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { byReason, counted, inLanguage, notComparedLine, periodLabel, saidByAll } from '../../lib/legalAudit.js';

/** Said by the periods themselves, each with its reason, under what was not compared. */
const SAID_BY_THE_PERIODS = ['period_precedes_mirrored_history', 'period_precedes_formation'];

const { t, tn, locale } = useI18n();
const route = useRoute();
const { entityId } = useNamedBooks();
const id = useRecordId('run');

const resource = useEntityResource((entity, signal) => api.comparison(entity, id.value, signal), () => id.value);
const run = computed(() => resource.data.value?.data ?? null);
const meta = computed(() => resource.data.value?.meta ?? {});

const number = (value) => formatNumber(value, { locale: locale.value });
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);
const period = (key) => periodLabel(key, { t, locale: locale.value });

/* ── Going forward ─────────────────────────────────────────────────────────────────────── */

const act = useAct();
const going = ref(false);
const progress = ref(null);
let left = false;

const counts = computed(() => progress.value ?? run.value?.period_counts ?? null);
const settled = computed(() => (counts.value === null ? 0 : counts.value.total - counts.value.not_attempted));
const unfinished = computed(() => run.value?.state === 'open' && counts.value.not_attempted > 0);

async function carryOn() {
    going.value = true;

    await act.run(async () => {
        while (!left && unfinished.value) {
            const { data } = await api.continueComparison(entityId.value, id.value);
            progress.value = data.period_counts;
            if (data.state !== 'open') break;
        }
    });

    going.value = false;
    if (!left) {
        await resource.load();
        progress.value = null;
    }
}

// Straight from being asked for. Opened any other way, it waits for somebody to say so.
watch(run, (now, before) => {
    if (now && !before && route.query.going && unfinished.value && meta.value.may?.run) carryOn();
});
onBeforeUnmount(() => { left = true; });

/* ── What it says ──────────────────────────────────────────────────────────────────────── */

const findings = computed(() => (run.value?.findings ?? []).filter((row) => !SAID_BY_THE_PERIODS.includes(row.finding_type)));
const withheld = computed(() => findings.value.find((row) => row.figures_state === 'not_permitted') ?? null);

const said = (row) => t(`legal.audit.law.type.${row.finding_type}`);
const saidOnce = computed(() => saidByAll(findings.value, said));

/** What holds for every one of them: what was found, and why no amount is shown. */
const overAll = computed(() => [
    saidOnce.value && t('legal.audit.each', { said: saidOnce.value }),
    withheld.value && words(withheld.value, 'figures_reason'),
].filter(Boolean).join(' ') || null);

const columns = computed(() => [
    { key: 'period', label: t('legal.audit.col.period'), primary: true },
    ...(saidOnce.value === null ? [{ key: 'type', label: t('legal.audit.finding.one'), prose: true }] : []),
    ...(withheld.value === null
        ? [['recorded', 'tax_recorded'], ['byRule', 'tax_estimated'], ['difference', 'difference']]
            .filter(([, figure]) => findings.value.some((row) => row.figures?.[figure] !== undefined))
            .map(([key, figure]) => ({ key, figure, label: t(`legal.audit.col.${key}`), numeric: true }))
        : []),
]);

const notCompared = computed(() => byReason(run.value?.not_checked ?? [], locale.value)
    .map((group) => ({ ...group, names: group.rows.map((row) => period(row.period_key)) })));

const short = computed(() => (counts.value === null ? null : notComparedLine(counts.value, { tn, locale: locale.value })));

const scope = computed(() => (run.value === null ? [] : [
    t(`legal.audit.law.by.${run.value.period_frequency}`),
    run.value.formation_on_record === null
        ? t('legal.audit.law.noFormation')
        : t('legal.audit.law.formation', { date: formatDate(run.value.formation_on_record, locale.value) }),
    run.value.earliest_mirrored_document === null
        ? t('legal.audit.years.noRecord')
        : t('legal.audit.years.earliest', { date: formatDate(run.value.earliest_mirrored_document, locale.value) }),
].map(isolateFigures)));

const opened = ref(null);
const shown = computed(() => findings.value.find((row) => row.id === opened.value) ?? null);
const askingAbout = ref(null);

function asked() {
    askingAbout.value = null;
    resource.load();
}

/** The work of one request that is being finished. */
const finishing = ref(null);

function finished() {
    finishing.value = null;
    resource.load();
}
</script>

<template>
  <LegalPage :title="t('legal.audit.view.periods')" :subtitle="t('legal.audit.law.leadNote')" whose :within="{ label: t('legal.audit.law.runs') }">
    <RecordState :resource="resource" :title="t('legal.audit.law.notHere')" :body="t('legal.audit.law.notHereBody')">
      <div v-if="unfinished" class="going" role="status">
        <p>{{ isolateFigures(t('legal.audit.law.progress', { done: number(settled), total: number(counts.total) })) }}</p>
        <ProgressBar :percent="(100 * settled) / counts.total" :height="6" />
        <UiButton v-if="meta.may?.run" size="sm" :loading="going" @click="carryOn">{{ t('legal.audit.law.carryOn') }}</UiButton>
      </div>
      <RefusalNote :reasons="act.refusals.value" />

      <LeadFigure :label="t('legal.audit.law.lead')" :metric="counted(counts.examined)" kind="count">
        <template v-if="short" #answer><p class="said">{{ isolateFigures(short) }}</p></template>
        <p class="days figures">{{ isolateFigures(formatDateRange(run.scope.from, run.scope.to, locale)) }}</p>
        <ul class="lines figures">
          <li v-for="line in scope" :key="line">{{ line }}</li>
        </ul>
      </LeadFigure>

      <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

      <PageSection v-if="counts.examined > 0 || findings.length > 0" :title="t('legal.audit.found')" :subtitle="isolateFigures(overAll)" framed>
        <NothingFound v-if="findings.length === 0" :text="t('legal.audit.law.foundNone')" />
        <DataTable v-else :columns="columns" :rows="findings">
          <template #cell-period="{ row }">
            <button type="button" class="open" @click="opened = row.id">{{ row.affected_periods.map(period).join(locale === 'ar' ? '، ' : ', ') }}</button>
          </template>
          <template #cell-type="{ row }">{{ said(row) }}</template>
          <template v-for="column in columns.filter((one) => one.figure)" :key="column.key" #[`cell-${column.key}`]="{ row }">
            <MoneyText v-if="row.figures?.[column.figure] !== undefined" :value="row.figures[column.figure]" :currency="row.currency" :decimals="row.currency_decimals" />
            <template v-else>—</template>
          </template>
        </DataTable>
      </PageSection>

      <PageSection v-if="notCompared.length > 0" :title="t('legal.audit.law.notComparedTitle')" :subtitle="t('legal.audit.notMadeBody')">
        <ReasonList :groups="notCompared" />
      </PageSection>

      <ExplainNotes
        :title="t('legal.audit.about')"
        :notes="[
          words(meta, 'law_in_force_note'),
          words(meta, 'not_an_audit_opinion'),
          words(meta, 'source_is_read_only'),
        ]"
      />

      <PeriodFinding
        :finding="shown"
        :entity="entityId"
        :may-ask="meta.may?.act === true"
        @close="opened = null"
        @ask="askingAbout = opened; opened = null"
        @finish="finishing = $event; opened = null"
        @changed="resource.load()"
      />
      <AskDialog
        :open="askingAbout !== null"
        :ask="(payload) => api.askAboutPeriod(entityId, askingAbout, payload)"
        @close="askingAbout = null"
        @asked="asked"
      />
      <FinishRequest :task="finishing" :entity="entityId" @close="finishing = null" @done="finished" />
    </RecordState>
  </LegalPage>
</template>

<style scoped>
.going {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: center;
    gap: 8px 16px;
    padding: 12px 16px;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.going p { grid-column: 1; margin: 0; font-size: 14px; line-height: 1.7; }
.going > .bar { grid-column: 1; grid-row: 2; }
.going > .btn { grid-column: 2; grid-row: 1 / span 2; }
.said { margin: 8px 0 0; font-size: 14.5px; line-height: 1.7; color: var(--text-muted); }
.days { margin: 0 0 4px; font-size: 15px; font-weight: 600; color: var(--text); }
.lines { margin: 0; padding: 0; list-style: none; }
.standing { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.open { padding: 0; font: inherit; font-weight: 600; text-align: start; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
</style>
