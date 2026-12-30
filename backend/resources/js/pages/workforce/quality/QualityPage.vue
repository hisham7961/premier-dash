<script setup>
/*
 * The quality of an office: what waits for a review leads over the faces of those who did it, and what waits for the reader stands beside it
 * and is taken from there. Then how results were judged, the others that wait, and what did not hold. A check that held is named behind one line.
 */
import { computed } from 'vue';
import DataTable from '../../../components/DataTable.vue';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenableName from '../../../components/OpenableName.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import QualityTabs from '../../../components/workforce/quality/QualityTabs.vue';
import QueueOfWork from '../../../components/workforce/quality/QueueOfWork.vue';
import ResourceState from '../../../components/ResourceState.vue';
import ReviewList from '../../../components/workforce/quality/ReviewList.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import Verdicts from '../../../components/workforce/quality/Verdicts.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import { formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { inLocale, inOneLine, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`workforce.quality.overview.${key}`, values);
const quality = useWorkforceResource((ask) => ask('/quality'));
const now = computed(() => quality.data.value?.data ?? null);
const count = (value) => formatNumber(value, { locale: locale.value });
const counted = (value) => ({ state: 'ok', value: String(value) });
const reviews = (query) => `/workforce/quality/reviews?${query}`;

const waits = computed(() => now.value.waiting.all > 0);
const mine = computed(() => now.value.needs_a_look.filter(({ reviewer }) => reviewer?.id === `u${auth.user?.id}`));
const others = computed(() => now.value.needs_a_look.filter((one) => !mine.value.includes(one)));
const needs = computed(() => mine.value.slice(0, 1).map((one) => ({
    key: one.id, kind: word('mine'), to: one.to, title: one.order.title ?? t('workforce.quality.review.noTitle'),
    note: isolateFigures(inOneLine([one.made_by && `${t('workforce.quality.review.madeBy')} ${inLocale(one.made_by, 'name', locale.value)}`, saidIn(one.why, locale.value)].filter(Boolean), locale.value)),
})));
/** Yours, and why the others wait where they do not all wait for the same reason. */
const facts = computed(() => {
    const kinds = [['due', 'due', 'due'], ['sample', 'sample', 'sample'], ['third_look', 'thirdLook', 'third_look']].filter(([key]) => now.value.waiting[key] > 0);
    const fact = (key, name, value, query, tone) => ({ key, label: word(name), kind: 'count', metric: counted(value), to: reviews(query), tone });

    return [
        now.value.waiting.mine > 0 ? fact('mine', 'mine', now.value.waiting.mine, 'state=waiting&reviewer=me') : null,
        ...(kinds.length > 1 ? kinds.map(([key, name, kind]) => fact(key, name, now.value.waiting[key], `state=waiting&kind=${kind}`, key === 'third_look' ? 'warning' : null)) : []),
    ].filter(Boolean);
});
const byWhom = computed(() => isolateFigures(word('byWhom', { people: count(now.value.given.by_people), ai: count(now.value.given.by_ai) })));
/** Nothing waits, was judged, checked or found: no result has come yet. */
const isBare = computed(() => now.value.waiting.all + now.value.given.all + now.value.checks.length + now.value.needs_a_look.length + issues.value.length === 0);
const checks = computed(() => now.value.checks.map((one) => ({ ...one, id: one.key })));
const failing = computed(() => checks.value.filter(({ failed }) => failed > 0).sort((one, other) => other.failed - one.failed));
const holding = computed(() => checks.value.filter(({ failed }) => failed === 0));
const checkColumns = computed(() => [{ key: 'name', label: word('check') }, { key: 'failed', label: word('failed'), numeric: true, align: 'end' }, { key: 'made', label: word('made'), numeric: true, align: 'end' }]);
const issueColumns = computed(() => [{ key: 'issue', label: word('issue') }, { key: 'count', label: word('times'), numeric: true, align: 'end' }]);
const issues = computed(() => now.value.issues.map((one) => ({ ...one, id: one.code })));
const more = computed(() => now.value.waiting.all - now.value.needs_a_look.length);
</script>

<template>
  <WorkforcePage :title="t('workforce.quality.pages.quality')" :subtitle="word('subtitle')">
    <QualityTabs />
    <ResourceState :resource="quality" :rows="8">
      <template #coming="{ state, closed, again }"><PageComing :state="state" :told="closed" form="step" :rows="[200, 200]" @retry="again" /></template>
      <NothingYet v-if="now && isBare" shape="columns" :text="word('noneGiven')" :means="`${word('noChecks')} ${word('nothingWaits')}. ${word('noPromise')}`"><OpenableLink to="/workforce/quality/rules">{{ t('workforce.quality.pages.rules') }}</OpenableLink></NothingYet>
      <div v-else-if="now" class="parts">
        <LeadArea v-if="waits" :label="word('waiting')" kind="count" :metric="counted(now.waiting.all)" :facts="facts" :finding="now.waiting.oldest_at ? word('oldest', { when: formatDateTime(now.waiting.oldest_at, locale) }) : null" form="step" stacked>
          <QueueOfWork :all="now.waiting.all" :reviews="now.needs_a_look" :mine="mine.map(({ id }) => id)" />
          <template v-if="needs.length > 0" #beside="{ grips }">
            <NeedsYou :title="word('mine')" :items="needs" :nothing="word('nothingWaits')" :grips="grips">
              <template #first>
                <ul v-if="mine.length > 1" class="also"><li v-for="one in mine.slice(1, 4)" :key="one.id"><OpenableName :to="one.to"><bdi>{{ one.order.title ?? t('workforce.quality.review.noTitle') }}</bdi></OpenableName></li></ul>
              </template>
              <template #acts="{ item }"><UiButton variant="primary" :to="item.to">{{ word('take') }}</UiButton></template>
            </NeedsYou>
          </template>
          <template #others>
            <Tile :title="word('given')" :period="isolateFigures(word('inDays', { n: now.days }))">
              <p v-if="now.given.all === 0" class="note">{{ word('noneGiven') }}</p>
              <template v-else><Verdicts :given="now.given" /><p class="note">{{ byWhom }}</p></template>
            </Tile>
          </template>
        </LeadArea>
        <LeadArea v-else :label="word('given')" :period="isolateFigures(word('inDays', { n: now.days }))" kind="count" :metric="now.given.all > 0 ? counted(now.given.all) : null" :statement="now.given.all > 0 ? null : word('noneGiven')" :finding="`${word('nothingWaits')}.`">
          <Verdicts v-if="now.given.all > 0" :given="now.given" />
          <template v-if="now.given.all > 0" #foot><p class="note">{{ byWhom }}</p></template>
        </LeadArea>

        <Tile v-if="others.length > 0 || more > 0" :title="word('next')" :period="word(mine.length > 0 ? 'oldestFirst' : 'nextOrder')">
          <ReviewList :reviews="others" once />
          <OpenableLink v-if="more > 0" class="more" :to="reviews('state=waiting')">{{ isolateFigures(tn('workforce.quality.overview.more', more)) }}</OpenableLink>
        </Tile>

        <TileGrid>
          <Tile :title="word('checks')" :wide="7" :period="checks.length > 0 ? isolateFigures(tn('workforce.quality.overview.results', now.results, { days: now.days })) : null">
            <p v-if="checks.length === 0" class="note">{{ word('noChecks') }}</p>
            <template v-else-if="failing.length === 0"><p class="held">{{ word('noneFailed') }}</p><p class="note">{{ isolateFigures(formatList(holding.map((one) => inLocale(one, 'name', locale)), locale)) }}</p></template>
            <DataTable v-else :columns="checkColumns" :rows="failing" :most="8">
              <template #cell-name="{ row }"><span class="named">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
              <template #cell-failed="{ row }"><strong>{{ count(row.failed) }}</strong></template>
              <template #cell-made="{ row }">{{ count(row.made) }}</template>
            </DataTable>
            <FoldedPart v-if="holding.length > 0" :label="word('held')">
              <DataTable :columns="checkColumns.filter(({ key }) => key !== 'failed')" :rows="holding" :most="20">
                <template #cell-name="{ row }"><span class="named">{{ inLocale(row, 'name', locale) }}<small>{{ inLocale(row, 'how', locale) }}</small></span></template>
                <template #cell-made="{ row }">{{ count(row.made) }}</template>
              </DataTable>
            </FoldedPart>
          </Tile>
          <Tile :title="word('issues')" :wide="5" :period="isolateFigures(word('inDays', { n: now.days }))">
            <p v-if="issues.length === 0" class="note">{{ word('noIssues') }}</p>
            <DataTable v-else :columns="issueColumns" :rows="issues" :most="8">
              <template #cell-issue="{ row }">{{ saidIn(row, locale) }}</template>
              <template #cell-count="{ row }">{{ count(row.count) }}</template>
            </DataTable>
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
.held { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.also { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); }
.also li { padding-block-start: var(--space-2); border-block-start: 1px solid currentColor; }
.named { display: grid; }
.named small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); white-space: normal; }
.more { display: inline-flex; align-items: center; min-height: 44px; font-weight: var(--weight-word); color: var(--brand-ink); }
</style>
