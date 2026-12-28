<script setup>
/*
 * One of the three registers kept beside the books: tax credits, provisions, or the taxable result
 * of each period with the losses carried from one to the next.
 *
 * An entry counts once a second person has approved it and until it is replaced or taken off. The
 * three read alike, so one page draws them.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import CreditProof from '../../components/legal/tax/CreditProof.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FactList from '../../components/legal/FactList.vue';
import HeldBackAbroad from '../../components/legal/tax/HeldBackAbroad.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LossSchedule from '../../components/legal/tax/LossSchedule.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import RowList from '../../components/legal/RowList.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import TaxLedgerTabs from '../../components/legal/tax/TaxLedgerTabs.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxLedger as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { REGISTERS, useEntryActs } from '../../components/legal/tax/useEntryActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { paidAbroad } from '../../lib/taxCredits.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { useAuthStore } from '../../stores/auth.js';
import { useI18n } from '../../i18n/index.js';

const LISTS = { credits: 'credits', provisions: 'provisions', results: 'results' };
const TONES = { proposed: 'warning', carried: 'positive', replaced: 'neutral', rejected: 'neutral', withdrawn: 'neutral', released: 'neutral' };

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const route = useRoute();
const { entity, entityId } = useLegalEntity();

// Kept while the page is being left, when the address already names another.
const register = computed((before) => route.params.register ?? before);
const word = (key) => t(`legal.taxEntry.${register.value}.${key}`);

const list = useEntityResource((id, signal) => api.register(id, REGISTERS[register.value], signal), () => register.value);
const found = computed(() => list.data.value?.data ?? {});
const meta = computed(() => list.data.value?.meta ?? {});
const entries = computed(() => found.value[LISTS[register.value]] ?? []);

/* ── The losses, which only the results have ───────────────────────────────────────────── */

/** Every tax and place there is an approved result for. A schedule is about one of them. */
const kept = computed(() => {
    const seen = new Map(entries.value.filter((row) => row.is_carried)
        .map((row) => [`${row.tax_type} ${row.jurisdiction.id}`, { value: `${row.tax_type} ${row.jurisdiction.id}`, label: whatAndWhere(row), tax: row.tax_type, place: row.jurisdiction.id }]));

    return [...seen.values()];
});
const chosen = ref(null);
const which = computed(() => kept.value.find(({ value }) => value === chosen.value) ?? kept.value[0] ?? null);
watch([entityId, register], () => { chosen.value = null; });

const losses = useEntityResource(
    async (id, signal) => (register.value !== 'results' || which.value === null
        ? { data: null }
        : api.losses(id, { tax_type: which.value.tax, jurisdiction_id: which.value.place }, signal)),
    () => `${register.value} ${which.value?.value}`,
);
const schedule = computed(() => losses.data.value?.data ?? null);

const dialog = useDialog(() => { list.load(); losses.load(); });
const acts = useEntryActs(dialog, {
    entity, entityId, register, taxTypes: computed(() => meta.value.tax_types ?? []),
    abroad: computed(() => ({ on: meta.value.taxed_on ?? [], taxes: meta.value.taxes_on_a_profit ?? [] })),
});
// Turned off, the register is read and takes nothing new.
const rests = useResting('taxLedger');
const mayRecord = computed(() => !rests.value && auth.can('tax.prepare_calculations'));
const mayDecide = computed(() => !rests.value && auth.can('tax.review_calculations'));
// What a customer held back is read from the documents of the books, which is another right.
const readsTheBooks = computed(() => register.value === 'credits' && auth.can('finance.view_tax'));

/* ── The entries ───────────────────────────────────────────────────────────────────────── */

const comma = computed(() => (locale.value === 'ar' ? '، ' : ', '));
const whatAndWhere = (row) => [t(`legal.otherTax.tax.${row.tax_type}`), inLocale(row.jurisdiction, 'name', locale.value)].join(comma.value);
const standingOf = (row) => (row.is_carried ? 'carried' : row.superseded_by_id !== null ? 'replaced' : row.status);

