<script setup>
/*
 * What this platform holds back, for one legal entity.
 *
 * It opens on the gate: what would become of each operation if it were tried now, which policy says so, and who already waits
 * before it. Beside it, on the signal, stands the one that has waited longest and that this reader may answer, because that is
 * somebody else's work standing still; the others under it. Then the policies, and what was decided before.
 */
import { computed, ref } from 'vue';
import AlertBanner from '../../components/AlertBanner.vue';
import AnswerDialog from '../../components/legal/guardrails/AnswerDialog.vue';
import DataTable from '../../components/DataTable.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import GateLanes from '../../components/legal/guardrails/GateLanes.vue';
import Gripping from '../../components/layout/Gripping.vue';
import HowReached from '../../components/legal/guardrails/HowReached.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import OutcomeChip from '../../components/legal/guardrails/OutcomeChip.vue';
import ResourceState from '../../components/ResourceState.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StateBlock from '../../components/StateBlock.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiInput from '../../components/UiInput.vue';
import UiModal from '../../components/UiModal.vue';
import UiSelect from '../../components/UiSelect.vue';
import WaitingList from '../../components/legal/guardrails/WaitingList.vue';
import { answersTo, byReason, counted } from '../../lib/guardrails.js';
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
import { useQuietColumns } from '../../composables/useQuietColumns.js';
import { useUiStore } from '../../stores/ui.js';

const { t, tn, locale } = useI18n();
const { next, operation, operations: allOperations, options, pick, sentence, withWords, word } = useGuardrailWords();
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
/** The one that has waited longest among those this reader may answer, here before anywhere else. */
const first = computed(() => [...here.value, ...elsewhere.value].find((hold) => answersTo(hold).length > 0) ?? null);
const isHere = computed(() => first.value?.entity?.id === entityId.value);
const othersHere = computed(() => here.value.filter((hold) => hold !== first.value));
const othersElsewhere = computed(() => elsewhere.value.filter((hold) => hold !== first.value));
/** What holds the first one is said beside it, and not again over the others it holds. */
const told = computed(() => (first.value ? byReason([first.value])[0].key : null));
/** A few stand under the first; more than that are a list of their own on the sheet. */
const FEW = 3;
const isFew = computed(() => othersHere.value.length > 0 && othersHere.value.length <= FEW);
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
/** Whether an answer has a ground worth reading: a policy, or what the platform says of its own accord. */
const speaks = ({ policy, effect }) => policy !== null || effect !== 'proceeded';
const spoken = computed(() => (facts.value?.operations ?? []).some(({ answers }) => answers.some(speaks)));
const oldest = computed(() => here.value[0]?.decided_at ?? null);

/** An operation has a line for each group of companies a policy treats differently. */
const lines = computed(() => (facts.value?.operations ?? []).flatMap((one) => one.answers.map((answer, index) => ({
    id: `${one.operation}-${index}`,
    operation: one.operation,
    answer,
    name: operation(one.operation),
    says: [
        one.answers.length > 1 ? formatList(answer.companies.map(nameOf), locale.value) : null,
        index > 0 || counted(one.decided).length === 0 ? null : t('legal.guardrail.lately', { counts: formatList(counted(one.decided).map(({ code, count }) => `${word('effect', code)} ${formatNumber(count, { locale: locale.value })}`), locale.value) }),
    ].filter(Boolean).map(isolateFigures),
    effect: answer.effect,
    policy: answer.policy ? { id: answer.policy.id, title: titleOf(answer.policy) } : null,
    explains: speaks(answer),
    waiting: index > 0 ? [] : here.value.filter((hold) => hold.operation === one.operation).map((hold) => ({ id: hold.id, name: pick(hold.what) || operation(hold.operation) })),
}))));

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

const stateOf = (row) => [word('policy_state', row.state), row.in_force && row.proposed ? t('legal.guardrail.changeWaits') : row.state === 'in_force' ? t('legal.guardrail.from', { on: formatDate(row.in_force.in_force_from, locale.value) }) : null].filter(Boolean);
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

/* Most of a month went the same way under one policy, and that is one line under the rows. */
const { columns: historyColumns, same: usually, isUsual } = useQuietColumns(() => [
    { key: 'what', label: t('legal.guardrail.operation'), primary: true, prose: true },
    { key: 'who', label: t('legal.guardrail.who'), prose: true },
    { key: 'effect', label: t('legal.guardrail.outcome'), of: (row) => word('effect', row.effect), usual: true },
    { key: 'policy', label: t('legal.guardrail.policy'), prose: true, of: (row) => (row.policy ? titleOf(row.policy) : t('legal.guardrail.noPolicy')), usual: true },
], () => decisions.value ?? []);

const any = (label) => ({ value: '', label });
</script>

