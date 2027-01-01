<script setup>
/*
 * What was decided and foretold beside what came of it: each outcome that was measured on a lane with what was expected. What waits for a word,
 * a lesson or a kind of advice that was often wrong, stands on the signal, and whether the decisions were carried out beside it. Then how the
 * other parts of the center did, how useful the recommendations were, and what was learned.
 */
import { computed, ref } from 'vue';
import CalibrationRows from '../../../components/strategy/board/CalibrationRows.vue';
import CameOf from '../../../components/strategy/board/CameOf.vue';
import CarriedOut from '../../../components/strategy/board/CarriedOut.vue';
import CenterRegion from '../../../components/strategy/CenterRegion.vue';
import FirstFew from '../../../components/FirstFew.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import HeldTrue from '../../../components/strategy/board/HeldTrue.vue';
import LessonRows from '../../../components/strategy/board/LessonRows.vue';
import NeedsYou from '../../../components/layout/NeedsYou.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import SaidLines from '../../../components/strategy/SaidLines.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { amountOf, decisionAt, OUTCOME_TONES, titleOf } from '../../../lib/strategy/board.js';
import { asWritten, saidIn } from '../../../lib/bilingual.js';
import { daysOf, pointsOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatFacts, formatNumber } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../../components/figureText.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const word = (key, values) => t(`strategy.board.account.${key}`, values);
const read = useStrategyResource((ask) => ask('/accountability'));
const all = computed(() => read.data.value?.data ?? null);
const number = (value) => formatNumber(value, { locale: locale.value });
const carried = computed(() => all.value.decisions.carried_out.map((one) => ({ key: one.key, name: sentenceOf(one.name, locale.value), count: one.count })));

const outcomes = computed(() => all.value.decisions.outcomes.map((one, index) => {
    const amount = (value) => amountOf(value, one.measure, locale.value);
    const aim = Number(one.expected);

    return {
        id: index, name: one.decision ? titleOf(one.decision, locale.value) : t('strategy.board.notOpen'), to: one.decision ? `${decisionAt(one.decision_id)}?tab=work` : null,
        measure: word('measured', { what: asWritten(saidIn(one.measure.name, locale.value)), days: daysOf({ start: one.from, end: one.to }, locale.value) }),
        aim, at: one.after.value ?? null, room: (Math.abs(aim) * Number(one.measure.tolerance ?? 0)) / 100,
        expected: amount(one.expected), real: amount(one.after.value) ?? sentenceOf(one.after.why_none, locale.value) ?? t('strategy.parts.notKnown'),
        apart: one.off_percent === null ? amount(one.variance) : formatPercent(one.off_percent, { locale: locale.value, signed: true, decimals: 1 }),
        outcome: one.outcome, tone: OUTCOME_TONES[one.outcome], said: sentenceOf(one.outcome_name, locale.value),
        beside: one.beside.length > 0 ? tn('strategy.board.outcome.beside', one.beside.length) : one.beside_withheld ? t('strategy.board.outcome.besideWithheld') : null,
    };
}));
/** How they came, only what there is: "1 as expected, 2 worse than expected". */
const cameSo = computed(() => all.value.decisions.counts.filter(({ count }) => count > 0).map((one) => ({ key: one.key, name: sentenceOf(one.name, locale.value), count: number(one.count) })));
const foot = computed(() => [sentenceOf(all.value.is_no_proof, locale.value), outcomes.value.length > 0 ? tn('strategy.board.account.alone', all.value.decisions.nothing_else_moved) : null].filter(Boolean).join(' '));
const waiting = computed(() => all.value.decisions.not_measured_yet.map((one) => ({ key: one.id, name: titleOf(one, locale.value), to: decisionAt(one.id), about: [sentenceOf(one.waits_for, locale.value) ?? word('waitsForItsDays'), one.holder ? t('strategy.board.work.forWhom', { name: asWritten(one.holder.name) }) : null] })));
/** The reason several share is said once under all of them. */
const tooFew = computed(() => {
    const whys = all.value.accounts.map(({ why_none: why }) => sentenceOf(why, locale.value)).filter(Boolean);

    return whys.find((why, at) => whys.indexOf(why) !== at) ?? null;
});
const accounts = computed(() => all.value.accounts.map((one) => ({
    key: one.key, name: sentenceOf(one.title, locale.value), to: one.link, value: one.value === null ? null : pointsOf(one.value, locale.value), why: sentenceOf(one.why_none, locale.value) === tooFew.value ? null : sentenceOf(one.why_none, locale.value),
    counts: one.counts.map(({ key, name, count }) => ({ key, name: sentenceOf(name, locale.value), count })),
})));
const marks = computed(() => all.value.marks.filter(({ count }) => count > 0).map((one) => ({ key: one.key, name: sentenceOf(one.name, locale.value), count: one.count })));
/** Nobody marked one yet: one line, with the marks there are to give. */
const unmarked = computed(() => [word('noMarks'), all.value.marks.length > 0 ? word('marksAre', { names: formatFacts(all.value.marks.map(({ name }) => sentenceOf(name, locale.value)), locale.value) }) : null].filter(Boolean).join(' '));

