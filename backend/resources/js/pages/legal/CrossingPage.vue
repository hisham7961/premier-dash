<script setup>
/*
 * One supply, or one kind of supply or transfer: which way it went, who says so, and what the approved rules make of it.
 *
 * The first window answers with its direction over all that is on record, drawn as its ways (`SupplyWays`), and says the one step it
 * waits for. What the books say and what a person recorded are told apart in the drawing. A blank is unknown, and the page never fills
 * one in from an address.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AnswerList from '../../components/legal/crossBorder/AnswerList.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import DutyList from '../../components/legal/crossBorder/DutyList.vue';
import FactList from '../../components/legal/FactList.vue';
import FindingRows from '../../components/legal/FindingRows.vue';
import FoldedPart from '../../components/legal/FoldedPart.vue';
import Gripping from '../../components/layout/Gripping.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NotYetRecorded from '../../components/legal/products/NotYetRecorded.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import RecordState from '../../components/legal/RecordState.vue';
import SupplyNext from '../../components/legal/crossBorder/SupplyNext.vue';
import SupplyPaper from '../../components/legal/crossBorder/SupplyPaper.vue';
import SupplyWays from '../../components/legal/crossBorder/SupplyWays.vue';
import Tile from '../../components/layout/Tile.vue';
import TileGrid from '../../components/layout/TileGrid.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useRecordResource, useLegalEntity } from '../../composables/useLegalScope.js';
import { useSupplyActs } from '../../components/legal/crossBorder/useSupplyActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { asWritten, calledBy, inLocale, inOneLine } from '../../lib/bilingual.js';
import { missingText, routeText, valueText } from '../../lib/crossBorder.js';
import { formatDate, formatList, formatNumber } from '../../lib/format.js';

const route = useRoute();
const { t, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

/* A document's address and a kind's differ in one word, and so do their requests. */
const about = computed(() => route.meta.about);
const id = computed(() => Number(route.params.id));

const { entity, entityId } = useLegalEntity();
const resource = useRecordResource((entity, signal) => api.crossing(entity, about.value, id.value, signal), () => `${about.value}-${id.value}`);
const supply = computed(() => resource.data.value?.data ?? null);

const dialog = useDialog(() => resource.load());
const acts = useSupplyActs(dialog, entityId);
const say = computed(() => ({ t, locale: locale.value }));

const title = computed(() => (supply.value
    ? t(`legal.crossBorder.supply.titled.${about.value}`, { name: asWritten(supply.value.document?.name ?? supply.value.title) })
    : t('legal.crossBorder.title')));

const isData = computed(() => supply.value.record_kind === 'data_transfer');
const description = computed(() => supply.value.description);
const home = computed(() => entity.value?.jurisdiction?.country_code ?? entity.value?.country_code ?? null);
/** A kind has no paper: since when it holds, and who said so. */
const kindFacts = computed(() => (description.value ? [
    { key: 'since', label: t('legal.crossBorder.supply.since'), value: formatDate(description.value.effective_from, locale.value) },
    { key: 'until', label: t('legal.shared.until'), value: description.value.effective_to ? formatDate(description.value.effective_to, locale.value) : null },
    { key: 'by', label: t('legal.crossBorder.supply.byPeople'), value: inOneLine([asWritten(description.value.recorded_by), formatDate(description.value.recorded_at, locale.value)], locale.value), sentence: true },
    { key: 'note', label: t('legal.shared.note'), value: description.value.source_note },
] : []));
const books = computed(() => (supply.value.document && auth.can('finance.view') ? `/invoices/${id.value}` : null));
const ask = () => acts.ask(about.value, id.value, resource.load);
const said = (key) => t(`legal.crossBorder.supply.${key}`);
const correct = () => (supply.value.document
    ? acts.describe(supply.value)
    : acts.describeClass({ ...description.value, transaction_class: supply.value.title, record_kind: supply.value.record_kind }, description.value.id));

const confirm = () => acts.confirm({ ...description.value, says: supply.value.document?.name ?? supply.value.title });

/** The one step it waits for: nobody has said anything, something is missing, nobody has checked it, or no rule was asked. */
const step = computed(() => {
    const { missing, answers } = supply.value;
    const title = said('next');

    if (!description.value) return { key: 'describe', title, says: [missingText(missing, say.value), said('listNote')].filter(Boolean).join('. '), label: said('describe'), do: correct };
    if (missing.length > 0) return { key: 'correct', title, says: missingText(missing, say.value), label: said('correct'), do: correct };
    if (!description.value.is_confirmed) return { key: 'confirm', title: said('confirmNext'), says: said('notConfirmed'), label: said('confirm'), do: confirm };
    if (answers.length === 0) return { key: 'ask', title: said('says'), says: t('legal.crossBorder.answer.notAsked'), label: t('legal.crossBorder.answer.ask'), do: ask };

    return null;
});
/** What else can be done with it: everything but the step that stands on the lime. */
const others = computed(() => [
    description.value && step.value?.key !== 'correct' && { key: 'correct', label: said('correct'), do: correct },
    description.value && !description.value.is_confirmed && step.value?.key !== 'confirm' && { key: 'confirm', label: said('confirm'), do: confirm },
    step.value?.key !== 'ask' && { key: 'ask', label: t(supply.value.answers.length > 0 ? 'legal.crossBorder.answer.askAgain' : 'legal.crossBorder.answer.ask'), do: ask },
].filter(Boolean));
const notes = computed(() => (description.value && !description.value.is_confirmed && step.value?.key !== 'confirm' ? [said('notConfirmed')] : []));

