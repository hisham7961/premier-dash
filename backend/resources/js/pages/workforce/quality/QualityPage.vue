<script setup>
/*
 * The quality of an office: how many results wait for a review and on whose desk, and beside it the one that waits for the reader, taken from
 * there. Under it what the reviews of these days said. Then the checks as dots, those that did not hold by name, and what the reviews found.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import DesksWaiting from '../../../components/workforce/quality/DesksWaiting.vue';
import DotCount from '../../../components/layout/DotCount.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import ResourceState from '../../../components/ResourceState.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import Verdicts from '../../../components/workforce/quality/Verdicts.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { amidLine, inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`workforce.quality.overview.${key}`, values);
/** Every one that waits comes from their list, for the overview names only the first of them. Where the list cannot be had, those stand alone. */
const quality = useWorkforceResource(async (ask) => {
    const [answer, waiting] = await Promise.all([ask('/quality'), ask('/quality/reviews', { state: 'waiting', per_page: 50 }).catch(() => null)]);

    return { ...answer, waiting: waiting?.data ?? null };
});
const now = computed(() => quality.data.value?.data ?? null);
const reader = `u${auth.user?.id}`;
const isEarlier = (one, other) => one.asked_at.localeCompare(other.asked_at) || one.id - other.id;
const queue = computed(() => { const known = quality.data.value.waiting ?? []; return [...known, ...now.value.needs_a_look.filter(({ id }) => !known.some((one) => one.id === id))].sort(isEarlier); });
const count = (value) => formatNumber(value, { locale: locale.value });
const counted = (value) => ({ state: 'ok', value: String(value) });
const reviews = (query) => `/workforce/quality/reviews?${query}`;