/** What waits for a word: a kind of advice that was often wrong, then a lesson nobody has read. */
const learned = ref(null);
const measured = ref(null);
const asks = computed(() => [
    ...all.value.calibrations.filter(({ state }) => state === 'suggested').map((one) => ({ key: `c${one.id}`, one, isAdvice: true, kind: t('strategy.board.account.oftenWrong'), title: sentenceOf(one.kind_name, locale.value), note: isolateFigures(sentenceOf(one.does, locale.value) ?? '') })),
    ...all.value.lessons.filter(({ state }) => state === 'proposed').map((one) => ({ key: `l${one.id}`, one, kind: t('strategy.board.account.lessonWaits'), title: one.text, to: decisionAt(one.decision_id), note: t('strategy.board.lessons.writtenBy', { who: asWritten(one.written_by?.name ?? t('strategy.board.lessons.somebody')), day: formatDate(one.written_at, locale.value) }) })),
].slice(0, 1));
/** What stands on the signal is not said again below. */
const others = (list, kind) => list.filter(({ id }) => asks.value[0]?.key !== `${kind}${id}`);
/** No decision was approved and nothing was foretold, learned or marked: one sentence says what comes first. */
const isBare = computed(() => outcomes.value.length + waiting.value.length + all.value.lessons.length + all.value.calibrations.length + marks.value.length === 0 && carried.value.every(({ count }) => !count) && accounts.value.every(({ value, counts }) => value === null && counts.every(({ count }) => !count)) && !all.value.could_not_say?.length && !all.value.decisions.some_are_withheld);
const isRated = computed(() => marks.value.length > 0 || others(all.value.calibrations, 'c').length > 0);
</script>

