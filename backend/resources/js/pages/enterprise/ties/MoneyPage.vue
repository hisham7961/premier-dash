<script setup>
/*
 * Begin with a number and follow the money, or see how much of it hangs together.
 *
 * The page used to open on an empty search field, so a reader who had no number in hand was asked a question instead of
 * being told one. It now leads with how much of the money hangs together — a count of records, which may be added across
 * currencies where the amounts beside them may not — and the field is the first part of the sheet under it. Each amount
 * keeps its own currency and nothing is converted or summed. What cannot be tied says "Nothing" on most rows; that is
 * said once over the table and a row carries a figure only where something cannot be tied.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import SideLine from '../../../components/enterprise/ties/SideLine.vue';
import StateBlock from '../../../components/StateBlock.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const [route, router] = [useRoute(), useRouter()];
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const typed = ref(String(route.query.number ?? ''));
const number = computed(() => String(route.query.number ?? '').trim());
const found = useEnterpriseResource((ask) => (number.value === '' ? Promise.resolve({ data: [] }) : ask('/money/find', { number: number.value })), { also: () => [number.value] });
const sides = computed(() => found.data.value?.data ?? []);
const agreed = useEnterpriseResource((ask) => ask('/money/agreed'));
const count = (value) => formatNumber(value, { locale: locale.value });
const rows = computed(() => (agreed.data.value?.data ?? []).map((one, id) => ({
    ...one, id, what: sentenceOf(one.dataset.title, locale.value),
    /** In words, so that a row which says no more than its neighbours can be seen to say no more. */
    cannotSaid: one.cannot > 0 ? `${count(one.cannot)} ${one.cannot_amount?.currency ?? ''}`.trim() : word('nothingOfThem'),
})));
const search = () => router.replace({ path: route.path, query: { ...route.query, number: typed.value.trim() || undefined } });

/*
 * How much hangs together, as a count of records: amounts of different currencies may never be added, and counts may.
 * The figure answers the page before the register is read, and each amount in the register keeps its own currency.
 */
const all = computed(() => rows.value.reduce((sum, one) => sum + one.count, 0));
const tied = computed(() => rows.value.reduce((sum, one) => sum + one.tied, 0));
const cannot = computed(() => rows.value.reduce((sum, one) => sum + one.cannot, 0));
const finding = computed(() => (rows.value.length === 0 ? null : word('tiedFound', { tied: count(tied.value), all: count(all.value) })));
const facts = computed(() => (rows.value.length === 0 ? [] : [
    { key: 'cannot', label: word('cannotBe'), metric: { state: 'ok', value: cannot.value }, kind: 'count' },
    { key: 'kinds', label: word('kindsFact'), metric: { state: 'ok', value: rows.value.length }, kind: 'count' },
]));

const COLUMNS = computed(() => [{ key: 'what', label: word('what') }, { key: 'amount', label: word('all') }, { key: 'tied', label: word('tied') }, { key: 'cannotSaid', label: word('cannotBe') }]);
const grid = computed(() => sameForAll(COLUMNS.value, rows.value, {
    of: (row, key) => (key === 'cannotSaid' ? row.cannotSaid : null),
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row) => isUsual(row.cannotSaid, grid.value.usual.cannotSaid);
const hasCannot = computed(() => grid.value.columns.some(({ key }) => key === 'cannotSaid'));
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
const columns = computed(() => [
    { key: 'what', width: '34%', label: word('what'), primary: true },
    { key: 'amount', width: '22%', label: word('all'), numeric: true },
    { key: 'tied', width: '22%', label: word('tied'), numeric: true },
    ...(hasCannot.value ? [{ key: 'cannotSaid', width: '22%', label: word('cannotBe'), numeric: true, nothing: (row) => isQuiet(row) }] : []),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.money')" :subtitle="word('moneySubtitle')">
    <ResourceState :resource="agreed" :rows="5">
      <LeadArea v-if="rows.length > 0" :label="word('tied')" :metric="{ state: 'ok', value: all }" kind="count" :facts="facts">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <Sheet :title="word('agreedTitle')" :period="agreed.data.value ? word('agreedNote', { from: formatDate(agreed.data.value.meta.from, locale), to: formatDate(agreed.data.value.meta.to, locale) }) : null" :notes="forAll">
        <!-- The one act of the page: a number in hand, and both ways of it. -->
        <SheetPart :title="word('findTitle')" :note="word('numberHint')" beside>
          <form class="find" role="search" @submit.prevent="search">
            <UiField :label="word('number')" for-id="money-number"><UiInput id="money-number" v-model="typed" dir="auto" maxlength="120" /></UiField>
            <UiButton type="submit">{{ word('find') }}</UiButton>
          </form>
          <ResourceState v-if="number !== ''" :resource="found" :rows="2">
            <StateBlock v-if="sides.length === 0" state="empty" depth="line" :title="word('notFound')" :body="word('notFound')" />
            <ul v-else class="found"><li v-for="side in sides" :key="`${side.kind.key}${side.origin}${side.key}`"><SideLine :side="side" /></li></ul>
          </ResourceState>
        </SheetPart>
        <SheetPart flush>
          <StateBlock v-if="rows.length === 0" state="empty" depth="line" :title="word('nothingAsked')" :body="word('nothingAsked')" />
          <DataTable v-else :columns="columns" :rows="rows">
            <template #cell-what="{ row }">{{ row.what }}</template>
            <template #cell-amount="{ row }"><span class="sum"><ViewFigure v-if="row.amount" :metric="row.amount" /><small>{{ count(row.count) }}</small></span></template>
            <template #cell-tied="{ row }"><span class="sum"><ViewFigure v-if="row.tied_amount" :metric="row.tied_amount" /><small>{{ count(row.tied) }}</small></span></template>
            <!--
                Where nothing of a kind is left untied, the line over the table has already said so. It is still read
                out, so that whoever hears the page hears every kind whole.
            -->
            <template #cell-cannotSaid="{ row }">
              <span v-if="isQuiet(row)" class="asUsual">{{ row.cannotSaid }}</span>
              <span v-else-if="row.cannot > 0" class="sum"><ViewFigure v-if="row.cannot_amount" :metric="row.cannot_amount" /><small>{{ count(row.cannot) }}</small><small v-if="row.why">{{ sentenceOf(row.why, locale) }}</small></span>
              <span v-else class="none">{{ row.cannotSaid }}</span>
            </template>
          </DataTable>
        </SheetPart>
      </Sheet>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.find { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3); margin-bottom: var(--space-4); }
.find > :first-child { flex: 0 1 340px; }
.found { list-style: none; margin: 0; padding: 0; }
.found li { padding: var(--space-3) 0; border-top: 1px solid var(--border); }
.found li:first-child { border-top: 0; }
.sum { display: grid; gap: var(--space-1); }
.sum small, .none { font-size: var(--type-1); color: var(--text-muted); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