const waits = computed(() => now.value.waiting.all > 0);
const mine = computed(() => queue.value.filter(({ reviewer }) => reviewer?.id === reader));
const needs = computed(() => mine.value.slice(0, 1).map((one) => ({
    key: one.id, kind: word('mine'), to: one.to, title: one.order.title ?? t('workforce.quality.review.noTitle'),
    note: isolateFigures(inOneLine([one.made_by && `${t('workforce.quality.review.madeBy')} ${inLocale(one.made_by, 'name', locale.value)}`, amidLine(saidIn(one.why, locale.value))].filter(Boolean), locale.value)),
})));
/** The one reason all of them wait for goes on after the name of the lead; with more than one, each has its count (`facts`). */
const forAll = computed(() => { const kinds = [['due', 'due'], ['sample', 'sample'], ['third_look', 'thirdLook']].filter(([key]) => now.value.waiting[key] > 0); return kinds.length === 1 ? amidLine(word(kinds[0][1])) : null; });
/** Why they wait, where they do not all wait for the same reason. */
const facts = computed(() => {
    const kinds = [['due', 'due', 'due'], ['sample', 'sample', 'sample'], ['third_look', 'thirdLook', 'third_look']].filter(([key]) => now.value.waiting[key] > 0);

    return kinds.length > 1 ? kinds.map(([key, name, kind]) => ({ key, label: word(name), kind: 'count', metric: counted(now.value.waiting[key]), to: reviews(`state=waiting&kind=${kind}`), tone: key === 'third_look' ? 'warning' : null })) : [];
});
/** What goes on after the name of a piece is no sentence of its own. */
const goesOn = (said) => isolateFigures(amidLine(said).replace(/\.$/, ''));
const lately = computed(() => goesOn(word('inDays', { n: now.value.days })));
/** Nothing waits, was judged, checked or found: no result has come yet. */
const isBare = computed(() => now.value.waiting.all + now.value.given.all + now.value.checks.length + now.value.needs_a_look.length + issues.value.length === 0);
const checks = computed(() => now.value.checks.map((one) => ({ ...one, id: one.key })));
const failing = computed(() => checks.value.filter(({ failed }) => failed > 0).sort((one, other) => other.failed - one.failed));
const holding = computed(() => checks.value.filter(({ failed }) => failed === 0));
const checkColumns = computed(() => [{ key: 'name', label: word('check') }, { key: 'failed', label: word('failed'), numeric: true, align: 'end' }, { key: 'made', label: word('made'), numeric: true, align: 'end' }]);
const issues = computed(() => now.value.issues);
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.quality')" :subtitle="word('subtitle')">
    <QualityTabs />
    <ResourceState :resource="quality" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[200, 200]" @retry="again" /></template>
      <NothingYet v-if="now && isBare" shape="columns" :text="word('noneGiven')" :means="`${word('noChecks')} ${word('nothingWaits')}. ${word('noPromise')}`"><OpenableLink to="/workforce/quality/rules">{{ t('workforce.quality.pages.rules') }}</OpenableLink></NothingYet>
      <div v-else-if="now" class="parts">
        <LeadArea v-if="waits" :label="word('waiting')" :period="forAll" kind="count" :metric="counted(now.waiting.all)" :facts="facts" :finding="now.waiting.oldest_at ? word('oldest', { when: formatDateTime(now.waiting.oldest_at, locale) }) : null" form="step" stacked>
          <DesksWaiting :all="now.waiting.all" :reviews="queue" :reader="reader" :own="now.waiting.mine" />
          <template #beside="{ grips }">
            <NeedsYou v-if="needs.length > 0" :title="word('mine')" :items="needs" :nothing="word('nothingWaits')" :grips="grips">
              <template #first>
                <ul v-if="mine.length > 1" class="also"><li v-for="one in mine.slice(1, 4)" :key="one.id"><OpenableName :to="one.to"><bdi>{{ one.order.title ?? t('workforce.quality.review.noTitle') }}</bdi></OpenableName></li></ul>
              </template>
              <template #acts="{ item }"><UiButton variant="primary" :to="item.to">{{ word('take') }}</UiButton></template>
            </NeedsYou>
            <Tile v-else :title="word('given')" :period="lately" :grips="grips"><Verdicts :given="now.given" /></Tile>
          </template>
          <template #others>
            <Tile v-if="needs.length > 0" :title="word('given')" :period="lately"><Verdicts :given="now.given" /></Tile>
            <Tile v-else :title="word('issues')" :period="lately">
              <p v-if="issues.length === 0" class="note">{{ word('noIssues') }}</p>
              <ul v-else class="found"><li v-for="one in issues" :key="one.code"><b>{{ count(one.count) }}</b><span>{{ saidIn(one, locale) }}</span><DotCount :count="one.count" hue="amber" :lines="3" /></li></ul>
            </Tile>
          </template>
        </LeadArea>
        <LeadArea v-else :label="word('given')" :period="lately" kind="count" :metric="now.given.all > 0 ? counted(now.given.all) : null" :statement="now.given.all > 0 ? null : word('noneGiven')" :finding="`${word('nothingWaits')}.`">
          <Verdicts v-if="now.given.all > 0" :given="now.given" />
        </LeadArea>

        <TileGrid>
          <Tile :title="word('checks')" :wide="needs.length > 0 || !waits ? 7 : 12" :period="checks.length > 0 ? goesOn(tn('workforce.quality.overview.results', now.results, { days: now.days })) : null">
            <p v-if="checks.length === 0" class="note">{{ word('noChecks') }}</p>
            <template v-else>
              <div class="tests"><DotCount :count="holding.length" :of="checks.length" hue="teal" large :most="60" /><p v-if="failing.length === 0" class="held">{{ word('noneFailed') }}</p></div>
              <DataTable v-if="failing.length > 0" :columns="checkColumns" :rows="failing" :most="8">
                <template #cell-name="{ row }"><span class="named">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
                <template #cell-failed="{ row }"><strong>{{ count(row.failed) }}</strong></template>
                <template #cell-made="{ row }">{{ count(row.made) }}</template>
              </DataTable>
            </template>
            <FoldedPart v-if="holding.length > 0" :label="word('held')">
              <DataTable :columns="checkColumns.filter(({ key }) => key !== 'failed')" :rows="holding" :most="20">
                <template #cell-name="{ row }"><span class="named">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
                <template #cell-made="{ row }">{{ count(row.made) }}</template>
              </DataTable>
            </FoldedPart>
          </Tile>
          <Tile v-if="needs.length > 0 || !waits" :title="word('issues')" :wide="5" :period="lately">
            <p v-if="issues.length === 0" class="note">{{ word('noIssues') }}</p>
            <ul v-else class="found"><li v-for="one in issues" :key="one.code"><b>{{ count(one.count) }}</b><span>{{ saidIn(one, locale) }}</span><DotCount :count="one.count" hue="amber" :lines="3" /></li></ul>
          </Tile>
        </TileGrid>
        <p class="note">{{ word('noPromise') }}</p>
      </div>
    </ResourceState>
  </WorkforcePage>
</template>

<style scoped>
.parts { display: flex; flex-direction: column; gap: var(--space-4); }
.parts > * { min-width: 0; }
.note { margin: var(--space-2) 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.held { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-name); }
.also { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); }
.also li { padding-block-start: var(--space-2); border-block-start: 1px solid currentColor; }
.named { display: grid; }
.named small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); white-space: normal; }
/* What the dots come to stands beside them where there is room, so the piece is as low as one row of them. */
.tests { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-6); margin-block-end: var(--space-3); }
.tests > :first-child { flex: 2 1 320px; min-inline-size: 0; }
.tests .held { flex: 1 1 200px; text-wrap: balance; }
.found { display: grid; margin: 0; padding: 0; list-style: none; }
.found li { display: grid; grid-template-columns: auto minmax(0, 1fr) minmax(6rem, 1fr); align-items: center; gap: var(--space-4); padding-block: var(--space-3); font-size: var(--type-2); }
.found li + li { border-block-start: 1px solid var(--line); }
.found b { min-inline-size: 1.4em; font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-figure); font-variant-numeric: tabular-nums; }
</style>
