<script setup>
/*
 * What this platform holds back, for one legal entity.
 *
 * It opens on what waits for a person, because that is somebody else's work standing still. Below
 * it, what would happen to each operation if it were tried now and which policy says so; then the
 * policies, and what was decided before.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import AnswerDialog from '../../components/legal/guardrails/AnswerDialog.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import HowReached from '../../components/legal/guardrails/HowReached.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import OutcomeChip from '../../components/legal/guardrails/OutcomeChip.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiModal from '../../components/UiModal.vue';
import UiSelect from '../../components/UiSelect.vue';
import WaitingList from '../../components/legal/guardrails/WaitingList.vue';
import { counted, outcomesOf } from '../../lib/guardrails.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../lib/format.js';
import { guardrails as api } from '../../api/endpoints.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCompanyResource, useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useGuardrailWords } from '../../composables/useGuardrailWords.js';
import { useI18n } from '../../i18n/index.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const { operation, operations: allOperations, options, pick, sentence, withWords, word } = useGuardrailWords();
/** What the assistant only suggested is on no decision, so there is nothing to look for by it. */
const found = () => options('finding').filter(({ value }) => value !== 'proposed');
const { entityId } = useLegalEntity();
const auth = useAuthStore();
const ui = useUiStore();

const nameOf = (thing) => inLocale(thing, 'name', locale.value);
const titleOf = (policy) => inLocale(policy, 'title', locale.value);

/* ── What waits ────────────────────────────────────────────────────────────────────────── */

const standing = useEntityResource((entity, signal) => withWords(api.standing(entity, signal)));
const holds = useCompanyResource((signal) => withWords(api.holds(signal)));

const waiting = computed(() => holds.data.value?.data ?? []);
const here = computed(() => waiting.value.filter((hold) => hold.entity?.id === entityId.value));
const elsewhere = computed(() => waiting.value.filter((hold) => hold.entity?.id !== entityId.value));
const nobodys = computed(() => (holds.data.value?.meta.companies_without_an_entity ?? []).map(nameOf));

const answering = ref(null);
const asking = ref(null);
const mayAsk = computed(() => auth.can('legal.manage_obligations') || auth.can('legal.approve_actions'));

const reload = () => [standing, holds, history.resource].forEach((resource) => resource.load());

function answered(how) {
    answering.value = null;
    ui.toast(t(`legal.guardrail.answers.${how}.done`), 'success');
    reload();
}

async function askMore(hold) {
    asking.value = hold.id;
    try {
        await api.askMorePeople(hold.id);
        ui.toast(t('legal.guardrail.asked'), 'success');
        holds.load();
    } catch (error) {
        ui.toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        asking.value = null;
    }
}

/* ── What would happen now ─────────────────────────────────────────────────────────────── */

const facts = computed(() => standing.data.value?.data ?? null);
const outcomes = computed(() => outcomesOf(facts.value?.operations ?? []));
/** Whether an answer has a ground worth reading: a policy, or what the platform says of its own accord. */
const speaks = ({ policy, effect }) => policy !== null || effect !== 'proceeded';
const spoken = computed(() => (facts.value?.operations ?? []).some(({ answers }) => answers.some(speaks)));
const oldest = computed(() => here.value[0]?.decided_at ?? null);

/** An operation has a line for each group of companies a policy treats differently. */
const lines = computed(() => (facts.value?.operations ?? []).flatMap((one) => one.answers.map((answer, index) => ({
    id: `${one.operation}-${index}`,
    operation: one.operation,
    answer,
    of: one.answers.length > 1 ? formatList(answer.companies.map(nameOf), locale.value) : null,
    decided: index > 0 ? null : formatList(counted(one.decided).map(({ code, count }) => `${word('effect', code)} ${formatNumber(count, { locale: locale.value })}`), locale.value),
}))));

const lineColumns = computed(() => [
    { key: 'operation', label: t('legal.guardrail.operation'), primary: true, prose: true },
    { key: 'would', label: t('legal.guardrail.ifNow'), nowrap: true },
    { key: 'policy', label: t('legal.guardrail.policy'), prose: true },
]);

