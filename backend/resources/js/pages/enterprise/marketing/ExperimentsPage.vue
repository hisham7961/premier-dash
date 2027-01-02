<script setup>
/*
 * What was tried in advertising. What did our tries show, and which of them wants me now? The ones that were read lead, each as the span its
 * difference lies in, all on one scale around nought. Beside them, on lime, the one that is over and that nobody has read, to be entered from
 * here; and the one that runs, along its days. Under both the register, which says the state only where a row is not the usual one.
 *
 * How many are over and unread, and which were read last, is asked of the same list by its own filter: this page holds twenty-five rows of
 * however many, so counting the ones in hand would answer another question on every page.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import DaysOfTrial from '../../../components/enterprise/marketing/DaysOfTrial.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NextOfTrial from '../../../components/enterprise/marketing/NextOfTrial.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SpanOfDifference from '../../../components/enterprise/marketing/SpanOfDifference.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import { STATES, hasEndedEarly, isCompared } from '../../../lib/enterprise/experiments.js';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { listOver } from '../../../composables/centerList.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useExperimentActs } from '../../../composables/useExperimentActs.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/experiments', own), ['state']);
const { rows, meta, filters, set } = list;
const acts = useExperimentActs(list.resource.load);
const { dialog, write } = acts;
const mayWrite = computed(() => useAuthStore().can('enterprise.improve'));

const unread = useEnterpriseResource((ask) => ask('/experiments', { state: 'ended', per_page: 1 }));
const unreadCount = computed(() => unread.data.value?.meta?.total ?? null);
const waits = computed(() => (unread.data.value?.data ?? []).find(({ state }) => state === 'ended') ?? null);
const wereRead = useEnterpriseResource((ask) => ask('/experiments', { state: 'read' }));
/** So many spans are read at a glance. The rest, and those of too few people to say anything, stand in the register under their own lens. */
const MOST = 5;
const compared = computed(() => (wereRead.data.value?.data ?? [])
    .filter((one) => isCompared(one) && one.verdict !== 'too_little').slice(0, MOST));
const howMany = computed(() => (wereRead.data.value?.meta?.total > compared.value.length ? word('latestOf', { n: compared.value.length, all: wereRead.data.value.meta.total }) : null));
/** What runs is told by the list itself, which names it first. Narrowed to another state the list no longer knows, and what it said stays. */
const running = ref(null);
watch(() => list.resource.data.value, (now) => { unread.load(); wereRead.load(); if (now && ['', undefined, 'running'].includes(filters.value.state)) running.value = rows.value.find(({ state }) => state === 'running') ?? null; }, { immediate: true });
const isComing = computed(() => unread.data.value === null && !unread.error.value || wereRead.data.value === null && !wereRead.error.value);
const way = (one) => ({ path: `/enterprise/marketing/experiments/${one.id}`, query: entityOf(route) });
/** The one that wants somebody first: what is over and unread, or else what runs. */
const open = computed(() => waits.value ?? running.value);
/** Whether a piece stands over the list, or will once its answers are here. */
const isLed = computed(() => isComing.value || compared.value.length > 0 || open.value !== null);
const isBoth = computed(() => waits.value !== null && running.value !== null);

/* "All of them" is not a state of an experiment: it is the lens that clears the narrowing, and it is named apart. */
const on = computed(() => (STATES.includes(filters.value.state) ? filters.value.state : 'all'));
const lenses = computed(() => [
    { key: 'all', label: word('lenses.all'), held: null },
    // The whole path, not `word`: a key a list puts together is read from the top by `i18n.test.mjs`, which cannot see
    // what half a helper adds, and a lens whose label went missing would reach the reader as a raw dotted key.
    ...STATES.map((key) => ({ key, label: t(`enterprise.marketing.states.${key}`), held: null })),
]);
const choose = (key) => set({ state: key === 'all' ? '' : key });

/*
 * The state most of the rows share, said once under the count. A word on row after row hides the row that differs,
 * and here that row is the experiment somebody has to go and read.
 */
const usual = computed(() => theUsual(rows.value.map((row) => row.state)));

/** Only the state that wants somebody keeps a colour. Running, drafted and read are plain words. */
const TONE = { ended: 'warning' };

const daysOf = ({ starts_on: from, ends_on: to }) => (from === null
    ? word('noDays')
    : to === null
        ? word('since', { from: formatDate(from, locale.value) })
        : word('fromTo', { from: formatDate(from, locale.value), to: formatDate(to, locale.value) }));

