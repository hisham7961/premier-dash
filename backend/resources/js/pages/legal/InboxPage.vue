<script setup>
/*
 * What waits for one person: the work given to them, the decisions they may take and the duties
 * they were asked to step in on. The list leads, the late first; how many are late stands on the signal over it.
 *
 * It keeps nothing of its own. A decision is taken on the approvals page and a duty is answered on
 * its own; only a piece of work is started, stopped and finished from here. What they were told
 * about the center and have not read stands beneath it.
 */
import WorkBehind from '../../components/workforce/shared/WorkBehind.vue';
import { computed, ref, watch } from 'vue';
import Beads from '../../components/records/Beads.vue';
import ActForm from '../../components/legal/ActForm.vue';
import DueGroups from '../../components/legal/work/DueGroups.vue';
import CenterAlerts from '../../components/legal/work/CenterAlerts.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FinishWork from '../../components/legal/work/FinishWork.vue';
import HandOver from '../../components/legal/work/HandOver.vue';
import HeadFigure from '../../components/records/HeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import RecurringWork from '../../components/legal/work/RecurringWork.vue';
import Register from '../../components/layout/Register.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import WorkRow from '../../components/legal/work/WorkRow.vue';
import WorkTabs from '../../components/legal/work/WorkTabs.vue';
import { legalWork as api } from '../../api/endpoints.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, saidIn } from '../../lib/bilingual.js';
import { formatNumber } from '../../lib/format.js';
import { said } from '../../lib/legalDuty.js';
import { byDue, DUE_STATES, STEP_STATES } from '../../lib/legalWork.js';
import { useAcrossEntities } from '../../composables/useAcrossEntities.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { itIsTheirs } from '../../composables/useMayAct.js';
import { useNamedRow } from '../../composables/useNamedRow.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
itIsTheirs();
const auth = useAuthStore();
const selection = useFilterStore();

const list = useAcrossEntities((params, signal) => api.inbox(params, signal), ['entity', 'company', 'kind', 'due', 'state'], ['place']);
const { filters, answer } = list;

const items = computed(() => answer.value?.data ?? []);
const meta = computed(() => answer.value?.meta);
watch(meta, () => auth.heardWaiting(meta.value?.waiting));
const whose = computed(() => filters.value.entity === '' && list.entities.value.length > 0);

const total = computed(() => meta.value?.counts.total ?? 0);
const SOON = 'next_7_days';
/** The day it is due in is the narrowing worth a press: each time that holds something, with how much. */
const lenses = computed(() => [
    { key: 'any', label: t('legal.inbox.anyTime') },
    ...DUE_STATES.filter((code) => meta.value?.counts[code] > 0 || filters.value.due === code)
        .map((code) => ({ key: code, label: said(meta.value?.due_states?.find((one) => one.code === code) ?? { en: code, ar: code }, locale.value), held: code === 'overdue' || (code === SOON && soon.value) ? undefined : meta.value?.counts[code] })),
]);
/** What is asked of the reader, a bead for each: whether it is decisions or work that waits. One kind alone needs no drawing. */
const HUES = { decision: 'violet', task: 'sky', step_in: 'coral' };
const asked = computed(() => (meta.value?.kinds ?? []).map((one) => ({ key: one.code, name: said(one, locale.value), held: meta.value.counts[one.code] ?? 0, hue: HUES[one.code] ?? 'graphite' })).filter(({ held }) => held > 0));
const kind = computed({ get: () => filters.value.kind || null, set: (code) => list.set({ kind: code ?? '' }) });
/** How many the head counts: what is asked for by its day or its kind has a count of its own there, so all that waits keeps its own beside it. */
const held = computed(() => {
    const { due, kind: asksFor } = filters.value;
    const inView = items.value.length;
    if (cut.value.length > 0 || list.narrowed.value === 0) return total.value;

    return [due, asksFor].some((code) => code && meta.value.counts[code] === inView) ? total.value : inView;
});
/** What comes this week stands in the head under its own name. */
const soon = computed(() => (asked.value.length > 1 && meta.value?.counts[SOON] !== undefined ? { label: said(meta.value.due_states?.find(({ code }) => code === SOON) ?? {}, locale.value), metric: { state: 'ok', value: meta.value.counts[SOON] } } : null));
const late = computed(() => ({ key: 'overdue', lens: 'overdue', label: lenses.value.find(({ key }) => key === 'overdue')?.label ?? '', held: meta.value?.counts.overdue }));
/** Of what belongs to companies that are not chosen, only how much there is. */
const elsewhere = computed(() => (meta.value?.elsewhere > 0 ? isolateFigures(tn('legal.inbox.elsewhere', meta.value.elsewhere)) : null));

