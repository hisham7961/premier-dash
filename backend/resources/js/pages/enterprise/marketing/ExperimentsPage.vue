<script setup>
/*
 * What was tried in advertising (T3 register).
 *
 * **The question.** Of everything tried, which of it wants me?
 *
 * **What leads.** How many experiments there are, and on the signal the ones that have ended and nobody has read —
 * the only state on this page that is somebody's to act on. The second count is the server's own: the same list
 * asked for one row under `state=ended`, which is a filter the endpoint already takes.
 *
 * **What moves.** A table of five columns, with a coloured chip on every row and two columns of readings, becomes
 * lines: the name, and under it the days and how it was compared, which are sentences and not figures. The state is
 * said once under the count where the rows agree on it, and a row carries the word only where it differs — and only
 * `ended` keeps a colour, because it is the one that wants somebody. "Chance alone can move a figure" stays, under
 * the count where the reader meets it before the rows rather than after them.
 */
import { computed, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StateBlock from '../../../components/StateBlock.vue';
import TablePager from '../../../components/TablePager.vue';
import UiButton from '../../../components/UiButton.vue';
import { STATES, hasEndedEarly } from '../../../lib/enterprise/experiments.js';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { listOver } from '../../../composables/centerList.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useComing } from '../../../composables/useComing.js';
import { useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useExperimentActs } from '../../../composables/useExperimentActs.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, own) => ask('/experiments', own), ['state']);
const { rows, meta, filters, set } = list;
const { dialog, write } = useExperimentActs(list.resource.load);
const mayWrite = computed(() => useAuthStore().can('enterprise.improve'));

/*
 * How many have ended and been left unread, counted by the server and not here: this page holds twenty-five rows of
 * however many, so counting the ones in hand would answer a different question on every page.
 */
const unread = useEnterpriseResource((ask) => ask('/experiments', { state: 'ended', per_page: 1 }));
const unreadCount = computed(() => unread.data.value?.meta?.total ?? null);
const isComing = useComing(unread);
watch(() => list.resource.data.value, () => unread.load(), { immediate: true });

/* "All of them" is not a state of an experiment: it is the lens that clears the narrowing, and it is named apart. */
const on = computed(() => (STATES.includes(filters.state) ? filters.state : 'all'));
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
    to: { path: `/enterprise/marketing/experiments/${row.id}`, query: entityOf(route) },
    about: [
        daysOf(row),
        word(row.result ? `results.${row.result}` : `controls.${row.control}`),
        row.verdict ? word(`verdicts.${row.verdict}`) : null,
        hasEndedEarly(row) ? word('endedBefore') : null,
    ],
    state: row.state === usual.value ? null : word(`states.${row.state}`),
    tone: TONE[row.state] ?? 'neutral',
})));

const notes = computed(() => [
    usual.value ? t('enterprise.ground.usualRow', { label: word('state'), value: word(`states.${usual.value}`) }) : null,
    word('chanceOnly'),
]);
</script>

<template>
  <EnterprisePage :title="t('enterprise.marketing.pages.experiments')">
    <ResourceState :resource="list.resource" :rows="5">
      <NothingYet v-if="rows.length === 0 && !list.isNarrowed.value" :text="word('nothingTried')" :means="word('subtitle')">
        <UiButton v-if="mayWrite" variant="primary" @click="write">{{ word('write.open') }}</UiButton>
      </NothingYet>
      <Register
        v-else
        :label="word('noun')"
        :noun="word('noun')"
        :held="meta?.total ?? rows.length"
        :notes="notes"
        :exception="{ key: 'ended', label: word('endedNotRead'), held: unreadCount, lens: 'ended' }"
        :awaits="isComing"
        :lenses="lenses"
        :on="on"
        @lens="choose"
      >
        <template v-if="mayWrite" #acts><UiButton variant="primary" @click="write">{{ word('write.open') }}</UiButton></template>

        <StateBlock v-if="rows.length === 0" state="empty" depth="line" :body="word('noneInLens')" :retryable="false" />
        <RowList v-else :rows="lines" bare />

        <template v-if="meta && meta.last_page > 1" #foot>
          <TablePager :meta="meta" @page="(page) => set({ page })" />
        </template>
      </Register>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>
