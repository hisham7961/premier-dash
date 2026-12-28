<script setup>
/* One experiment: what was asked, how people were left out, what was counted, and what follows from it. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import UiButton from '../../../components/UiButton.vue';
import { hasEndedEarly, stepsOf } from '../../../lib/enterprise/experiments.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useExperimentActs } from '../../../composables/useExperimentActs.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const answer = useEnterpriseResource((ask) => ask(`/experiments/${route.params.experiment}`));
const one = computed(() => answer.data.value?.data ?? null);
const acts = useExperimentActs(answer.load);
const steps = computed(() => (one.value && useAuthStore().can('enterprise.improve') ? stepsOf(one.value) : []));
const number = (value, digits = 0) => formatNumber(value, { locale: locale.value, decimals: digits });
const day = (value) => (value === null ? word('noDays') : formatDate(value, locale.value));
const isOnItsDay = computed(() => !one.value.planned_until || one.value.planned_until === one.value.ends_on);
const plan = computed(() => [
    ['question', one.value.question], ['expected', one.value.expected], ['changed', one.value.changed], ['measure', word(`measures.${one.value.measure}`)], ['place', one.value.place], ['firstDay', day(one.value.starts_on)], ['lastDay', day(one.value.ends_on)], ...(isOnItsDay.value ? [] : [['plannedUntil', day(one.value.planned_until)]]),
    ['control', word(`controls.${one.value.control}`)], ['controlHow', one.value.control_how], ['leftOutPercent', one.value.left_out_percent === null ? null : number(one.value.left_out_percent)],
].map(([key, value]) => ({ key, label: word(key), value, sentence: true })));
const rate = (key) => one.value.measured?.[key === 'shown' ? 'rate_shown' : 'rate_left_out'] ?? null;
const groups = computed(() => one.value.groups.map((group) => ({ ...group, id: group.key, rate: rate(group.key) })));
const columns = () => [{ key: 'name', label: word('group'), primary: true }, { key: 'people', label: word('people'), numeric: true }, { key: 'results', label: word('counted'), numeric: true }, { key: 'rate', label: word('ofAHundred'), numeric: true }];
const seen = computed(() => {
    const its = one.value.measured;

    return !its?.difference ? [] : [
        ['difference', word('points', { by: number(its.difference, 2) })], ['span', word('fromToPoints', { from: number(its.from, 2), to: number(its.to, 2) })],
        ['lift', its.lift === null ? word('noLift') : word('ofAHundredMore', { by: number(its.lift, 1) })], ['extra', number(its.extra, 1)],
    ].map(([key, value]) => ({ key, label: word(key), value, sentence: true }));
});
// A plan written late, or without a share, may have been a draw: then it is not said that nobody was left out by chance.
const NOT_SHOWN_TO_BE_DRAWN = { written_late: 'writtenLate', no_share: 'noShare' };
const means = computed(() => word(NOT_SHOWN_TO_BE_DRAWN[one.value?.measured?.why_observed] ?? `resultMeans.${one.value?.result}`));
const told = computed(() => ['conclusion', 'limits'].map((key) => ({ key, label: word(key), value: one.value[key], sentence: true })));
</script>

<template>
  <EnterprisePage :title="one?.title ?? t('enterprise.marketing.pages.experiment')" :subtitle="word('oneSubtitle')">
    <template v-if="steps.length > 0" #actions><UiButton v-for="(step, at) in steps" :key="step" :variant="at === 0 ? 'primary' : 'secondary'" @click="acts[step](one)">{{ word(`${step}.open`) }}</UiButton></template>
    <ResourceState :resource="answer" :rows="8">
      <template v-if="one">
        <p class="standing">
          <!-- Only the state that wants somebody carries a colour; the rest are plain words (SYSTEM.md). -->
          <StatusChip :label="word(`states.${one.state}`)" :tone="one.state === 'ended' ? 'warning' : 'neutral'" />
          <span>{{ word('writtenBy', { name: one.written_by ?? word('somebody') }) }}<template v-if="one.read_at">, {{ word('readBy', { name: one.read_by ?? word('somebody'), day: formatDate(one.read_at, locale) }) }}</template></span>
        </p>
        <Sheet>
        <SheetPart v-if="one.state === 'read'" :title="word('seen')">
          <p class="verdict">{{ word(`verdicts.${one.verdict}`) }}</p>
          <p class="how">{{ means }}<template v-if="one.measured?.draw_held === false && one.measured?.why_observed !== 'written_late'">{{ ' ' }}{{ word('drawDidNotHold') }}</template></p>
          <p v-if="hasEndedEarly(one)" class="how">{{ word('endedEarly', { last: day(one.ends_on), planned: day(one.planned_until) }) }}</p>
          <DataTable :columns="columns()" :rows="groups" framed>
            <template #cell-name="{ row }"><bdi>{{ row.name }}</bdi></template>
            <template #cell-people="{ row }">{{ number(row.people) }}</template>
            <template #cell-results="{ row }">{{ number(row.results) }}</template>
            <template #cell-rate="{ row }">{{ row.rate === null ? word('notCompared') : number(row.rate, 2) }}</template>
          </DataTable>
          <FactList class="facts" :facts="[...seen, ...told]" />
        </SheetPart>
        <SheetPart :title="word('plan')">
          <FactList :facts="plan" />
        </SheetPart>
        <SheetPart v-if="one.decision" :title="word('follows')">
          <p v-if="one.decision.id === null" class="how">{{ word('decisionHidden') }}</p>
          <template v-else>
            <p v-for="lesson in one.decision.lessons" :key="lesson.id" class="lesson" :lang="lesson.language">{{ lesson.text }}</p>
            <p v-if="one.decision.lessons.length === 0" class="how">{{ word('noLesson') }}</p>
            <OpenableLink class="way" :to="one.decision.link">{{ word('openDecision') }}</OpenableLink>
          </template>
        </SheetPart>
        </Sheet>
      </template>
    </ResourceState>
    <LegalDialog :dialog="acts.dialog" />
  </EnterprisePage>
</template>

<style scoped>
.standing { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: 0 0 var(--space-4); font-size: var(--type-1); color: var(--text-muted); }
.verdict { margin: 0; font-size: var(--type-4); font-weight: 500; line-height: var(--leading-body); }
.how { margin: var(--space-1) 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); max-inline-size: 70ch; }
.facts { margin-block-start: var(--space-3); }
.lesson { margin: 0 0 var(--space-2); line-height: var(--leading-body); white-space: pre-line; }
.way { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
</style>
