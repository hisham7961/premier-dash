<script setup>
/*
 * One of the three registers kept beside the books: tax credits, provisions, or the taxable result
 * of each period with the losses carried from one to the next.
 *
 * An entry counts once a second person has approved it and until it is replaced or taken off. The three read alike, so one page
 * draws them: what they come to over the size of each, what waits for somebody on the signal, and the entries one by one.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ApprovalStep from '../../components/legal/ApprovalStep.vue';
import BarField from '../../components/frame/BarField.vue';
import CreditProof from '../../components/legal/tax/CreditProof.vue';
import DotCount from '../../components/layout/DotCount.vue';
import ExplainNotes from '../../components/ExplainNotes.vue';
import FigureText from '../../components/ui/FigureText.vue';
import HeldBackAbroad from '../../components/legal/tax/HeldBackAbroad.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListAndReading from '../../components/layout/ListAndReading.vue';
import LossSchedule from '../../components/legal/tax/LossSchedule.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import RecordHead from '../../components/layout/RecordHead.vue';
import ResourceState from '../../components/ResourceState.vue';
import RegisterAtRest from '../../components/legal/tax/RegisterAtRest.vue';
import RowLine from '../../components/layout/RowLine.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import SizeOfEach from '../../components/legal/tax/SizeOfEach.vue';
import TaxLedgerTabs from '../../components/legal/tax/TaxLedgerTabs.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import UiSelect from '../../components/UiSelect.vue';
import Waterfall from '../../components/charts/Waterfall.vue';
import { isolateFigures } from '../../components/figureText.js';
import { taxLedger as api } from '../../api/endpoints.js';
import { useInAddress } from '../../composables/useInAddress.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useResting } from '../../composables/useResting.js';
import { REGISTERS, useEntryActs } from '../../components/legal/tax/useEntryActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { decimalSign } from '../../lib/money.js';
import { paidAbroad } from '../../lib/taxCredits.js';
import { formatDate, formatDateRange, formatNumber } from '../../lib/format.js';
import { onSignal } from '../../lib/signal.js';
import { useAuthStore } from '../../stores/auth.js';
import { basisText, isAvailable, isEstimate, unavailableText } from '../../lib/metric.js';
import { useI18n } from '../../i18n/index.js';

const LISTS = { credits: 'credits', provisions: 'provisions', results: 'results' };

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
        days: formatDateRange(row.period.from, row.period.to, locale.value),
        about: [
            register.value === 'credits' && t(`legal.taxEntry.credits.mayLine.${row.eligibility}`),
            ...(register.value === 'credits' ? paidAbroad(row, { t, tn, locale: locale.value }) : []),
            register.value === 'credits' && t(row.paper || row.evidence_kind || row.evidence_is_referenced ? 'legal.taxEntry.credits.proven' : 'legal.taxEntry.credits.unproven'),
            row.paper?.withheld && t('legal.taxEntry.credits.paperWithheld'),
            row.supersedes_id !== null && !row.is_carried && t('legal.taxEntry.revises'),
            why && t('legal.taxEntry.note', { why: asWritten(why) }),
        ].filter(Boolean),
        quote: inLocale(metric, 'basis', locale.value),
        state: t(`legal.taxEntry.status.${standing}`),
        standing,
    };
}

/** What waits for somebody, what counts, and what no longer does. */
const PLACES = { proposed: 0, carried: 1 };
const rows = computed(() => entries.value.map(said).toSorted((a, b) => (PLACES[a.standing] ?? 2) - (PLACES[b.standing] ?? 2)));
const inForce = computed(() => rows.value.filter(({ standing }) => standing === 'carried'));
const waiting = computed(() => rows.value.filter(({ standing }) => standing === 'proposed'));
const chosenRow = useInAddress('open');
/** Whoever may do the next thing to an entry is given it; the head of the entry has it once, and so has the signal. */
const next = computed(() => waiting.value[0] ?? null);

/* ── What it comes to ──────────────────────────────────────────────────────────────────── */

const count = (key) => formatNumber(found.value.counts?.[key] ?? 0, { locale: locale.value });
const toReview = computed(() => register.value === 'credits' && Number(found.value.counts?.to_review ?? 0) > 0);
/** Every entry that counts or may come to count, by its size. Two currencies have no scale in common, and so no drawing. */
const sizes = computed(() => {
    const drawn = [...inForce.value, ...waiting.value].map(({ key, days, metric, standing }) => ({ key, name: days, metric, open: standing === 'proposed' }));

    return register.value !== 'results' && new Set(drawn.map(({ metric }) => metric.currency)).size === 1 ? drawn : [];
});
/** Each loss, and what every later period used of it or let go: a step of nothing is none. */
const way = computed(() => (schedule.value?.periods ?? []).flatMap((row) => [['arising', 1], ['utilised', -1], ['expired', -1]]
    .filter(([key]) => row.movement[key] && decimalSign(row.movement[key].amount) !== 0)
    .map(([key, sign]) => ({
        key: `${row.result_id} ${key}`, sign, colour: sign > 0 ? 'sky' : undefined, value: row.movement[key].amount.replace(/^-/u, ''),
        name: `${t(`legal.taxLoss.${key === 'utilised' ? 'used' : key}`)}${comma.value}${formatDateRange(row.period.from, row.period.to, locale.value)}`,
        short: `${t(`legal.taxLoss.${key === 'utilised' ? 'used' : key}`)} ${row.period.to.slice(0, 4)}`,
    }))));