/** The answers and the few duties that follow from them stand in one row; many duties take a row of their own. */
const hasFewDuties = computed(() => supply.value.obligations.length > 0 && supply.value.obligations.length < 4 && supply.value.answers.length > 0);
const share = computed(() => ({ 1: 12, 3: 4 })[supply.value.answers.length + (hasFewDuties.value ? 1 : 0)] ?? 6);

/** What it holds nothing of yet. A question that was never put is one of them. */
const lacks = computed(() => [
    ...supply.value.questions.filter((question) => !supply.value.answers.some((one) => one.question === question))
        .map((question) => ({ key: question, name: t(`legal.crossBorder.answer.question.${question}`), says: t('legal.crossBorder.answer.notAsked') })),
    supply.value.obligations.length === 0 && { key: 'duties', name: said('duties'), says: said('noDuties') },
].filter(Boolean));

const products = computed(() => supply.value.products.map((product) => ({
    ...product,
    key: product.product_id,
    name: product.name,
    about: asWritten(product.reference),
    state: product.classification ? t(`legal.crossBorder.moves.${product.classification.kind}`) : t('legal.crossBorder.supply.notClassified'),
    tone: product.classification ? 'neutral' : 'warning',
    says: product.classification?.basis,
})));

/* What a description says, on one line, for the ones that are not the record itself. */
const summed = (row) => ({
    ...row,
    says: formatList(['supply_kind', 'data_category', 'supplier_country', 'customer_country', 'storage_country', 'dispatch_country', 'destination_country']
        .map((field) => [field, valueText(field, row[field], say.value)])
        .filter(([, value]) => value !== null)
        .map(([field, value]) => `${t(`legal.crossBorder.field.${field}`)}: ${value}`), locale.value),
    note: row.source_note,
});
</script>

<template>
  <LegalPage :title="title" :purpose="t('legal.crossBorder.supply.oneSubtitle')" whose entity>
    <template v-if="supply && mayWrite" #actions>
      <UiButton v-for="one in others" :key="one.key" size="sm" @click="one.do()">{{ one.label }}</UiButton>
    </template>

    <RecordState :resource="resource" :title="t('legal.crossBorder.supply.missingTitle')" :body="t('legal.crossBorder.supply.missingBody')">
      <Gripping :form="step ? 'step' : 'plain'" :wide="7" stacked :rows="[168, 190]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.crossBorder.supply.directionLabel')" :wide="12" :grips="grips">
            <p class="direction">{{ t(`legal.crossBorder.direction.${supply.direction}`) }}</p>
            <p v-if="routeText(supply.countries, say)" class="route">{{ isolateFigures(routeText(supply.countries, say)) }}</p>
            <p v-for="note in notes" :key="note" class="note">{{ note }}</p>
            <SupplyWays :values="supply.values" :settled="supply.direction !== 'undetermined'" :is-data="isData" :home="home" />
          </Tile>
        </template>
        <template v-if="step || supply.document" #beside="{ grips }">
          <SupplyNext v-if="step" :step="step" :may-write="mayWrite" :grips="grips" />
          <SupplyPaper v-else :paper="supply.document" :to="books" :grips="grips" />
        </template>
        <SupplyPaper v-if="step && supply.document" :paper="supply.document" :to="books" />
        <Tile v-else-if="step && kindFacts.length > 0" :title="t(`legal.crossBorder.supply.kindOf.${supply.record_kind}`)" :wide="12"><FactList :facts="kindFacts" /></Tile>
      </Gripping>

      <TileGrid>
        <Tile v-if="supply.proposals.length > 0" :title="t('legal.crossBorder.supply.proposals')" icon="spark" tint="violet" :wide="12">
          <p class="note">{{ t('legal.crossBorder.supply.proposalsNote') }}</p>
          <DatedRecords :records="supply.proposals.map(summed)" :may-write="mayWrite" proposed @confirm="acts.confirm" @end="acts.refuse" />
        </Tile>
        <AnswerList :questions="supply.questions" :answers="supply.answers" :wide="share" />
        <Tile v-if="supply.obligations.length > 0" class="rows" :title="t('legal.crossBorder.supply.duties')" :wide="hasFewDuties ? share : 12"><DutyList :duties="supply.obligations" /></Tile>
        <Tile v-if="products.length > 0" class="rows products" :title="t('legal.crossBorder.supply.products')" :wide="12">
          <FindingRows :rows="products">
            <template v-if="mayWrite" #act="{ row }">
              <UiButton size="sm" variant="ghost" :aria-label="calledBy(t('legal.crossBorder.supply.classify'), row.name)" @click="acts.classify(row)">{{ t('legal.crossBorder.supply.classify') }}</UiButton>
            </template>
          </FindingRows>
        </Tile>
        <NotYetRecorded v-if="lacks.length > 0" :parts="lacks" />
      </TileGrid>

      <FoldedPart v-if="supply.earlier.length > 0" :label="t('legal.crossBorder.supply.earlier')" :says="formatNumber(supply.earlier.length, { locale })"><DatedRecords :records="supply.earlier.map(summed)" /></FoldedPart>
      <NoteLine marked :notes="[inLocale(resource.data.value.meta, 'note', locale)]" />
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.direction { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.route { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.note { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.rows { --table-inset: 0px; --table-ground: transparent; }
.rows :deep(.findings) { margin-block: calc(-1 * var(--space-3)) 0; }
/* What was on one invoice is many short names: two columns of them where they have the row. */
@media (min-width: 1100px) { .products.tile--row :deep(.findings:has(> :nth-child(4))) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: var(--space-7); } }
</style>