const explained = ref(null);

/* ── The policies ──────────────────────────────────────────────────────────────────────── */

const policies = useCompanyResource((signal) => withWords(api.policies(signal)));
const mayWrite = computed(() => policies.data.value?.meta.may_write ?? false);

/** The words a policy goes by today: what is in force, or what somebody proposed. */
const wordsOf = (policy) => policy.in_force ?? policy.proposed;
const isAbout = ({ about }) => about.entity === null || about.entity.id === entityId.value;
const whose = ({ about }) => nameOf(about.entity) ?? nameOf(about.company) ?? word('scope_kind', about.scope_kind);

/** The ones about this entity first; then the others; and last the ones that are over. */
const policyRows = computed(() => (policies.data.value?.data ?? []).map((policy) => ({ ...policy, says: wordsOf(policy) })).sort((a, b) => rank(a) - rank(b)));
const rank = (policy) => (policy.state === 'ended' ? 2 : 0) + (isAbout(policy) ? 0 : 1);

const policyColumns = computed(() => [
    { key: 'title', label: t('legal.guardrail.policy'), primary: true, prose: true },
    { key: 'covers', label: t('legal.guardrail.covers'), prose: true },
    { key: 'does', label: t('legal.guardrail.does') },
    { key: 'state', label: t('legal.guardrail.state') },
]);

/* ── What was decided ──────────────────────────────────────────────────────────────────── */

const history = useLegalList((entity, params, signal) => withWords(api.decisions({ ...params, entity }, signal)), ['operation', 'effect', 'finding', 'from', 'to']);
const { filters, meta: historyMeta, rows: decisions } = history;
const narrowed = computed(() => history.narrowed() > 0);

const historyColumns = computed(() => [
    { key: 'what', label: t('legal.guardrail.operation'), primary: true, prose: true },
    { key: 'who', label: t('legal.guardrail.who'), prose: true },
    { key: 'effect', label: t('legal.guardrail.outcome') },
    { key: 'policy', label: t('legal.guardrail.policy'), prose: true },
]);

const any = (label) => ({ value: '', label });
</script>

