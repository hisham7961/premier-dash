<script setup>
/*
 * One comparison of a legal entity's past periods with the rules of their own dates: what differed or
 * is not on record, and which periods could not be compared and why.
 *
 * The tax on sales goes forward a few periods at a time, only while somebody who may do so is looking
 * at it. Everything else is carried by the server, which is asked how far it is.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import AskDialog from '../../components/legal/audit/AskDialog.vue';
import DataTable from '../../components/DataTable.vue';
import DutiesByYear from '../../components/legal/audit/DutiesByYear.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureStrip from '../../components/FigureStrip.vue';
import FinishRequest from '../../components/legal/audit/FinishRequest.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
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
import { useFollowing, useNamedBooks } from '../../composables/useBooks.js';
import { useEntityResource, useRecordId } from '../../composables/useLegalScope.js';
import { useI18n } from '../../i18n/index.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { byReason, counted, inLanguage, notComparedLine, periodNames, saidByAll, STANDS_TONES, timeLines } from '../../lib/legalAudit.js';
import { inOneLine } from '../../lib/legalDuty.js';

/** Said by the periods themselves, each with its reason, under what was not compared. */
const SAID_BY_THE_PERIODS = ['period_precedes_mirrored_history', 'period_precedes_formation'];

const { t, tn, locale } = useI18n();
const route = useRoute();
const { entityId } = useNamedBooks();
const id = useRecordId('run');

const resource = useEntityResource((entity, signal) => api.comparison(entity, id.value, {}, signal), () => id.value);
const run = computed(() => resource.data.value?.data ?? null);
const meta = computed(() => resource.data.value?.meta ?? {});
const isOfDuties = computed(() => run.value?.subject === 'duties');

const number = (value) => formatNumber(value, { locale: locale.value });
const words = (of, key) => inLanguage(locale.value, of?.[key], of?.[`${key}_ar`]);
const period = computed(() => (run.value === null ? null : periodNames(run.value, { t, locale: locale.value })));

/* ── Going forward ─────────────────────────────────────────────────────────────────────── */

const act = useAct();
const going = ref(false);
const progress = ref(null);
let left = false;

const counts = computed(() => progress.value ?? run.value?.period_counts ?? null);
const settled = computed(() => (counts.value === null ? 0 : counts.value.total - counts.value.not_attempted));
const unfinished = computed(() => run.value?.state === 'open' && counts.value.not_attempted > 0);

useFollowing(resource, () => run.value?.is_carried && run.value.state === 'open' && !run.value.waits_for_somebody);

/** Who sees to it that it goes on, and how long it takes, of one that no page carries. */
const meanwhile = computed(() => (run.value?.is_carried
    ? [t(`legal.audit.law.${run.value.waits_for_somebody ? 'waits' : 'goesOnAlone'}`), ...timeLines(run.value, { t, tn })]
    : []));
const asksForSomebody = computed(() => meta.value.may?.run && (!run.value.is_carried || run.value.waits_for_somebody));

async function carryOn() {
    going.value = true;

    await act.run(async () => {
        if (run.value.is_carried) {
            await api.continueComparison(entityId.value, id.value);

            return;
        }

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
    if (now && !before && route.query.going && !now.is_carried && unfinished.value && meta.value.may?.run) carryOn();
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
        ? [
            ['tax_recorded', 'col.recorded'], ['tax_estimated', 'col.byRule'], ['difference', 'col.difference'],
            ['purchases_base', 'law.purchases'], ['purchases_without_a_country', 'law.purchasesWithoutACountry'],
        ]
            .filter(([figure]) => findings.value.some((row) => row.figures?.[figure] !== undefined))
            .map(([figure, label]) => ({ key: figure, figure, label: t(`legal.audit.${label}`), numeric: true }))
        : []),
]);

/* ── How a tax stood that no finding is about ──────────────────────────────────────────── */

