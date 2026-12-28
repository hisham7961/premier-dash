<script setup>
/*
 * One test, item by item: what was not right first, then what could not be run, then what was right. What may be done by
 * it stands above, because that is what it was made for. While it runs the page asks again by itself.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FoldedPart from '../../../components/legal/FoldedPart.vue';
import HoldsNow from '../../../components/workforce/academy/HoldsNow.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StateMark from '../../../components/workforce/shared/StateMark.vue';
import TrialAnswer from '../../../components/workforce/academy/TrialAnswer.vue';
import WhoLine from '../../../components/workforce/shared/WhoLine.vue';
import WorkforcePage from '../../../components/workforce/WorkforcePage.vue';
import WorkforceRegion from '../../../components/workforce/WorkforceRegion.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { isUnderWay, markOf } from '../../../lib/workforce/academy.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useWhileUnderWay } from '../../../composables/useWhileUnderWay.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { whoOf } from '../../../lib/workforce/staff.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.academy.trial.${key}`, values);
const id = Number(useRoute().params.trial);
const read = useWorkforceResource((ask) => ask(`/academy/trials/${id}`));
const trial = computed(() => read.data.value?.data ?? null);
const runs = computed(() => Boolean(trial.value) && isUnderWay(trial.value));
useWhileUnderWay(() => runs.value, () => read.again(), 2000);

const title = computed(() => (trial.value ? `${t('workforce.academy.pages.trial')}: ${asWritten(inLocale(trial.value.employee, 'name', locale.value))}` : t('workforce.academy.pages.trial')));
const subtitle = computed(() => (trial.value ? isolateFigures(word('subtitle', {
    n: trial.value.version?.number ?? '', who: asWritten(trial.value.asked_by?.name), when: formatDateTime(trial.value.asked_at, locale.value),
})) : null));
const of = (state) => trial.value.answers.filter((one) => one.state.key === state);
const says = computed(() => {
    const { why, is_whole: isWhole, holds_until: day, ran_out: over, passed, covers } = trial.value;

    return [
        why?.[locale.value], isWhole ? null : word('chosen'), isWhole && passed === false && covers.length > 0 ? word('notPassed') : null,
        day && isWhole ? word(over ? 'ranOut' : 'until', { day: formatDate(day, locale.value) }) : null,
    ].filter(Boolean);
});
const counts = computed(() => [['right', trial.value.counts.right], ['wrong', trial.value.counts.wrong], ['notRun', trial.value.counts.not_run]]);
</script>

<template>
  <WorkforcePage :title="title" :subtitle="subtitle">
    <RecordState :resource="read" :title="word('gone')" :body="word('goneBody')">
      <div v-if="trial" class="trial">
        <div class="trial__top">
          <WhoLine :who="whoOf(trial.employee)" :size="40" />
          <OpenableLink :to="`/workforce/academy/employees/${trial.employee.id}`">{{ word('toEmployee') }}</OpenableLink>
          <OpenableLink v-if="trial.advice" :to="trial.advice.to">{{ t('workforce.parts.events.advised', { advice: trial.advice.kind[locale] }) }}</OpenableLink>
        </div>
        <div v-if="runs" class="trial__runs" role="status"><StateMark :told="markOf('verdict', trial.verdict)" /><p>{{ word('runningBody') }}</p></div>
        <template v-else>
          <div class="trial__said">
            <HoldsNow v-if="trial.is_whole" :may="trial.covers" :not="trial.skills_not_covered" :verdict="trial.verdict" :says="says" />
            <div v-else><StateMark :told="markOf('verdict', trial.verdict)" /><p v-for="line in says" :key="line">{{ line }}</p></div>
            <dl v-if="trial.answers.length > 0"><div v-for="[key, count] in counts" :key="key"><dt>{{ word(key) }}</dt><dd>{{ isolateFigures(String(count)) }}</dd></div></dl>
          </div>
          <p class="trial__note">{{ word('invented') }}</p>
          <WorkforceRegion v-if="of('wrong').length > 0" :title="word('wrongOnes')" framed><TrialAnswer v-for="one in of('wrong')" :key="one.exercise" :answer="one" /></WorkforceRegion>
          <WorkforceRegion v-if="of('not_run').length > 0" :title="word('notRunOnes')" :subtitle="word('notRunNote')" framed><TrialAnswer v-for="one in of('not_run')" :key="one.exercise" :answer="one" /></WorkforceRegion>
          <FoldedPart v-if="of('right').length > 0" :label="tn('workforce.academy.trial.rightOnes', of('right').length)" says=""><TrialAnswer v-for="one in of('right')" :key="one.exercise" :answer="one" /></FoldedPart>
        </template>
      </div>
    </RecordState>
  </WorkforcePage>
</template>

<style scoped>
.trial { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.trial p { margin: 0; line-height: var(--leading-body); }
.trial__top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.trial__top > a { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.trial__runs, .trial__said { padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.trial__runs { display: grid; justify-items: start; gap: var(--space-2); font-size: var(--type-2); }
.trial__said { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-4) var(--space-6); align-items: start; }
.trial__said dl { display: flex; gap: var(--space-5); margin: 0; }
.trial__said dt { font-size: var(--type-1); color: var(--text-muted); }
.trial__said dd { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: 500; font-variant-numeric: tabular-nums; }
.trial__note { font-size: var(--type-1); color: var(--text-muted); }
@media (max-width: 760px) { .trial__said { grid-template-columns: minmax(0, 1fr); } }
</style>