const steps = computed(() => (way.value.length === 0 ? [] : [...way.value, { key: 'left', name: word('lead'), short: t('legal.taxLoss.closing'), value: schedule.value.closing_balance.value, sign: 0, colour: 'sky' }]));

const standing = computed(() => {
    if (rows.value.length === 0) return { word: word('none'), why: word('noneWhy') };
    if (inForce.value.length === 0) return { word: word('noneInForce'), why: t('legal.taxEntry.waitingNote') };

    return { word: tn('legal.taxEntry.credits.some', inForce.value.length, { n: count('carried') }), why: word('someWhy') };
});
const lead = computed(() => {
    if (register.value === 'credits') return { label: word('lead'), statement: standing.value.word, finding: standing.value.why };
    if (register.value === 'provisions') {
        const total = found.value.carried_total;

        // With nothing on the register, what the sum is a sum of is the answer, and it is said beside it or in its place.
        return isAvailable(total)
            ? { label: word('lead'), metric: total, finding: rows.value.length === 0 ? basisText(total, t, locale.value) : null }
            : { label: word('lead'), statement: unavailableText(total, t, locale.value) };
    }

    return schedule.value && {
        label: word('lead'), metric: schedule.value.closing_balance, period: which.value?.label,
        finding: schedule.value.closing_as_at ? isolateFigures(t('legal.taxLoss.asAt', { on: formatDate(schedule.value.closing_as_at, locale.value) })) : null,
    };
});
/** What the sum that leads is a sum of, and what it leaves out, unless it is said beside it already. */
const restsOn = computed(() => (rows.value.length > 0 && isEstimate(lead.value?.metric) && lead.value.metric.basis ? basisText(lead.value.metric, t, locale.value) : null));
const notes = computed(() => [
    inLocale(meta.value, 'estimate_note', locale.value), inLocale(meta.value, 'eligibility_note', locale.value), inLocale(meta.value, 'result_note', locale.value),
    inLocale(schedule.value, 'methodology', locale.value),
]);
</script>