<template>
  <LegalPage :title="t('legal.guardrail.title')" :subtitle="t('legal.guardrail.subtitle')" entity>
    <ResourceState :resource="standing">
      <AlertBanner
        v-for="left in facts.policies_not_applied"
        :key="left.policy_id"
        tone="warning"
        :title="t('legal.guardrail.notApplied', { policy: asWritten(titleOf(left)) })"
        :body="pick(left.reason)"
      />
      <LeadFigure :label="t('legal.guardrail.waiting')" :metric="{ state: 'ok', value: facts.waiting }" kind="count">
        <template v-if="oldest" #answer>
          <p class="oldest">{{ isolateFigures(t('legal.guardrail.oldest', { at: formatDateTime(oldest, locale) })) }}</p>
        </template>
        <h3 class="now__title">{{ t('legal.guardrail.ifTried') }}</h3>
        <dl v-if="spoken" class="now">
          <div v-for="{ code, count } in outcomes" :key="code">
            <dt><OutcomeChip kind="would" :code="code" /></dt>
            <dd class="num">{{ formatNumber(count, { locale }) }}</dd>
          </div>
        </dl>
        <p v-else class="now__none">{{ sentence('without_a_policy') }}</p>
      </LeadFigure>
    </ResourceState>

    <PageSection v-if="here.length > 0" :title="t('legal.guardrail.waitingHere')">
      <WaitingList :holds="here" :may-ask="mayAsk" :asking="asking" @answer="answering = $event" @ask="askMore" />
    </PageSection>
    <PageSection v-if="elsewhere.length > 0" :title="t('legal.guardrail.waitingElsewhere')">
      <WaitingList :holds="elsewhere" named :may-ask="mayAsk" :asking="asking" @answer="answering = $event" @ask="askMore" />
    </PageSection>
    <StateBlock v-if="holds.blocked.value" :state="holds.state.value" @retry="holds.load()" />

    <PageSection v-if="!standing.blocked.value" :title="t('legal.guardrail.each')" framed>
      <ResourceState :resource="standing">
        <DataTable :columns="lineColumns" :rows="lines">
          <template #cell-operation="{ row }">
            <span class="name">{{ operation(row.operation) }}</span>
            <span v-if="row.of" class="under"><bdi>{{ row.of }}</bdi></span>
            <span v-if="row.decided" class="under">{{ isolateFigures(t('legal.guardrail.lately', { counts: row.decided })) }}</span>
          </template>
          <template #cell-would="{ row }">
            <span class="would">
              <OutcomeChip kind="would" :code="row.answer.effect" />
              <UiButton v-if="speaks(row.answer)" size="sm" variant="ghost" @click="explained = row">{{ t('legal.guardrail.whyButton') }}</UiButton>
            </span>
          </template>
          <template #cell-policy="{ row }">
            <router-link v-if="row.answer.policy" :to="{ name: 'legal.guardrail-policy', params: { policy: row.answer.policy.id } }" class="link"><bdi>{{ titleOf(row.answer.policy) }}</bdi></router-link>
            <span v-else class="quiet">{{ t('legal.guardrail.noPolicy') }}</span>
          </template>
        </DataTable>
      </ResourceState>
    </PageSection>

    <PageSection :title="t('legal.guardrail.policies')" framed>
      <template v-if="mayWrite" #actions>
        <router-link :to="{ name: 'legal.guardrail-policy-write', params: { policy: 'new' } }" class="link">{{ t('legal.guardrail.write') }}</router-link>
      </template>
      <ResourceState :resource="policies">
        <DataTable
          :columns="policyColumns"
          :rows="policyRows"
          :row-to="(row) => ({ name: 'legal.guardrail-policy', params: { policy: row.id } })"
          :empty-text="t('legal.guardrail.noPolicies')"
        >
          <template #cell-title="{ row }">
            <router-link :to="{ name: 'legal.guardrail-policy', params: { policy: row.id } }" class="name" @click.stop><bdi>{{ titleOf(row.says) }}</bdi></router-link>
            <span class="under"><bdi>{{ whose(row) }}</bdi></span>
          </template>
          <template #cell-covers="{ row }">{{ row.about.operation ? operation(row.about.operation) : t('legal.guardrail.everyOperation') }}</template>
          <template #cell-does="{ row }"><OutcomeChip kind="posture" :code="row.says.posture" /></template>
          <template #cell-state="{ row }">
            <span class="cell">
              {{ word('policy_state', row.state) }}
              <span v-if="row.in_force && row.proposed" class="under">{{ t('legal.guardrail.changeWaits') }}</span>
              <span v-else-if="row.state === 'in_force'" class="under">{{ isolateFigures(t('legal.guardrail.from', { on: formatDate(row.in_force.in_force_from, locale) })) }}</span>
            </span>
          </template>
        </DataTable>
      </ResourceState>
    </PageSection>

    <PageSection :title="t('legal.guardrail.history')">
      <template v-if="narrowed" #actions>
        <router-link :to="history.address({}, { alone: true })" class="link">{{ t('legal.frame.clearFilters') }}</router-link>
      </template>
      <FilterBar :hidden="history.narrowed(['finding', 'from', 'to'])" class="filters">
        <UiField :label="t('legal.guardrail.operation')" for-id="guardrail-operation">
          <UiSelect id="guardrail-operation" :model-value="filters.operation" :options="[any(t('legal.guardrail.everyOperation')), ...allOperations()]" @update:model-value="history.set({ operation: $event })" />
        </UiField>
        <UiField :label="t('legal.guardrail.outcome')" for-id="guardrail-effect">
          <UiSelect id="guardrail-effect" :model-value="filters.effect" :options="[any(t('legal.guardrail.anyOutcome')), ...options('effect')]" @update:model-value="history.set({ effect: $event })" />
        </UiField>
        <template #more>
          <UiField :label="t('legal.guardrail.found')" for-id="guardrail-finding">
            <UiSelect id="guardrail-finding" :model-value="filters.finding" :options="[any(t('legal.guardrail.anyFinding')), ...found()]" @update:model-value="history.set({ finding: $event })" />
          </UiField>
          <UiField :label="t('legal.guardrail.fromDay')" for-id="guardrail-from">
            <UiInput id="guardrail-from" type="date" :model-value="filters.from" @update:model-value="history.set({ from: $event })" />
          </UiField>
          <UiField :label="t('legal.guardrail.toDay')" for-id="guardrail-to">
            <UiInput id="guardrail-to" type="date" :model-value="filters.to" @update:model-value="history.set({ to: $event })" />
          </UiField>
        </template>
      </FilterBar>
      <ResourceState :resource="history.resource">
        <div class="framed">
          <DataTable
            :columns="historyColumns"
            :rows="decisions"
            :row-to="(row) => ({ name: 'legal.guardrail-decision', params: { decision: row.id } })"
            :empty-text="t(narrowed ? 'legal.guardrail.noneMatch' : 'legal.guardrail.noHistory')"
          >
            <template #cell-what="{ row }">
              <router-link :to="{ name: 'legal.guardrail-decision', params: { decision: row.id } }" class="name" @click.stop>{{ pick(row.what) || operation(row.operation) }}</router-link>
              <span v-if="row.what" class="under">{{ operation(row.operation) }}</span>
            </template>
            <template #cell-who="{ row }">
              <span class="cell">
                <bdi>{{ row.actor?.name ?? word('made_by', row.made_by) }}</bdi>
                <span class="under">{{ isolateFigures(formatDateTime(row.decided_at, locale)) }}</span>
              </span>
            </template>
            <template #cell-effect="{ row }"><OutcomeChip kind="effect" :code="row.effect" /></template>
            <template #cell-policy="{ row }"><bdi v-if="row.policy">{{ titleOf(row.policy) }}</bdi><span v-else class="quiet">{{ t('legal.guardrail.noPolicy') }}</span></template>
          </DataTable>
        </div>
        <TablePager v-if="(historyMeta?.last_page ?? 1) > 1" :meta="historyMeta" @page="history.set({ page: $event })" @per-page="history.set({ per_page: $event })" />
      </ResourceState>
    </PageSection>

    <ExplainNotes :title="t('legal.guardrail.howItWorks')" :notes="['reaches_only_this_platform', 'without_a_policy', 'overrides_end'].map(sentence)">
      <p v-if="nobodys.length > 0">{{ sentence('company_without_a_person') }} <bdi>{{ formatList(nobodys, locale) }}</bdi></p>
    </ExplainNotes>

    <UiModal :open="explained !== null" :title="explained ? operation(explained.operation) : ''" size="lg" @close="explained = null">
      <p v-if="explained && word('what_to_do', explained.answer.finding)" class="to-do">{{ word('what_to_do', explained.answer.finding) }}</p>
      <HowReached v-if="explained" :answer="explained.answer" :entity="explained.answer.entity" :companies="explained.answer.companies" />
    </UiModal>
    <AnswerDialog :decision="answering" @close="answering = null" @answered="answered" />
  </LegalPage>
</template>

<style scoped>
.oldest { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.now__title { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.now { display: grid; gap: var(--space-2); margin: 0; }
.now > div { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); max-width: 22rem; }
.now dt, .now dd { margin: 0; }
.now dd { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.now__none { margin: 0; }
.name { font-weight: 500; color: var(--text); text-decoration: none; }
a.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
.link { font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.cell { display: inline-block; }
.to-do { margin: 0 0 var(--space-4); max-width: 52rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text); }
.would { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.filters { margin-block-end: var(--space-3); }
@media (max-width: 640px) {
    .cell { text-align: end; }
    .would { justify-content: flex-end; }
}
@media (min-width: 641px) {
    .framed { overflow: hidden; background: var(--surface); border-radius: var(--radius-lg); }
}
</style>