/* ── Narrowing it ──────────────────────────────────────────────────────────────────────── */

const menu = (all, rows) => [{ value: '', label: t(`legal.inbox.${all}`) }, ...(rows ?? []).map((row) => ({ value: row.code, label: said(row, locale.value) }))];
const kinds = computed(() => menu('anyKind', meta.value?.kinds));
const states = computed(() => menu('anyState', meta.value?.states));

/** Those chosen at the top of the page. One of them alone is no choice. */
const companies = computed(() => auth.companies.filter(({ id }) => selection.companies.includes(id)));
const tuckedAway = computed(() => ['state', 'company'].filter((name) => filters.value[name] !== '').length);

const cut = computed(() => (items.value.length === meta.value?.limit
    ? [t('legal.inbox.firstOnly', { shown: formatNumber(items.value.length, { locale: locale.value }), total: formatNumber(meta.value.counts.total, { locale: locale.value }) })]
    : []));

/* ── The one a link was about ──────────────────────────────────────────────────────────── */

const { named: followed, isThere } = useNamedRow('task', () => items.value.map(({ key }) => key));

/* ── Saying how far along it is ────────────────────────────────────────────────────────── */

const { busy, refusals, run, forget } = useAct();
/** The row being spoken of, and what about it. Stopping and finishing are asked about first. */
const doing = ref(null);
const asking = (step) => doing.value?.step === step;

/** The row that goes to somebody else. Everything on this page is the reader's own. */
const handing = computed(() => {
    if (!asking('handOn')) return null;
    const { id, what, entity, company, title } = doing.value.item;

    return { id, kind: what.code, entity: entity?.id, company: company?.id, title: said(title, locale.value), holder: auth.user?.id };
});

const say = (body = {}) => api.progress(doing.value.item.id, { state: STEP_STATES[doing.value.step], ...body });

async function take(item, step) {
    forget();
    doing.value = { item, step };
    if (step === 'start' || step === 'resume') await tell();
}

async function tell() {
    if (await run(() => say())) settled();
}

function finished() {
    useUiStore().toast(t('legal.inbox.isDone'), 'success');
    settled();
}

function settled() {
    doing.value = null;
    list.resource.load();
}

/** A refusal of something said without a question stands under its own row. */
const refusedOn = (item) => (doing.value?.item.key === item.key && (asking('start') || asking('resume')) ? refusals.value : []);
</script>