<template>
  <LegalPage :title="t('legal.taxLedger.title')" :purpose="t('legal.taxLedger.subtitle')" entity>
    <template v-if="register === 'results' && kept.length > 1" #choices>
      <BarField :label="t('legal.taxLoss.which')" for-id="which-losses"><UiSelect id="which-losses" :model-value="which.value" :options="kept" @update:model-value="chosen = $event" /></BarField>
    </template>
    <TaxLedgerTabs />
    <RegisterAtRest register="taxLedger" />

    <ResourceState :key="register" :resource="list" :rows="6">
      <ResourceState :resource="register === 'results' ? losses : list" :rows="3">
        <LeadArea v-if="lead" :form="sizes.length > 0 ? 'step' : null" v-bind="lead">
          <SizeOfEach v-if="sizes.length > 0" :rows="sizes" />
          <Waterfall v-else-if="steps.length > 0" time :steps="steps" :label="t('legal.taxLoss.title')" :currency="schedule.currency" :decimals="schedule.periods[0].result.decimals" :height="240" />
          <UiButton v-else-if="rows.length === 0 && mayRecord" :loading="dialog.opening.value === 'propose'" @click="acts.propose()">{{ word('propose') }}</UiButton>
          <template v-if="next || sizes.length > 0" #beside="{ grips }">
            <Tile v-if="next" v-bind="onSignal(next.row.approval ? mayDecide : mayRecord)" :title="t('legal.taxEntry.waiting')" :grips="grips">
              <p class="large"><FigureText :metric="next.metric" /></p>
              <p class="says">{{ next.name }}. {{ next.days }}</p>
              <p class="act"><ApprovalStep leads :approval="next.row.approval" :may="next.row.approval ? mayDecide : mayRecord" :action="t('legal.taxEntry.approve')" @ask="acts.askApproval(next.row)" @carry-out="acts.approve(next.row)" /></p>
            </Tile>
            <Tile v-else :title="t('legal.taxEntry.inForce')" hue="graphite" :grips="grips">
              <p class="large num">{{ count('carried') }}</p>
              <UiButton v-if="mayRecord" class="act" size="sm" :loading="dialog.opening.value === 'propose'" @click="acts.propose()">{{ word('propose') }}</UiButton>
            </Tile>
          </template>
          <template v-if="sizes.length > 0" #others>
            <Tile :title="word('lead')" hue="sky">
              <DotCount :count="inForce.length" :of="inForce.length + waiting.length" :lines="3" />
              <dl class="counts">
                <div v-for="one in [['inForce', 'carried'], ['waiting', 'awaiting_decision'], toReview && ['toReview', 'to_review']].filter(Boolean)" :key="one[0]"><dt>{{ t(`legal.taxEntry.count.${one[0]}`) }}</dt><dd class="num">{{ count(one[1]) }}</dd></div>
              </dl>
            </Tile>
          </template>
        </LeadArea>
        <NothingYet v-else :text="t('legal.taxLoss.none')"><UiButton v-if="mayRecord && rows.length === 0" size="sm" :loading="dialog.opening.value === 'propose'" @click="acts.propose()">{{ word('propose') }}</UiButton></NothingYet>
        <Sheet v-if="register === 'results' && schedule?.periods.length > 0" :title="t('legal.taxLoss.title')" :notes="[t('legal.taxLoss.notApproved', { currency: schedule.currency })]"><SheetPart flush><LossSchedule :periods="schedule.periods" /></SheetPart></Sheet>
      </ResourceState>
      <NoteLine marked :notes="[restsOn, waiting.length > 0 && t('legal.taxEntry.waitingNote'), inForce.length > 0 && t('legal.taxEntry.inForceNote')].filter(Boolean)" />

      <ListAndReading v-if="rows.length > 0" v-model:chosen="chosenRow" :items="rows" :told="[next?.key]" :key-of="(row) => row.key" :label="register === 'results' ? word('recorded') : word('lead')" :name-of="(row) => `${row.name} ${row.days}`">
        <template #item="{ item: row }">
          <RowLine :name="row.name" :when="row.days" :standing="row.standing === 'carried' ? [] : [{ word: row.state, rests: row.standing !== 'proposed' }]" :class="{ gone: !['carried', 'proposed'].includes(row.standing) }"><FigureText :metric="row.metric" /></RowLine>
        </template>
        <template #reading="{ item: row }">
          <RecordHead :level="3" :name="row.name" :under="row.days" :figure-label="word('amount')" :told="[{ key: 'state', label: t('legal.shared.standing'), value: row.state }]">
            <template #figure><FigureText :metric="row.metric" /></template>
          </RecordHead>
          <Sheet class="entry">
            <SheetPart>
              <p v-if="row.quote" class="quote"><bdi>{{ row.quote }}</bdi></p>
              <p v-for="line in row.about" :key="line" class="says">{{ isolateFigures(line) }}</p>
              <CreditProof v-if="register === 'credits'" :credit="row.row" />
              <div v-if="row.standing === 'proposed'" class="acts">
                <ApprovalStep :approval="row.row.approval" :may="row.row.approval ? mayDecide : mayRecord" :action="t('legal.taxEntry.approve')" @ask="acts.askApproval(row.row)" @carry-out="acts.approve(row.row)" />
                <UiButton v-if="mayDecide" size="sm" variant="ghost" @click="acts.reject(row.row)">{{ t('legal.taxEntry.reject') }}</UiButton>
                <UiButton v-if="mayRecord" size="sm" variant="ghost" @click="acts.withdraw(row.row)">{{ t('legal.taxEntry.withdraw') }}</UiButton>
              </div>
              <div v-else-if="row.standing === 'carried' && (row.row.approval || mayRecord)" class="acts">
                <ApprovalStep v-if="row.row.approval" :approval="row.row.approval" :may="mayDecide" :action="t('legal.taxEntry.release')" @carry-out="acts.release(row.row)" />
                <template v-else>
                  <UiButton size="sm" @click="acts.revise(row.row)">{{ t('legal.taxEntry.revise') }}</UiButton>
                  <UiButton size="sm" variant="ghost" @click="acts.askRelease(row.row)">{{ t('legal.taxEntry.askRelease') }}</UiButton>
                </template>
              </div>
            </SheetPart>
          </Sheet>
        </template>
        <template v-if="mayRecord && (next || sizes.length === 0)" #foot><UiButton size="sm" :loading="dialog.opening.value === 'propose'" @click="acts.propose()">{{ word('propose') }}</UiButton></template>
      </ListAndReading>

      <HeldBackAbroad v-if="readsTheBooks" :may-record="mayRecord" @changed="list.load()" />

      <ExplainNotes :notes="notes" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.large { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.says { margin: var(--space-2) 0 0; max-width: 62ch; font-size: var(--type-1); line-height: var(--leading-body); }
.act { align-self: flex-start; margin: auto 0 0; padding-block-start: var(--space-3); }
button.act { padding-block-start: 0; }
.counts { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-7); margin: 0; font-size: var(--type-1); }
.counts > div { display: flex; flex-direction: column-reverse; }
.counts dd { margin: 0; font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
/* What no longer counts is there to be found again, and does not ask to be read. */
.gone { opacity: 0.72; }
.entry { margin-block-start: var(--frame-gap); }
.quote { margin: 0 0 var(--space-3); max-width: 46rem; font-size: var(--type-3); line-height: var(--leading-body); }
.acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: var(--space-4); }
</style>