/** A period that was not compared gives its reason where it is listed. What another of its lines lacks is said here. */
const taxes = computed(() => (run.value?.periods ?? []).flatMap(({ key, state, reason, compared }) => (compared?.taxes ?? [])
    .filter((line) => state === 'examined' || line.reason?.en !== reason)
    .map((line) => ({ ...line, period: key }))));

/** The company and the place a line is about, where the comparison is about more than one. */
const several = computed(() => new Set(taxes.value.map(({ company, jurisdiction }) => `${company?.id}/${jurisdiction?.id}`)).size > 1);
const about = ({ company, jurisdiction }) => (several.value ? inOneLine([company?.name, words(jurisdiction, 'name')], locale.value) : '');
const lineOf = (finding) => taxes.value.find(({ period: key, company, jurisdiction }) => finding.affected_periods.includes(key)
    && company?.id === finding.evidence?.[0]?.company_id && jurisdiction?.id === finding.evidence?.[0]?.jurisdiction_id) ?? {};

function restOf(line) {
    if (line.reason) return line.reason;
    if (line.stands !== 'on_record') return null;
    if (line.beside === null) return { en: t('legal.audit.law.nothingAsked') };

    return { en: t(`legal.audit.law.beside.${line.beside}`) };
}

const rest = computed(() => byReason(taxes.value.map((line) => ({ ...line, reason: restOf(line)?.en, reason_ar: restOf(line)?.ar })).filter(({ reason }) => reason), locale.value)
    .map((group) => ({ ...group, names: group.rows.map((line) => inOneLine([period.value(line.period), about(line)], locale.value)) })));

/* ── What the law of each year asked for ───────────────────────────────────────────────── */

const standing = computed(() => {
    const total = {};

    for (const { compared } of run.value?.periods ?? []) {
        for (const [state, how] of Object.entries(compared?.counts ?? {})) total[state] = (total[state] ?? 0) + how;
    }

    return total;
});
const strip = computed(() => ['not_met', 'after_its_day', 'not_settled', 'on_record'].map((state) => ({
    key: state, label: t(`legal.audit.law.stands.${state}`), metric: counted(standing.value[state] ?? 0), kind: 'count',
    tone: state === 'on_record' ? null : STANDS_TONES[state],
})));

/* ── What it reached ───────────────────────────────────────────────────────────────────── */

const notCompared = computed(() => byReason(run.value?.not_checked ?? [], locale.value)
    .map((group) => ({ ...group, names: group.rows.map((row) => period.value(row.period_key)) })));

const short = computed(() => (counts.value === null ? null : notComparedLine(counts.value, { tn, locale: locale.value })));

/** Words for the figure of a comparison of duties while there is none. */
const instead = computed(() => {
    if (!isOfDuties.value || counts.value.examined > 0) return null;

    return (unfinished.value ? null : short.value) ?? t('legal.audit.law.noneYet');
});

/** What this reader is not shown and no finding says so of itself. */
const keptBack = computed(() => (run.value?.withheld ?? [])
    .filter(({ what }) => what !== 'finding_figures' || withheld.value === null)
    .map((one) => words(one, 'reason')));

const scope = computed(() => (run.value === null ? [] : [
    t(`legal.audit.law.subject.${run.value.subject}`),
    t(`legal.audit.law.by.${run.value.period_frequency}`),
    run.value.formation_on_record === null
        ? t('legal.audit.law.noFormation')
        : t('legal.audit.law.formation', { date: formatDate(run.value.formation_on_record, locale.value) }),
    run.value.earliest_mirrored_document === null
        ? t('legal.audit.years.noRecord')
        : t('legal.audit.years.earliest', { date: formatDate(run.value.earliest_mirrored_document, locale.value) }),
    ...(run.value.is_carried && run.value.state !== 'open' ? timeLines(run.value, { t, tn }) : []),
].map(isolateFigures)));

