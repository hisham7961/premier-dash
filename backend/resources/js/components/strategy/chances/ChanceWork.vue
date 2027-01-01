<script setup>
/*
 * The work and what came of it. What was agreed leads, a line for each figure and day: hatched as far as it may come out, a mark where it is
 * expected and a bead where it was measured. Beside it the tasks and what people made of the difference. A figure that was not read yet is not
 * known, and no nought. Until something is measured the tasks lead and one line says what measuring begins with.
 */
import { computed } from 'vue';
import WorkBehind from '../../workforce/shared/WorkBehind.vue';
import ChanceTasks from './ChanceTasks.vue';
import CenterRegion from '../CenterRegion.vue';
import Gripping from '../../layout/Gripping.vue';
import Tile from '../../layout/Tile.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { daysOf, sentenceOf } from '../../../lib/strategy/words.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, measuredOf, READING_TONES } from '../../../lib/strategy/chances.js';
import { useChanceForms } from '../../../composables/useChanceForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ one: { type: Object, required: true } });
const emit = defineEmits(['ask']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.work.${key}`, values);
const day = (value) => (value ? formatDate(value, locale.value) : null);

const follow = useStrategyResource((ask) => ask(`/opportunities/${props.one.id}/follow-up`), { also: () => [props.one.id, props.one.revision] });
const dialog = useDialog(() => follow.load());
const forms = useChanceForms({ options: () => [], people: { value: [] }, offers: { value: [] } });

const amount = (value, { currency }) => measuredOf(value, currency, locale.value);
const gapOf = (variance, measure) => (variance ? word('apart', { amount: amount(variance.value, measure), percent: variance.percent === null ? '' : formatPercent(variance.percent, { locale: locale.value, signed: true, decimals: 1 }) }) : null);
/** On one scale from nought to the most of them. */
const drawnOf = ({ expected, low, high, reading }) => {
    const most = Math.max(...[expected, low, high, reading?.value].filter((value) => value !== null && value !== undefined).map(Number));
    const share = (value) => (value === null || value === undefined || !(most > 0) || Number(value) < 0 ? null : (Number(value) / most) * 100);

    return { low: share(low) ?? 0, high: share(high) ?? 100, expected: share(expected), measured: share(reading?.value) };
};
const pointsOf = (measure) => measure.checkpoints.map(({ on, expected, low, high, reading }) => ({
    id: on, on: day(on), expected: amount(expected, measure), range: word('range', { low: amount(low, measure), high: amount(high, measure) }),
    measured: reading ? amount(reading.value, measure) ?? t('strategy.parts.notKnown') : word('notYet'), apart: gapOf(reading?.variance, measure),
    reading, drawn: drawnOf({ expected, low, high, reading }), why: sentenceOf(reading?.why_none, locale.value), how: reading?.note ?? null,
}));
const baselineOf = ({ baseline, ...measure }) => (baseline.value !== null
    ? word('before', { value: amount(baseline.value, measure), days: daysOf({ start: baseline.days[0], end: baseline.days[1] }, locale.value) })
    : sentenceOf(baseline.why_none, locale.value) ?? word('noBefore'));
const openDays = (measure) => measure.checkpoints.filter(({ reading }) => !reading || reading.value === null).map(({ on }) => ({ value: on, label: day(on) }));
const countIt = (measure) => dialog.ask(() => forms.counted(props.one, { ...measure, days: openDays(measure) }));

const reviews = (answer) => answer.data.reviews.map((one) => ({
    key: one.id, name: word('reviewOf', { kind: labelOf(one.kind, locale.value), day: day(one.on) }), state: one.outcome ? labelOf(one.outcome, locale.value) : null, tone: 'neutral', quote: one.lesson,
    about: [
        word('reasons', { of: formatList(one.reasons.map(asWritten), locale.value) }), one.chosen ? word('chosen', { what: labelOf(one.chosen, locale.value) }) : null,
        one.stood.length > 0 ? tn('strategy.chances.work.stood', one.stood.length, { of: formatList(one.stood.map(({ state, on }) => word('stoodOne', { state: labelOf(state, locale.value), day: day(on) })), locale.value) }) : null,
        one.next_review_on ? word('nextReview', { day: day(one.next_review_on) }) : null, one.by ? word('by', { name: asWritten(one.by) }) : null,
    ],
}));
const isMeasured = computed(() => (follow.data.value?.data.measures.length ?? 0) > 0);
const mayReview = computed(() => props.one.may.prepare && ['in_progress', 'completed', 'abandoned', 'outcome_review'].includes(props.one.stage.value));
const isTheEnd = computed(() => ['abandoned', 'outcome_review'].includes(props.one.stage.value));
</script>

<template>
  <Gripping v-if="isMeasured" form="step" stacked :wide="8">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="word('measures')" :wide="12" :grips="grips">
        <section v-for="measure in follow.data.value.data.measures" :key="measure.key" class="measure">
          <div class="measure__head">
            <h3><bdi>{{ measure.name }}</bdi></h3>
            <UiButton v-if="measure.is_counted_by_hand && one.may.prepare && one.may.see_money && follow.data.value.data.is_followed && openDays(measure).length > 0" size="sm" :aria-label="word('countOf', { what: measure.name })" @click="countIt(measure)">{{ word('count') }}</UiButton>
          </div>
          <div v-for="row in pointsOf(measure)" :key="row.id" class="point">
            <p class="point__day">{{ row.on }}</p>
            <p class="point__figure"><strong>{{ isolateFigures(row.reading ? row.measured : row.expected) }}</strong> <span>{{ word(`columns.${row.reading ? 'measured' : 'expected'}`) }}</span></p>
            <span class="point__scale" dir="ltr" aria-hidden="true"><i class="is-range" :style="{ insetInlineStart: `${row.drawn.low}%`, inlineSize: `${row.drawn.high - row.drawn.low}%` }" /><i v-if="row.drawn.expected !== null" class="is-expected" :style="{ insetInlineStart: `${row.drawn.expected}%` }" /><i v-if="row.drawn.measured !== null" class="is-measured" :style="{ insetInlineStart: `${row.drawn.measured}%` }" /></span>
            <p class="note">{{ isolateFigures(row.range) }}<template v-if="row.reading">. {{ word('columns.expected') }}: {{ isolateFigures(row.expected) }}</template><template v-else>. {{ row.measured }}</template></p>
            <StatusChip v-if="row.reading" :tone="READING_TONES[row.reading.state.value]" :label="labelOf(row.reading.state, locale)" />
            <p v-for="line in [row.apart, row.why].filter(Boolean)" :key="line" class="note">{{ isolateFigures(line) }}</p>
            <p v-if="row.how" class="note"><bdi>{{ row.how }}</bdi></p>
          </div>
          <p class="note">{{ isolateFigures(baselineOf(measure)) }} {{ isolateFigures(tn(`strategy.chances.work.${measure.is_counted_by_hand ? 'byHand' : 'byItself'}`, measure.over_days)) }}</p>
        </section>
        <template v-if="follow.data.value.data.paper_version" #foot><OpenableLink class="way" :to="`/strategy/papers/${follow.data.value.data.paper_version.paper_id}?version=${follow.data.value.data.paper_version.version}`">{{ word('toPaper') }}</OpenableLink></template>
      </Tile>
    </template>
    <template #beside="{ grips }">
      <ChanceTasks :one="one" :grips="grips" @ask="(name) => emit('ask', name)" />
    </template>
    <CenterRegion :title="word('reviews')" :subtitle="word('reviewsNote')" :resource="follow">
      <template v-if="mayReview" #actions><UiButton size="sm" @click="emit('ask', 'review', isTheEnd)">{{ t(`strategy.chances.form.${isTheEnd ? 'outcome' : 'progress'}`) }}</UiButton></template>
      <template #default="{ answer }"><RowList v-if="answer.data.reviews.length > 0" :rows="reviews(answer)" /><p v-else class="note">{{ word('noReviews') }}</p></template>
    </CenterRegion>
  </Gripping>
  <template v-else>
    <div class="pair">
      <div><ChanceTasks :one="one" @ask="(name) => emit('ask', name)" /></div>
      <div><CenterRegion :title="word('reviews')" :subtitle="word('reviewsNote')" :resource="follow">
        <template v-if="mayReview" #actions><UiButton size="sm" @click="emit('ask', 'review', isTheEnd)">{{ t(`strategy.chances.form.${isTheEnd ? 'outcome' : 'progress'}`) }}</UiButton></template>
        <template #default="{ answer }"><RowList v-if="answer.data.reviews.length > 0" :rows="reviews(answer)" /><p v-else class="note">{{ word('noReviews') }}</p></template>
      </CenterRegion></div>
    </div>
    <p v-if="follow.data.value" class="note">{{ follow.data.value.data.withheld ? t('strategy.parts.region.withheld') : word('noMeasures') }} <OpenableLink v-if="follow.data.value.data.paper_version" class="way" :to="`/strategy/papers/${follow.data.value.data.paper_version.paper_id}?version=${follow.data.value.data.paper_version.version}`">{{ word('toPaper') }}</OpenableLink></p>
  </template>
  <WorkBehind :tasks="one.tasks" />
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.measure + .measure { margin-block-start: var(--space-5); padding-block-start: var(--space-5); border-block-start: 1px solid var(--edge); }
.measure__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.measure h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.point { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-2); margin-block: var(--space-3); }
.point p, .note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.point .point__day { font-weight: var(--weight-name); color: var(--text-2); }
.point .point__figure { font-size: var(--type-2); color: var(--text-2); }
.point__figure strong { font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.point__scale { position: relative; inline-size: 100%; block-size: 28px; border-radius: var(--corner-mark); background: var(--up); }
.point__scale i { position: absolute; inset-block: 0; }
.point__scale .is-range { border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--teal-hue) 0 2px, transparent 2px 6px); }
.point__scale .is-expected { inline-size: 4px; translate: -100%; border-radius: var(--corner-pill); background: var(--text); }
.point__scale .is-measured { inline-size: 20px; block-size: 20px; margin-block: auto; translate: -100%; border-radius: var(--corner-pill); background: linear-gradient(var(--violet-lit), var(--violet-hue)); }
.pair { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: var(--space-2); }
@media (min-width: 900px) { .pair { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
@media (max-width: 640px) { .point__figure strong { font-size: var(--type-5); } }
</style>