function said(row) {
    const standing = standingOf(row);
    const metric = row.amount ?? row.result;
    const why = row.release_note ?? row.decision_note;

    return {
        key: row.id,
        row,
        metric,
        name: whatAndWhere(row),
        about: [
            formatDateRange(row.period.from, row.period.to, locale.value),
            register.value === 'credits' && t(`legal.taxEntry.credits.mayLine.${row.eligibility}`),
            ...(register.value === 'credits' ? paidAbroad(row, { t, tn, locale: locale.value }) : []),
            register.value === 'credits' && t(row.paper || row.evidence_kind || row.evidence_is_referenced ? 'legal.taxEntry.credits.proven' : 'legal.taxEntry.credits.unproven'),
            row.paper?.withheld && t('legal.taxEntry.credits.paperWithheld'),
            row.supersedes_id !== null && !row.is_carried && t('legal.taxEntry.revises'),
            why && t('legal.taxEntry.note', { why: asWritten(why) }),
        ],
        quote: inLocale(metric, 'basis', locale.value),
        state: t(`legal.taxEntry.status.${standing}`),
        tone: TONES[standing],
        standing,
    };
}

const rows = computed(() => entries.value.map(said));
const inForce = computed(() => rows.value.filter(({ standing }) => standing === 'carried'));
const waiting = computed(() => rows.value.filter(({ standing }) => standing === 'proposed'));
const closed = computed(() => rows.value.filter(({ standing }) => !['carried', 'proposed'].includes(standing)));

/* ── What it comes to ──────────────────────────────────────────────────────────────────── */

const count = (key) => formatNumber(found.value.counts?.[key] ?? 0, { locale: locale.value });
const facts = computed(() => [
    { key: 'inForce', label: t('legal.taxEntry.count.inForce'), value: count('carried') },
    { key: 'waiting', label: t('legal.taxEntry.count.waiting'), value: count('awaiting_decision') },
    register.value === 'credits' && counted(found.value.counts?.to_review)?.value > 0 && { key: 'review', label: t('legal.taxEntry.count.toReview'), value: count('to_review') },
].filter(Boolean));
const standing = computed(() => {
    if (rows.value.length === 0) return { word: word('none'), why: word('noneWhy') };
    if (inForce.value.length === 0) return { word: word('noneInForce'), why: t('legal.taxEntry.waitingNote') };

    return { word: tn('legal.taxEntry.credits.some', inForce.value.length, { n: count('carried') }), why: word('someWhy') };
});
const notes = computed(() => [
    inLocale(meta.value, 'estimate_note', locale.value), inLocale(meta.value, 'eligibility_note', locale.value), inLocale(meta.value, 'result_note', locale.value),
    inLocale(schedule.value, 'methodology', locale.value),
]);
</script>

