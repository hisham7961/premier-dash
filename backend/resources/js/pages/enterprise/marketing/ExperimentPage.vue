<script setup>
/*
 * One experiment. Did it work, how far may that be believed, and what is to be done now? The question it was begun with leads. Before it is read
 * its days stand under it; afterwards the answer does, as a word, the difference and the span it lies in on both sides of nought, solid only
 * where chance decided who was left out. Beside it the one step that is next, with what is missing for it in words. What was planned stands last.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DaysOfTrial from '../../../components/enterprise/marketing/DaysOfTrial.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FactList from '../../../components/legal/FactList.vue';
import FactsOf from '../../../components/enterprise/keep/FactsOf.vue';
import FigureText from '../../../components/ui/FigureText.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import GroupsOfTrial from '../../../components/enterprise/marketing/GroupsOfTrial.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NextOfTrial from '../../../components/enterprise/marketing/NextOfTrial.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageComing from '../../../components/layout/PageComing.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SpanOfDifference from '../../../components/enterprise/marketing/SpanOfDifference.vue';
import Tile from '../../../components/layout/Tile.vue';
import TileGrid from '../../../components/layout/TileGrid.vue';
import UiButton from '../../../components/UiButton.vue';
import { awaitsOf, hasEndedEarly, isCompared, stepsOf } from '../../../lib/enterprise/experiments.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { amidLine, asWritten, inOneLine } from '../../../lib/bilingual.js';
import { sentenceIn } from '../../../components/figureText.js';
import { today } from '../../../lib/legalRisk.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useExperimentActs } from '../../../composables/useExperimentActs.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
/** A rate of a hundred people is told as the server measured it, to the hundredth. */
const PLACES = 2;
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const answer = useEnterpriseResource((ask) => ask(`/experiments/${route.params.experiment}`));
const one = computed(() => answer.data.value?.data ?? null);
const acts = useExperimentActs(answer.load);
const may = computed(() => useAuthStore().can('enterprise.improve'));
const isRead = computed(() => one.value.state === 'read');
const steps = computed(() => (one.value && may.value ? stepsOf(one.value) : []));
/** The step on the signal is told there. Changing the plan stands at the plan, and what is left at the head of the page. */
const beside = computed(() => steps.value.filter((step) => step !== awaitsOf(one.value, today())?.act && step !== 'change'));
const mayChange = computed(() => steps.value.includes('change') && awaitsOf(one.value, today())?.act !== 'change');
const number = (value, digits = 0) => formatNumber(value, { locale: locale.value, decimals: digits });
const day = (value) => (value === null ? word('noDays') : formatDate(value, locale.value));
const said = computed(() => one.value && inOneLine([
    word(`states.${one.value.state}`), amidLine(word('writtenBy', { name: asWritten(one.value.written_by ?? word('somebody')) })), one.value.read_at ? word('readBy', { name: asWritten(one.value.read_by ?? word('somebody')), day: formatDate(one.value.read_at, locale.value) }) : null,
].filter(Boolean), locale.value));

const seen = computed(() => {
    const its = one.value.measured;

    return [['span', word('span'), sentenceIn(word('fromToPoints', { from: number(its.from, 2), to: number(its.to, 2) }), locale.value)], ['lift', word('lift'), its.lift === null ? word('noLift') : sentenceIn(word('ofAHundredMore', { by: number(its.lift, 1) }), locale.value)], ['extra', word('extra'), number(its.extra, 1)]];
});
// A plan written late, or without a share, may have been a draw: then it is not said that nobody was left out by chance.
const NOT_SHOWN_TO_BE_DRAWN = { written_late: 'writtenLate', no_share: 'noShare' };
const means = computed(() => word(NOT_SHOWN_TO_BE_DRAWN[one.value?.measured?.why_observed] ?? `resultMeans.${one.value?.result}`));
const isOffTheDraw = computed(() => one.value.measured?.draw_held === false && one.value.measured?.why_observed !== 'written_late');
const thought = computed(() => ['changed', 'expected'].map((key) => ({ key, label: word(key), value: one.value[key] })));
const plan = computed(() => [
    ['measure', word(`measures.${one.value.measure}`)], ['control', word(`controls.${one.value.control}`)], ['leftOutPercent', one.value.left_out_percent === null ? null : number(one.value.left_out_percent)], ['controlHow', one.value.control_how], ['place', one.value.place],
    ...(isRead.value ? [['firstDay', day(one.value.starts_on)], ['lastDay', day(one.value.ends_on)], ['plannedUntil', !one.value.planned_until || one.value.planned_until === one.value.ends_on ? null : day(one.value.planned_until)]] : []),
].map(([key, value]) => ({ key, label: word(key), value, sentence: true })));
</script>