<template>
  <LegalPage :title="t('legal.guardrail.title')" :subtitle="t('legal.guardrail.subtitle')" entity>
    <template v-if="facts">
      <AlertBanner
        v-for="left in facts.policies_not_applied"
        :key="left.policy_id"
        tone="warning"
        :title="t('legal.guardrail.notApplied', { policy: asWritten(titleOf(left)) })"
        :body="pick(left.reason)"
      />
    </template>
    <Gripping form="step" :wide="8">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="t('legal.guardrail.waiting')" :wide="12" :grips="grips">
          <ResourceState :resource="standing" :rows="6">
            <p class="count num">{{ formatNumber(facts.waiting, { locale }) }}</p>
            <p v-if="oldest" class="quiet">{{ isolateFigures(t('legal.guardrail.oldest', { at: formatDateTime(oldest, locale) })) }}</p>
            <h3 class="if">{{ t('legal.guardrail.ifTried') }}</h3>
            <p v-if="!spoken" class="none">{{ sentence('without_a_policy') }}</p>
            <GateLanes :lanes="lines" @why="explained = lines.find(({ id }) => id === $event)" />
          </ResourceState>
        </Tile>
      </template>
      <template v-if="first" #beside="{ grips }">
        <Tile rank="signal" :title="t(isHere ? 'legal.guardrail.waitingHere' : 'legal.guardrail.waitingElsewhere')" :grips="grips">
          <div class="first">
            <router-link :to="{ name: 'legal.guardrail-decision', params: { decision: first.id } }" class="first__name">{{ pick(first.what) || operation(first.operation) }}</router-link>
            <p v-if="first.what">{{ operation(first.operation) }}</p>
            <p v-if="!isHere"><bdi>{{ nameOf(first.entity) }}</bdi></p>
            <p><bdi>{{ first.actor?.name ?? word('made_by', first.made_by) }}</bdi></p>
            <p>{{ isolateFigures(t('legal.guardrail.since', { at: formatDateTime(first.decided_at, locale) })) }}</p>
            <p v-if="next(first)">{{ isolateFigures(next(first)) }}</p>
            <p class="first__reason">{{ isolateFigures(pick({ en: first.reason_en, ar: first.reason_ar })) }}</p>
          </div>
          <div class="first__act"><UiButton variant="primary" @click="answering = first">{{ t('legal.guardrail.answer') }}</UiButton></div>
        </Tile>
      </template>
      <template v-if="isFew" #default><Tile :title="first && isHere ? t('legal.folder.others') : t('legal.guardrail.waitingHere')">
        <WaitingList :holds="othersHere" narrow :told="isHere ? told : null" :may-ask="mayAsk" :asking="asking" @answer="answering = $event" @ask="askMore" />
      </Tile></template>
    </Gripping>
    <StateBlock v-if="holds.blocked.value" :state="holds.state.value" @retry="holds.load()" />

    <Sheet>
      <SheetPart v-if="othersHere.length > 0 && !isFew" :title="t('legal.guardrail.waitingHere')">
        <WaitingList :holds="othersHere" :told="isHere ? told : null" :may-ask="mayAsk" :asking="asking" @answer="answering = $event" @ask="askMore" />
      </SheetPart>
      <SheetPart v-if="othersElsewhere.length > 0" :title="t('legal.guardrail.waitingElsewhere')">
        <WaitingList :holds="othersElsewhere" named :told="isHere ? null : told" :may-ask="mayAsk" :asking="asking" @answer="answering = $event" @ask="askMore" />
      </SheetPart>

      <SheetPart :title="t('legal.guardrail.policies')" flush>
        <template v-if="mayWrite" #acts>
          <UiButton variant="secondary" :to="{ name: 'legal.guardrail-policy-write', params: { policy: 'new' } }">{{ t('legal.guardrail.write') }}</UiButton>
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
              <span class="cell">{{ stateOf(row)[0] }}<span v-if="stateOf(row)[1]" class="under">{{ isolateFigures(stateOf(row)[1]) }}</span></span>
            </template>
          </DataTable>
        </ResourceState>
      </SheetPart>

      <SheetPart :title="t('legal.guardrail.history')" flush>
        <template v-if="narrowed" #acts>
          <router-link :to="history.address({}, { alone: true })" class="link">{{ t('legal.frame.clearFilters') }}</router-link>
        </template>
        <div class="inset">
          <FilterBar :hidden="history.narrowed(['finding', 'from', 'to'])">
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
        </div>
        <ResourceState :resource="history.resource">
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
            <template #cell-effect="{ row }"><span v-if="isUsual('effect', row)" class="sr-only">{{ word('effect', row.effect) }}</span><OutcomeChip v-else kind="effect" :code="row.effect" /></template>
            <template #cell-policy="{ row }"><span :class="{ 'sr-only': isUsual('policy', row) }"><bdi v-if="row.policy">{{ titleOf(row.policy) }}</bdi><span v-else class="quiet">{{ t('legal.guardrail.noPolicy') }}</span></span></template>
          </DataTable>
          <div class="inset"><ListNotes :notes="usually" /></div>
          <TablePager v-if="(historyMeta?.last_page ?? 1) > 1" :meta="historyMeta" @page="history.set({ page: $event })" @per-page="history.set({ per_page: $event })" />
        </ResourceState>
      </SheetPart>
    </Sheet>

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
.count { margin: 0; font-size: var(--type-7); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.quiet { margin: 0; color: var(--text-2); }
p.quiet, .none { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.if { margin: var(--space-6) 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.first { display: grid; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.first p { margin: 0; overflow-wrap: anywhere; }
.first .first__reason { margin-block-start: var(--space-3); }
.first__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); color: inherit; text-decoration: none; }
.first__name:hover { text-decoration: underline; text-underline-offset: 4px; }
.first__act { margin-block-start: auto; padding-block-start: var(--space-4); }
.name { font-weight: var(--weight-name); color: var(--text); text-decoration: none; }
a.name:hover { text-decoration: underline; text-underline-offset: 4px; }
.under { display: block; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); color: var(--text-2); }
.link { font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); text-underline-offset: 4px; }
.cell { display: inline-block; }
.inset { padding-inline: var(--table-inset); }
.to-do { margin: 0 0 var(--space-5); max-width: 46rem; font-size: var(--type-2); line-height: var(--leading-body); }
@media (max-width: 640px) { .cell { text-align: end; } }
</style>
