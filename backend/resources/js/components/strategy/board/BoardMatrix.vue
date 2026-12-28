<script setup>
/*
 * The options against what they are judged by. An option carries its points only with how much of it is known, and
 * what it would come to if all that is not known went against it or for it. What nobody knows stands as unknown.
 */
import { computed } from 'vue';
import CasesRange from '../CasesRange.vue';
import CompareTable from '../CompareTable.vue';
import SaidLines from '../SaidLines.vue';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { sharesOf } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.matrix.${key}`, values);
const points = (value) => pointsOf(value, locale.value);
const shares = computed(() => sharesOf(props.result.weights));

const isKnown = (mark) => mark?.value !== null && mark?.value !== undefined;
/** The one reason an option has for all its marks, as leaving things as they are has: it stands under its name, and not on every line. */
const oneReason = (one) => {
    const said = one.marks.filter(isKnown).map((mark) => (mark.stands_in_the_way ? null : sentenceOf(mark.why, locale.value)));

    return said.length > 2 && said[0] && new Set(said).size === 1 ? said[0] : null;
};
const things = computed(() => props.result.options.map((one) => ({ key: one.key, name: one.name, note: oneReason(one), chosen: one.key === props.result.recommended ? word('recommended') : null })));
/** How far the points of each could still go: from what is not known going against it to all of it going for it. */
const spans = computed(() => props.result.options.filter(({ score }) => score !== null).map((one) => ({ key: one.key, name: one.name, worst: one.lowest, base: one.score, best: one.highest, isChosen: one.key === props.result.recommended })));
const isOpen = computed(() => spans.value.some(({ worst, best }) => worst !== null && worst !== undefined && Number(worst) !== Number(best)));
const of = (fact) => Object.fromEntries(props.result.options.map((one) => [one.key, fact(one)]));
const totals = (one) => (one.score === null
    ? { why_none: { text: word(one.blockers.length > 0 ? 'blocked' : 'tooLittle') } }
    : { value: one.score });
const span = (one) => (one.lowest === null || one.lowest === undefined ? null : { said: { text: one.lowest === one.highest ? word('fixed') : word('between', { low: points(one.lowest), high: points(one.highest) }) } });
const lines = computed(() => [
    { key: 'score', label: word('score'), note: word('scoreNote'), facts: of(totals) },
    { key: 'known', label: word('known'), facts: of((one) => ({ said: { text: shareOf(one.coverage, locale.value) } })) },
    { key: 'span', label: word('span'), note: word('spanNote'), facts: of(span) },
    ...(props.result.options.some(({ blockers }) => blockers.length > 0) ? [{ key: 'blockers', label: word('blockers'), facts: of((one) => ({ blockers: one.blockers })) }] : []),
    ...(props.result.options[0]?.marks ?? []).map((first) => ({
        key: `mark-${first.criterion}`, label: sentenceOf(first.name, locale.value), note: word('weighs', { share: shareOf(shares.value[first.criterion], locale.value) }),
        facts: of((one) => {
            const mark = one.marks.find(({ criterion }) => criterion === first.criterion);

            return isKnown(mark) ? { points: mark.value, isInTheWay: Boolean(mark.stands_in_the_way), says: oneReason(one) ? null : sentenceOf(mark.why, locale.value) } : { why_none: mark?.why };
        }),
    })),
]);
/** Lines of points, drawn here: the points as a figure, and under them why. */
const marked = computed(() => lines.value.filter(({ key }) => key.startsWith('mark-')).map(({ key }) => `cell-${key}`));
</script>

<template>
  <CasesRange v-if="isOpen" class="spans" :cases="spans" :label="word('span')" :write="points" />
  <CompareTable :things="things" :lines="lines" :caption="word('caption')">
    <template #cell-score="{ fact }"><span v-if="fact.value !== undefined" class="points num">{{ points(fact.value) }}</span><template v-else><span class="none">{{ t('strategy.parts.notKnown') }}</span><SaidLines :said="fact.why_none" /></template></template>
    <template v-for="cell in marked" :key="cell" #[cell]="{ fact }">
      <div v-if="fact.points !== undefined" class="mark" :class="{ 'mark--stops': fact.isInTheWay }">
        <span class="mark__points num">{{ points(fact.points) }}</span>
        <p v-if="fact.isInTheWay">{{ word('stands') }}</p>
        <p v-if="fact.says"><bdi>{{ isolateFigures(fact.says) }}</bdi></p>
      </div>
      <template v-else><span class="none">{{ t('strategy.parts.notKnown') }}</span><SaidLines :said="fact.why_none" /></template>
    </template>
    <template #cell-blockers="{ fact }"><SaidLines v-if="fact.blockers.length > 0" tone="danger" :said="fact.blockers" /><span v-else class="none">{{ word('noBlockers') }}</span></template>
  </CompareTable>
</template>

<style scoped>
.spans { margin-block-end: var(--space-5); }
.mark { display: grid; justify-items: start; gap: var(--space-1); }
.mark__points { font-size: var(--type-3); line-height: var(--leading-head); font-weight: 500; color: var(--text); }
.mark p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.mark--stops .mark__points, .mark--stops p:first-of-type { color: var(--critical); }
.points { font-size: var(--type-4); font-weight: 500; color: var(--text); }
.none { font-size: var(--type-1); color: var(--text-3); }
</style>
