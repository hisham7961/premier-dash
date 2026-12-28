<script setup>
/*
 * What difference may pass, up to where one person decides alone, and what waits for a second person.
 *
 * The page is asked one thing: how much may pass without anybody deciding? That answer was a column saying "The smallest
 * coin" on row after row, with "Not set" beside it on every row and a button after that. The usual answer is now said
 * once, large, and a kind of difference carries a figure only where somebody set one. What waits for a second person
 * stands first, where what waits always stands.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RequestCard from '../../../components/enterprise/ties/RequestCard.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useMoneyActs } from '../../../composables/useMoneyActs.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const answer = useEnterpriseResource((ask) => ask('/cases/tolerances'));
const nothingPasses = (one) => word(one.key === 'by_hand' ? 'nobodyAlone' : 'smallestCoin');
const rules = computed(() => (answer.data.value?.data.rules ?? []).map((one) => ({
    ...one,
    id: one.key,
    title: sentenceOf(one.title, locale.value),
    /** What may pass, in words, so that what repeats itself can be seen to repeat itself. */
    passes: one.now ? [one.now.amount?.value ?? '', one.now.percent ? word('orPercent', { percent: one.now.percent }) : ''].filter(Boolean).join(' ') : nothingPasses(one),
    since: one.now ? `${one.now.approved_by}, ${formatDate(one.now.since, locale.value)}` : one.proposed ? null : word('notSet'),
})));
const requests = computed(() => answer.data.value?.data.requests ?? []);
const { dialog, propose, approve, refuse } = useMoneyActs(answer.load);

/*
 * What may pass and who approved it say the same thing on nearly every kind of difference while nothing is set. Each is
 * said once over the table, and a kind carries its own words only where somebody set a figure for it.
 */
const COLUMNS = computed(() => [{ key: 'title', label: word('kind') }, { key: 'passes', label: word('mayPass') }, { key: 'since', label: word('approvedBy') }, { key: 'act', label: '' }]);
const grid = computed(() => sameForAll(COLUMNS.value, rules.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row, key) => isUsual(row[key] ?? null, grid.value.usual[key]);
const has = (key) => grid.value.columns.some((one) => one.key === key);
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
/** Where every kind of difference says the same, that is the answer of the page and it is said once, large. */
const theirs = computed(() => rules.value.filter(({ now }) => now !== null));
const statement = computed(() => (rules.value.length === 0 || theirs.value.length === rules.value.length ? null : grid.value.usual.passes ?? nothingPasses(rules.value.find(({ now }) => now === null))));
const finding = computed(() => (rules.value.length === 0 ? null
    : word(theirs.value.length === 0 ? 'noneSet' : 'someSet', { n: rules.value.length, set: theirs.value.length })));

const columns = computed(() => [
    { key: 'title', width: '46%', label: word('kind'), primary: true },
    ...(has('passes') ? [{ key: 'passes', width: '22%', label: word('mayPass'), nothing: (row) => isQuiet(row, 'passes') }] : []),
    ...(has('since') ? [{ key: 'since', width: '20%', label: word('approvedBy'), nothing: (row) => isQuiet(row, 'since') }] : []),
    { key: 'act', width: '12%', label: '', align: 'end' },
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.tolerances')" :subtitle="word('tolerancesSubtitle')">
    <ResourceState :resource="answer" :rows="6">
      <LeadArea v-if="rules.length > 0" :label="word('mayPass')" :statement="statement"
                :metric="statement === null ? { state: 'ok', value: theirs.length } : null" kind="count"
                :facts="requests.length > 0 ? [{ key: 'waiting', label: word('waiting'), metric: { state: 'ok', value: requests.length }, kind: 'count' }] : []">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <Sheet :title="word('kind')" :notes="forAll">
        <!-- What waits for a second person stands first, where what waits always stands. -->
        <SheetPart v-if="requests.length > 0" :title="word('waiting')">
          <RequestCard v-for="one in requests" :key="one.id" :request="one" @approve="approve" @refuse="refuse">
            <ViewFigure v-if="one.amount" :metric="one.amount" signed />
            <OpenableLink v-if="one.case" :to="{ path: `/enterprise/cases/${one.case}`, query: entityOf(route) }">{{ word('openCase') }}</OpenableLink>
          </RequestCard>
        </SheetPart>
        <SheetPart flush>
          <DataTable :columns="columns" :rows="rules">
            <template #cell-title="{ row }">{{ row.title }}</template>
            <!--
                Where a kind of difference says no more than the line over the table, it is not printed again. It is
                still read out, so that whoever hears the page hears every kind with what may pass of it.
            -->
            <template #cell-passes="{ row }">
              <span v-if="isQuiet(row, 'passes')" class="asUsual">{{ row.passes }}</span>
              <template v-else-if="row.now"><ViewFigure :metric="row.now.amount" /><template v-if="row.now.percent"> {{ word('orPercent', { percent: row.now.percent }) }}</template></template>
              <span v-else class="none">{{ row.passes }}</span>
            </template>
            <template #cell-since="{ row }"><span v-if="isQuiet(row, 'since')" class="asUsual">{{ row.since }}</span><span v-else :class="row.now ? null : 'none'">{{ row.since }}</span></template>
            <template #cell-act="{ row }"><span v-if="row.proposed" class="none">{{ word('waitsForOther') }}</span><UiButton v-else size="sm" variant="ghost" @click="propose(row)">{{ word('propose.act') }}</UiButton></template>
          </DataTable>
        </SheetPart>
      </Sheet>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
</style>