<template>
  <StrategyPage :title="t('strategy.board.pages.accountability')" :subtitle="word('subtitle')">
    <ResourceState :resource="read" :rows="6">
      <NothingYet v-if="isBare" :text="word('noneApproved')" :means="word('doneNote')"><OpenableLink class="way" to="/strategy/decisions">{{ t('strategy.board.pages.decisions') }}</OpenableLink></NothingYet>
      <template v-else>
      <Gripping form="step" :rows="[190, 176]" :wide="8">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('outcomes')" :wide="12" :grips="grips">
            <template v-if="outcomes.length > 0">
              <p v-if="outcomes.length > 1" class="so"><span v-for="one in cameSo" :key="one.key"><b class="num">{{ one.count }}</b> {{ one.name }}</span></p>
              <FirstFew v-slot="{ rows }" :rows="outcomes" :most="3"><CameOf :outcomes="rows" /></FirstFew>
            </template>
            <p v-else class="none">{{ word('noOutcomes') }}</p>
            <template #foot>
              <p class="note">{{ isolateFigures(foot) }}</p>
              <p v-if="all.decisions.some_are_withheld" class="note">{{ t('strategy.parts.region.withheld') }}</p>
            </template>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <CarriedOut v-if="asks.length === 0" :steps="carried" :withheld="all.decisions.some_are_withheld" :grips="grips" />
          <NeedsYou v-else :title="word('waitsForWord')" :items="asks" :nothing="word('nothingWaits')" :grips="grips">
            <template #acts="{ item }">
              <template v-if="item.isAdvice && auth.can('strategy.administer')">
                <UiButton size="sm" variant="primary" @click="measured.decide(item.one, true)">{{ t('strategy.board.calibration.take') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="measured.decide(item.one, false)">{{ t('strategy.board.calibration.leave') }}</UiButton>
              </template>
              <template v-else-if="!item.isAdvice && auth.can('strategy.approve')">
                <UiButton size="sm" variant="primary" @click="learned.review(item.one, 'approved')">{{ t('strategy.board.lessons.approved') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="learned.review(item.one, 'retired')">{{ t('strategy.board.lessons.retired') }}</UiButton>
              </template>
            </template>
          </NeedsYou>
        </template>
        <template v-if="asks.length > 0" #default><CarriedOut :steps="carried" :withheld="all.decisions.some_are_withheld" /></template>
      </Gripping>
      <!-- That nothing waits is one line, and takes the room of no panel. Of what is not open to the reader nobody says it. -->
      <p v-if="asks.length === 0 && !all.decisions.some_are_withheld" class="calm"><UiIcon name="done" :size="16" />{{ word('nothingWaits') }}</p>
      <SaidLines v-if="all.could_not_say" class="failed" tone="danger" :said="all.could_not_say" />

      <CenterRegion v-if="waiting.length > 0" :title="word('waiting')"><RowList :rows="waiting" /></CenterRegion>
      <CenterRegion :title="word('others')" :subtitle="word('othersNote')">
        <template v-if="accounts.length > 0"><HeldTrue :parts="accounts" /><p v-if="tooFew" class="note few">{{ isolateFigures(tooFew) }}</p></template>
        <NothingYet v-else :text="word('noOthers')" />
      </CenterRegion>
      <div class="pair" :class="{ 'is-one': !isRated }">
        <CenterRegion :title="word('lessons')" :subtitle="word('lessonsNote')"><LessonRows ref="learned" leads :lessons="others(all.lessons, 'l')" :empty="all.lessons.length === 0 ? t('strategy.board.work.noLessons') : null" @done="read.load()" />
          <!-- Marks nobody gave are a line under what was learned, and no panel beside it. -->
          <p v-if="!isRated" class="note unrated"><b>{{ word('marks') }}</b> {{ unmarked }}</p>
        </CenterRegion>
        <CenterRegion :title="word('marks')" :subtitle="word('marksNote')" v-show="isRated">
          <HeldTrue v-if="marks.length > 0" :parts="[{ key: 'marks', name: null, to: null, value: null, why: null, counts: marks }]" />
          <p v-else class="note">{{ unmarked }}</p>
          <CalibrationRows ref="measured" :calibrations="others(all.calibrations, 'c')" @done="read.load()" />
        </CenterRegion>
      </div>
      </template>
    </ResourceState>
  </StrategyPage>
</template>

<style scoped>
.so { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: 0 0 var(--space-4); font-size: var(--type-3); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.so b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.none { margin: 0; max-inline-size: 30rem; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.note { margin: 0; max-inline-size: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.unrated { margin-block-start: var(--space-4); }
.unrated b { margin-inline-end: var(--space-2); font-weight: var(--weight-word); color: var(--text); }
.few { margin-block-start: var(--space-4); }
.calm { display: flex; align-items: center; gap: var(--space-2); margin: 0; padding-inline: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.pair { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
@media (min-width: 1000px) { .pair:not(.is-one) { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
