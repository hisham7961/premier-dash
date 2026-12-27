<script setup>
/*
 * What waits for one person: the work given to them, the decisions they may take and the duties
 * they were asked to step in on.
 *
 * It keeps nothing of its own. A decision is taken on the approvals page and a duty is answered on
 * its own; only a piece of work is started, stopped and finished from here. What they were told
 * about the center and have not read stands beneath it.
 */
import WorkBehind from '../../components/workforce/shared/WorkBehind.vue';
import FirstFew from '../../components/FirstFew.vue';
import { computed, ref, watch } from 'vue';
import ActForm from '../../components/legal/ActForm.vue';
import CenterAlerts from '../../components/legal/work/CenterAlerts.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import FinishWork from '../../components/legal/work/FinishWork.vue';
import HandOver from '../../components/legal/work/HandOver.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import RecurringWork from '../../components/legal/work/RecurringWork.vue';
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
import { counted, said } from '../../lib/legalDuty.js';
import { byDue, DUE_STATES, STEP_STATES } from '../../lib/legalWork.js';
import { useAcrossEntities } from '../../composables/useAcrossEntities.js';
import { useAct } from '../../composables/useAct.js';
import { useAuthStore } from '../../stores/auth.js';
import { useFilterStore } from '../../stores/filters.js';
import { useI18n } from '../../i18n/index.js';
import { useNamedRow } from '../../composables/useNamedRow.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const selection = useFilterStore();

const list = useAcrossEntities((params, signal) => api.inbox(params, signal), ['entity', 'company', 'kind', 'due', 'state'], ['place']);
const { filters, answer } = list;

const items = computed(() => answer.value?.data ?? []);
const meta = computed(() => answer.value?.meta);
watch(meta, () => auth.heardWaiting(meta.value?.waiting));
const whose = computed(() => filters.value.entity === '' && list.entities.value.length > 0);

const lines = computed(() => DUE_STATES.filter((code) => meta.value.counts[code] > 0)
    .map((code) => isolateFigures(tn(`legal.inbox.count.${code}`, meta.value.counts[code]))));
/** Of what belongs to companies that are not chosen, only how much there is. */
const elsewhere = computed(() => (meta.value?.elsewhere > 0 ? isolateFigures(tn('legal.inbox.elsewhere', meta.value.elsewhere)) : null));

/* ── Narrowing it ──────────────────────────────────────────────────────────────────────── */

const menu = (all, rows) => [{ value: '', label: t(`legal.inbox.${all}`) }, ...(rows ?? []).map((row) => ({ value: row.code, label: said(row, locale.value) }))];
const kinds = computed(() => menu('anyKind', meta.value?.kinds));
const days = computed(() => menu('anyTime', meta.value?.due_states));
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

    <LeadFigure v-if="answer && meta.counts.total > 0" :label="t('legal.inbox.waiting')" :metric="counted(meta.counts.total)" kind="count">
      <ul class="lines figures"><li v-for="line in [...lines, elsewhere].filter(Boolean)" :key="line">{{ line }}</li></ul>
    </LeadFigure>

    <div v-if="answer && (meta.counts.total > 0 || list.narrowed.value > 0)" class="narrow">
      <FilterBar class="menus" :hidden="tuckedAway">
        <UiField v-if="list.entities.value.length > 0" :label="t('legal.frame.entity')" for-id="inbox-entity">
          <UiSelect id="inbox-entity" :model-value="filters.entity" :options="list.entities.value" @update:model-value="list.set({ entity: $event })" />
        </UiField>
        <UiField :label="t('legal.inbox.kind')" for-id="inbox-kind">
          <UiSelect id="inbox-kind" :model-value="filters.kind" :options="kinds" @update:model-value="list.set({ kind: $event })" />
        </UiField>
        <UiField :label="t('legal.inbox.due')" for-id="inbox-due">
          <UiSelect id="inbox-due" :model-value="filters.due" :options="days" @update:model-value="list.set({ due: $event })" />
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
      <button v-if="list.narrowed.value > 0" type="button" class="clear" @click="list.clear()">{{ t('legal.frame.clearFilters') }}</button>
    </div>

    <ResourceState :resource="list.resource" :rows="5">
      <p v-if="followed && !isThere" class="missing" role="status">{{ t('legal.inbox.notHere') }}</p>
      <StateBlock
        v-if="items.length === 0"
        state="empty"
        :title="t(meta.counts.total > 0 ? 'legal.inbox.noneMatch' : elsewhere ? 'legal.inbox.noneHere' : 'legal.inbox.none')"
        :body="meta.counts.total > 0 ? null : (elsewhere ?? t('legal.inbox.noneBody'))"
        :retryable="false"
      />
      <div v-else>
        <div class="waiting">
          <section v-for="group in byDue(items)" :key="group.code" class="waiting__group" :aria-label="said(group.words, locale)">
            <h2 class="waiting__name" :class="{ 'waiting__name--late': group.code === 'overdue' }">{{ said(group.words, locale) }}</h2>
            <FirstFew v-slot="{ rows: shown }" :rows="group.items" :most="group.code === 'overdue' ? group.items.length : 6" :named="group.items.findIndex(({ key }) => key === followed)" inset>
            <ul>
              <li v-for="item in shown" :id="item.key" :key="item.key">
                <WorkRow
                  :item="item"
                  :whose="whose"
                  :named="item.key === followed"
                  :busy="busy"
                  :refusals="refusedOn(item)"
                  @step="take(item, $event)"
                />
              </li>
            </ul>
            </FirstFew>
          </section>
        </div>
        <WorkBehind :tasks="items.filter((item) => String(item.key).startsWith('task:')).map(({ id, title }) => ({ id, title: saidIn(title, locale) }))" />
        <ListNotes :notes="cut" />
      </div>
    </ResourceState>

    <CenterAlerts v-if="meta?.alerts?.unread > 0" :alerts="meta.alerts" @changed="list.resource.load()" />

    <RecurringWork :entity="filters.entity" :may-write="auth.can('legal.manage_obligations')" />

    <ExplainNotes v-if="answer" :title="t('legal.inbox.howItWorks')" :notes="[t('legal.inbox.howDates'), t('legal.inbox.howLate'), t('legal.inbox.howStatus')]" />

    <ActForm
      :open="asking('stop')"
      :title="t('legal.inbox.stopTitle')"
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
.lines { margin: 0; padding: 0; list-style: none; }
.narrow { display: grid; gap: var(--space-1); justify-items: start; }
.menus { width: 100%; max-width: 62rem; }
.menus :deep(.filters__row > :first-child) { grid-column: auto; }
.clear { min-height: 32px; padding: 0; font: inherit; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); background: none; border: 0; cursor: pointer; }
.clear:hover { text-decoration: underline; }
.missing { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.subject { margin: 0; font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.waiting { background: var(--surface); border-radius: var(--radius-lg); overflow: hidden; }
.waiting__group + .waiting__group { border-block-start: 1px solid var(--border); }
.waiting__name { margin: 0; padding: var(--space-3) var(--space-4) 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-muted); }
.waiting__name--late { color: var(--danger-text); }
.waiting ul { margin: 0; padding: 0; list-style: none; }
.waiting li + li { border-block-start: 1px solid var(--border); }
@media (min-width: 720px) {
    .waiting__name { padding-inline: var(--space-5); }
}
</style>