const lines = computed(() => rows.value.map((row) => ({
    key: row.id,
    name: row.title,
    to: way(row),
    about: [inOneLine([
        daysOf(row),
        amidLine(word(row.result ? `results.${row.result}` : `controls.${row.control}`)),
        row.verdict ? amidLine(word(`verdicts.${row.verdict}`)) : null,
        hasEndedEarly(row) ? amidLine(word('endedBefore')) : null,
    ].filter(Boolean), locale.value)],
    state: row.state === usual.value ? null : word(`states.${row.state}`),
    tone: TONE[row.state] ?? 'neutral',
})));

const notes = computed(() => [
    usual.value ? t('enterprise.ground.usualRow', { label: word('state'), value: word(`states.${usual.value}`) }) : null,
    word('chanceOnly'),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.marketing.pages.experiments')" :purpose="word('subtitle')">
    <template v-if="mayWrite && (rows.length > 0 || list.isNarrowed.value || list.resource.error.value)" #actions><UiButton :variant="waits ? 'secondary' : 'primary'" @click="write">{{ word('write.open') }}</UiButton></template>
    <ResourceState :resource="list.resource" page>
      <template #coming="{ state, closed, again }">
        <!-- Where it fails narrowed, what it is narrowed by stays, so that it can be taken away. -->
        <Register v-if="list.isNarrowed.value && !['loading', 'forbidden'].includes(state)" opening="line" lost :label="word('noun')" :noun="word('noun')" :lenses="lenses" :on="on" @lens="choose"><StateBlock :state="state" :rows="6" v-bind="closed" @retry="again" /></Register>
        <PageComing v-else :state="state" form="step" :wide="8" :rows="[320]" @retry="again" />
      </template>
      <NothingYet v-if="rows.length === 0 && !list.isNarrowed.value" :text="word('nothingTried')" :means="word('nothingTriedShows')">
        <UiButton v-if="mayWrite" variant="primary" @click="write">{{ word('write.open') }}</UiButton>
      </NothingYet>
      <template v-else>
        <PageComing v-if="isComing" state="loading" form="step" :wide="8" :rows="[320]" />
        <Tile v-else-if="compared.length > 0 && !open" rank="lead" :title="word('showed')" :period="howMany" :wide="12"><SpanOfDifference :items="compared" :to="way" /></Tile>
        <Gripping v-else-if="open" form="step" :stacked="isBoth" :wide="8" :rows="isBoth ? [170, 170] : [compared.length > 0 ? 220 + compared.length * 20 : 260]">
          <template #lead="{ grips }">
            <Tile v-if="compared.length > 0" rank="lead" :title="word('showed')" :period="howMany" :wide="12" :grips="grips"><SpanOfDifference :items="compared" :to="way" /></Tile>
            <!-- Before one was read there is no answer to show: the one that is open leads with its question, along its days. -->
            <Tile v-else rank="lead" :title="word('asked')" :wide="12" :grips="grips">
              <p class="name"><OpenableLink :to="way(open)"><bdi>{{ open.title }}</bdi></OpenableLink></p>
              <p class="asks" dir="auto">{{ open.question }}</p>
              <DaysOfTrial :one="open" />
            </Tile>
          </template>
          <template #beside="{ grips }">
            <Tile v-if="compared.length > 0 && !waits" hue="sky" :title="word('runsNow')" :wide="12" :grips="grips"><p class="name name--small"><OpenableLink :to="way(running)"><bdi>{{ running.title }}</bdi></OpenableLink></p><DaysOfTrial :one="running" inked /></Tile>
            <NextOfTrial v-else :one="open" :may="mayWrite" :to="compared.length > 0 ? way(open) : null" :title="waits ? word('endedNotRead') : null" :grips="grips" @act="acts[$event](open)" />
          </template>
          <Tile v-if="isBoth" hue="sky" :title="word('runsNow')" :wide="12"><p class="name name--small"><OpenableLink :to="way(running)"><bdi>{{ running.title }}</bdi></OpenableLink></p><DaysOfTrial :one="running" inked /></Tile>
        </Gripping>
        <!-- Nothing read and nothing under way: no piece leads over the list, and its own head does. -->
        <Register :class="{ under: isLed }" :opening="isLed ? 'line' : 'band'" :label="word('noun')" :noun="word('noun')" :held="meta?.total ?? rows.length" :notes="notes" :lenses="lenses" :on="on" @lens="choose">
          <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneInLens')" :retryable="false" />
          <RowList v-else :rows="lines" />
          <template v-if="meta && meta.last_page > 1" #foot><TablePager :meta="meta" @page="(page) => set({ page })" /></template>
        </Register>
      </template>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.name { max-inline-size: 34ch; margin: var(--space-3) 0 0; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.name--small { font-size: var(--type-3); }
.asks { max-inline-size: 60ch; margin: var(--space-2) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.under { margin-block-start: var(--space-4); }
@media (max-width: 640px) { .name:not(.name--small) { font-size: var(--type-4); } }
</style>