const opened = ref(null);
const shown = computed(() => (run.value?.findings ?? []).find((row) => row.id === opened.value) ?? null);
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
        <UiButton v-if="asksForSomebody" size="sm" :loading="going" @click="carryOn">{{ t('legal.audit.law.carryOn') }}</UiButton>
        <p v-if="meanwhile.length > 0" class="going__quiet">{{ isolateFigures(meanwhile.join(' ')) }}</p>
      </div>
      <RefusalNote :reasons="act.refusals.value" />

      <LeadFigure
        :label="t(isOfDuties ? 'legal.audit.law.nothingShown' : 'legal.audit.law.lead')"
        :metric="counted(isOfDuties ? standing.nothing_on_record ?? 0 : counts.examined)"
        kind="count"
        :statement="instead"
      >
        <template v-if="short && short !== instead" #answer><p class="said">{{ isolateFigures(short) }}</p></template>
        <p class="days figures">{{ isolateFigures(formatDateRange(run.scope.from, run.scope.to, locale)) }}</p>
        <ul class="lines figures">
          <li v-for="line in scope" :key="line">{{ line }}</li>
        </ul>
      </LeadFigure>
      <FigureStrip v-if="isOfDuties && counts.examined > 0" :figures="strip" />

      <p class="standing">{{ t('legal.audit.notAnOpinion') }}</p>

      <DutiesByYear v-if="isOfDuties" :run="run" :entity="entityId" @finding="opened = $event" />
      <PageSection v-else-if="counts.examined > 0 || findings.length > 0" :title="t('legal.audit.found')" :subtitle="isolateFigures(overAll)" framed>
        <NothingFound v-if="findings.length === 0" :text="t('legal.audit.law.foundNone')" />
        <DataTable v-else :columns="columns" :rows="findings">
          <template #cell-period="{ row }">
            <button type="button" class="open" @click="opened = row.id">{{ row.affected_periods.map(period).join(locale === 'ar' ? '، ' : ', ') }}</button>
            <span v-if="about(lineOf(row))" class="about">{{ isolateFigures(about(lineOf(row))) }}</span>
          </template>
          <template #cell-type="{ row }">{{ said(row) }}</template>
          <template v-for="column in columns.filter((one) => one.figure)" :key="column.key" #[`cell-${column.key}`]="{ row }">
            <MoneyText v-if="row.figures?.[column.figure] !== undefined" :value="row.figures[column.figure]" :currency="row.currency" :decimals="row.currency_decimals" />
            <template v-else>—</template>
          </template>
        </DataTable>
      </PageSection>

      <PageSection v-if="rest.length > 0" :title="t('legal.audit.law.rest')" :subtitle="t('legal.audit.law.restNote')">
        <ReasonList :groups="rest" />
      </PageSection>
      <ListNotes :notes="keptBack" />

      <PageSection v-if="notCompared.length > 0" :title="t('legal.audit.law.notComparedTitle')" :subtitle="t('legal.audit.notMadeBody')">
        <ReasonList :groups="notCompared" />
      </PageSection>

      <ExplainNotes
        :title="t('legal.audit.about')"
        :notes="[
          isOfDuties && t('legal.audit.law.countsAsShown'),
          words(meta, 'law_in_force_note'),
          words(meta, 'not_an_audit_opinion'),
          words(meta, 'source_is_read_only'),
        ]"
      />

      <PeriodFinding
        :finding="shown"
        :entity="entityId"
        :name="period"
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
.going > .going__quiet { font-size: 13px; color: var(--text-muted); }
.said { margin: 8px 0 0; font-size: 14.5px; line-height: 1.7; color: var(--text-muted); }
.days { margin: 0 0 4px; font-size: 15px; font-weight: 600; color: var(--text); }
.lines { margin: 0; padding: 0; list-style: none; }
.standing { margin: 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.open { padding: 0; font: inherit; font-weight: 600; text-align: start; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.about { display: block; font-size: 12.5px; font-weight: 450; color: var(--text-muted); }
</style>