<template>
  <EnterprisePage :title="one?.title ?? t('enterprise.marketing.pages.experiment')" :subtitle="said ?? word('oneSubtitle')">
    <template v-if="beside.length > 0" #actions><UiButton v-for="step in beside" :key="step" variant="secondary" @click="acts[step](one)">{{ word(`${step}.open`) }}</UiButton></template>
    <ResourceState :resource="answer" page>
      <template #coming="{ state, again }"><PageComing :state="state" form="step" :wide="8" :rows="[360]" @retry="again" /></template>
      <template v-if="one">
        <Gripping form="step" :stacked="isRead" :wide="8" :rows="isRead ? [170, 210] : [320]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('asked')" :wide="12" :grips="grips">
              <p class="asked" :class="{ 'asked--answered': isRead }" dir="auto">{{ one.question }}</p>
              <template v-if="isRead">
                <p class="verdict">{{ word(`verdicts.${one.verdict}`) }}</p>
                <template v-if="isCompared(one)">
                  <p class="apart"><b><FigureText :value="one.measured.difference" kind="number" :decimals="PLACES" /></b> {{ word('ofPeople') }}</p>
                  <SpanOfDifference :items="[one]" lone />
                  <FactsOf class="seen" :facts="seen" />
                </template>
              </template>
              <DaysOfTrial v-else :one="one" />
            </Tile>
          </template>
          <template #beside="{ grips }"><NextOfTrial :one="one" :may="may" :grips="grips" @act="acts[$event](one)" /></template>
          <Tile v-if="isRead" :title="word(one.groups.length > 1 ? 'groups' : 'group')" :period="word('ofAHundred')" :wide="12"><GroupsOfTrial :one="one" /></Tile>
        </Gripping>
        <TileGrid class="under">
          <Tile v-if="isRead" :title="word('believed')" :wide="12">
            <p class="means">{{ means }}<template v-if="isOffTheDraw">{{ ' ' }}{{ word('drawDidNotHold') }}</template><template v-if="hasEndedEarly(one)">{{ ' ' }}{{ word('endedEarly', { last: day(one.ends_on), planned: day(one.planned_until) }) }}</template></p>
            <dl class="told"><div v-for="key in ['limits', 'conclusion'].filter((name) => one[name])" :key="key"><dt>{{ word(key) }}</dt><dd dir="auto">{{ one[key] }}</dd></div></dl>
          </Tile>
          <!-- Whoever asked the board before it was read finds what came of that here: beside the question stands what it still waits for. -->
          <Tile v-if="one.decision && awaitsOf(one, today()) !== null" :title="word('follows')" :wide="12">
            <p v-if="one.decision.id === null" class="means">{{ word('decisionHidden') }}</p>
            <template v-else>
              <p v-for="lesson in one.decision.lessons" :key="lesson.id" class="means" :lang="lesson.language" dir="auto">{{ lesson.text }}</p>
              <p v-if="one.decision.lessons.length === 0" class="means">{{ word('noLesson') }}</p>
              <p><OpenableLink :to="one.decision.link">{{ word('openDecision') }}</OpenableLink></p>
            </template>
          </Tile>
          <Tile :title="word('plan')" :wide="12">
            <template v-if="mayChange" #acts><UiButton size="sm" variant="secondary" @click="acts.change(one)">{{ word('change.open') }}</UiButton></template>
            <div class="plan">
              <dl class="told told--down"><div v-for="its in thought" :key="its.key"><dt>{{ its.label }}</dt><dd dir="auto">{{ its.value }}</dd></div></dl>
              <FactList :facts="plan" />
            </div>
          </Tile>
        </TileGrid>
      </template>
    </ResourceState>
    <LegalDialog :dialog="acts.dialog" />
  </EnterprisePage>
</template>

<style scoped>
.asked { max-inline-size: 34ch; margin: var(--space-3) 0 0; font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.asked--answered { max-inline-size: 60ch; font-size: var(--type-2); font-weight: var(--weight-text); color: var(--text-2); }
.verdict { margin: var(--space-2) 0 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.apart { margin: var(--space-2) 0 0; font-size: var(--type-2); color: var(--text-2); }
.apart b { color: var(--text); font-size: var(--type-5); font-weight: var(--weight-figure); }
.seen { margin-block-start: var(--space-5); }
.under { margin-block-start: var(--space-2); }
.means { max-inline-size: 90ch; margin: var(--space-3) 0 0; font-size: var(--type-3); line-height: var(--leading-body); }
.told { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 320px), 1fr)); gap: var(--space-4) var(--space-7); margin: var(--space-4) 0 0; }
.told--down { grid-template-columns: minmax(0, 1fr); align-content: start; margin: 0; }
.told dt { font-size: var(--type-1); color: var(--text-2); }
.told dd { margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); white-space: pre-line; overflow-wrap: anywhere; }
.plan { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-5) var(--space-7); margin-block-start: var(--space-4); }
@media (max-width: 640px) { .asked:not(.asked--answered), .verdict { font-size: var(--type-4); } }
</style>