<template>
  <LegalPage :title="t('legal.inbox.title')" :subtitle="t('legal.inbox.subtitle')" :follows="['place']">
    <WorkTabs />

    <p v-if="followed && answer && !isThere" class="missing" role="status">{{ t('legal.inbox.notHere') }}</p>
    <Register
      v-if="answer && (total > 0 || list.narrowed.value > 0)"
      :label="t('legal.inbox.title')"
      :noun="t('legal.inbox.waiting')"
      :held="held"
      :notes="[elsewhere].filter(Boolean)"
      :exception="late.held > 0 ? late : null"
      :opening="asked.length > 1 ? 'corner' : 'band'"
      :lenses="lenses"
      :on="filters.due || 'any'"
      @lens="list.set({ due: $event === 'any' ? '' : $event })"
    >
      <template v-if="asked.length > 1" #drawing>
        <Beads v-model="kind" :label="t('legal.inbox.kind')" :groups="asked" picks :each="(n) => tn('records.eachBead', n)" />
      </template>
      <template v-if="soon" #second><HeadFigure :label="soon.label" :metric="soon.metric" kind="count" /></template>
      <template #bar>
        <FilterBar :clear="list.narrowed.value > 0 ? () => list.clear() : null" :hidden="tuckedAway">
          <UiField v-if="list.entities.value.length > 0" :label="t('legal.frame.entity')" for-id="inbox-entity">
            <UiSelect id="inbox-entity" :model-value="filters.entity" :options="list.entities.value" @update:model-value="list.set({ entity: $event })" />
          </UiField>
          <UiField :label="t('legal.inbox.kind')" for-id="inbox-kind">
            <UiSelect id="inbox-kind" :model-value="filters.kind" :options="kinds" @update:model-value="list.set({ kind: $event })" />
          </UiField>
          <template #more>
            <UiField :label="t('legal.inbox.state')" for-id="inbox-state">
              <UiSelect id="inbox-state" :model-value="filters.state" :options="states" @update:model-value="list.set({ state: $event })" />
            </UiField>
            <UiField v-if="companies.length > 1" :label="t('legal.inbox.company')" for-id="inbox-company">
              <UiSelect
                id="inbox-company"
                :model-value="filters.company"
                :options="[{ value: '', label: t('legal.inbox.everyCompany') }, ...companies.map(({ id, name }) => ({ value: String(id), label: name }))]"
                @update:model-value="list.set({ company: $event })"
              />
            </UiField>
          </template>
        </FilterBar>
      </template>
      <ResourceState :resource="list.resource" :rows="5">
        <StateBlock v-if="items.length === 0" state="empty" :title="t('legal.inbox.noneMatch')" :retryable="false" />
        <DueGroups v-else v-slot="{ item, state }" :groups="byDue(items)" :label="t('legal.inbox.title')" :named="followed" :notes="cut">
          <WorkRow :item="item" :whose="whose" :state="state" :named="item.key === followed" :busy="busy" :refusals="refusedOn(item)" @step="take(item, $event)" />
        </DueGroups>
      </ResourceState>
    </Register>
    <ResourceState v-else :resource="list.resource">
      <template #coming="{ state, closed, again }"><PageComing style="--coming-lead: 240px" :state="state" :told="closed" form="step" :rows="[160, 120]" @retry="again" /></template>
      <StateBlock state="empty" :title="t(elsewhere ? 'legal.inbox.noneHere' : 'legal.inbox.none')" :body="elsewhere ?? t('legal.inbox.noneBody')" :retryable="false" />
    </ResourceState>
    <WorkBehind v-if="items.length > 0" :tasks="items.filter((item) => String(item.key).startsWith('task:')).map(({ id, title }) => ({ id, title: saidIn(title, locale) }))" />

    <CenterAlerts v-if="meta?.alerts?.unread > 0" :alerts="meta.alerts" @changed="list.resource.load()" />

    <RecurringWork :entity="filters.entity" :may-write="auth.can('legal.manage_obligations')" />

    <ExplainNotes v-if="answer" :title="t('legal.inbox.howItWorks')" :notes="[t('legal.inbox.howDates'), t('legal.inbox.howLate'), t('legal.inbox.howStatus')]" />

    <ActForm
      :open="asking('stop')"
      :title="t('legal.inbox.stopTitle')"
      :about="asWritten(said(doing?.item.title, locale) ?? t('legal.calendar.withheld'))"
      :action="t('legal.inbox.step.stop')"
      :body="t('legal.inbox.stopBody')"
      :fields="[{ key: 'reason', type: 'long', label: t('legal.inbox.reason'), required: true }]"
      :send="say"
      @close="doing = null"
      @done="settled"
    />
    <FinishWork
      :open="asking('done')"
      :title="t('legal.inbox.doneTitle')"
      :action="t('legal.inbox.step.done')"
      :body="t('legal.inbox.doneBody')"
      :entity="doing?.item.entity?.id ?? null"
      :send="say"
      @close="doing = null"
      @done="finished"
    >
      <p class="subject"><bdi>{{ asWritten(said(doing?.item.title, locale) ?? t('legal.calendar.withheld')) }}</bdi></p>
    </FinishWork>
    <HandOver :work="handing" @close="doing = null" @done="settled" />
  </LegalPage>
</template>

<style scoped>
.missing { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.subject { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
</style>