<template>
  <LegalPage :title="t('legal.taxLedger.title')" :subtitle="t('legal.taxLedger.subtitle')" entity>
    <TaxLedgerTabs />
    <RegisterAtRest register="taxLedger" />

    <ResourceState :key="register" :resource="list" :rows="6">
      <StandingLead v-if="register === 'credits'" :label="word('lead')" :standing="standing.word" :why="standing.why"><FactList :facts="facts" /></StandingLead>
      <LeadFigure v-else-if="register === 'provisions'" :label="word('lead')" :metric="found.carried_total"><FactList :facts="facts" /></LeadFigure>
      <ResourceState v-else :resource="losses" :rows="3">
        <LeadFigure v-if="schedule" :label="word('lead')" :metric="schedule.closing_balance">
          <p v-if="schedule.closing_as_at" class="as-at">{{ isolateFigures(t('legal.taxLoss.asAt', { on: formatDate(schedule.closing_as_at, locale) })) }}</p>
          <UiField v-if="kept.length > 1" :label="t('legal.taxLoss.which')" for-id="which-losses">
            <UiSelect id="which-losses" :model-value="which.value" :options="kept" @update:model-value="chosen = $event" />
          </UiField>
          <p v-else-if="which" class="as-at">{{ which.label }}</p>
        </LeadFigure>
        <NothingYet v-else :text="t('legal.taxLoss.none')" />
        <PageSection v-if="schedule?.periods.length > 0" :title="t('legal.taxLoss.title')" :subtitle="t('legal.taxLoss.notApproved', { currency: schedule.currency })" framed><LossSchedule :periods="schedule.periods" /></PageSection>
      </ResourceState>

      <PageSection v-if="waiting.length > 0" :title="t('legal.taxEntry.waiting')" :subtitle="t('legal.taxEntry.waitingNote')">
        <RowList :rows="waiting">
          <template v-if="register === 'credits'" #within="{ row }"><CreditProof :credit="row.row" /></template>
          <template #aside="{ row }"><MoneyText class="amount" :value="row.metric.value" :currency="row.metric.currency" /></template>
          <template #acts="{ row }">
            <ApprovalStep :approval="row.row.approval" :may="row.row.approval ? mayDecide : mayRecord" :action="t('legal.taxEntry.approve')" @ask="acts.askApproval(row.row)" @carry-out="acts.approve(row.row)" />
            <UiButton v-if="mayDecide" size="sm" variant="ghost" @click="acts.reject(row.row)">{{ t('legal.taxEntry.reject') }}</UiButton>
            <UiButton v-if="mayRecord" size="sm" variant="ghost" @click="acts.withdraw(row.row)">{{ t('legal.taxEntry.withdraw') }}</UiButton>
          </template>
        </RowList>
      </PageSection>

      <PageSection :title="register === 'results' ? word('recorded') : t('legal.taxEntry.inForce')" :subtitle="inForce.length > 0 ? t('legal.taxEntry.inForceNote') : null">
        <template v-if="mayRecord && rows.length > 0" #actions><UiButton size="sm" :loading="dialog.opening.value === 'propose'" @click="acts.propose()">{{ word('propose') }}</UiButton></template>
        <RowList v-if="inForce.length > 0" :rows="inForce">
          <template v-if="register === 'credits'" #within="{ row }"><CreditProof :credit="row.row" /></template>
          <template #aside="{ row }"><MoneyText class="amount" :value="row.metric.value" :currency="row.metric.currency" /></template>
          <template #acts="{ row }">
            <ApprovalStep v-if="row.row.approval" :approval="row.row.approval" :may="mayDecide" :action="t('legal.taxEntry.release')" @carry-out="acts.release(row.row)" />
            <template v-else-if="mayRecord">
              <UiButton size="sm" @click="acts.revise(row.row)">{{ t('legal.taxEntry.revise') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="acts.askRelease(row.row)">{{ t('legal.taxEntry.askRelease') }}</UiButton>
            </template>
          </template>
        </RowList>
        <NothingYet v-else :text="rows.length === 0 ? word('none') : word('noneInForce')">
          <UiButton v-if="mayRecord && rows.length === 0" size="sm" :loading="dialog.opening.value === 'propose'" @click="acts.propose()">{{ word('propose') }}</UiButton>
        </NothingYet>
      </PageSection>

      <PageSection v-if="closed.length > 0" :title="t('legal.taxEntry.closed')">
        <RowList :rows="closed">
          <template v-if="register === 'credits'" #within="{ row }"><CreditProof :credit="row.row" /></template>
          <template #aside="{ row }"><MoneyText class="amount amount--gone" :value="row.metric.value" :currency="row.metric.currency" /></template>
        </RowList>
      </PageSection>

      <HeldBackAbroad v-if="readsTheBooks" :may-record="mayRecord" @changed="list.load()" />

      <ExplainNotes :notes="notes" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.as-at { margin: 0; font-size: var(--type-1); color: var(--text); }
.amount { font-size: var(--type-1); font-weight: 500; color: var(--text); }
.amount--gone { font-weight: 400; color: var(--text-muted); }
</style>
