<script setup>
/*
 * One thing that waits for somebody to look at it: a contradiction by its record, or a day a source told differently, with what it told, what is
 * usual there, what to do about it and the answer. The one to begin with stands on lime; another beside it is told in the same words, quietly.
 */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { againstUsual } from '../../../lib/enterprise/trust.js';
import { amidLine, calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/enterprise/named.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    conflict: { type: Object, default: null },
    drift: { type: Object, default: null },
    /** Where a contradiction is opened. */
    to: { type: Function, default: null },
    /** The other contradictions, where they are few enough to stand under the first. */
    others: { type: Array, default: () => [] },
    mayDecide: Boolean,
    /** What it is called where it is not the first. */
    title: { type: String, default: null },
    /** It is the first on the page. */
    leads: Boolean,
    grips: { type: Object, default: () => ({}) },
});
defineEmits(['look']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => (value ? formatDate(value, locale.value) : null);
const read = computed(() => (props.drift ? againstUsual(props.drift) : null));
const kind = computed(() => (read.value?.currency ? 'money' : 'count'));
const between = (one) => (one.other_source && one.other_source !== one.source ? word('between', { one: named(one.source), other: named(one.other_source) }) : word('within', { one: named(one.source) }));
const nameOf = (one) => word('of', { what: say(one.dataset_title), key: named(one.key) });
const name = computed(() => (props.conflict ? nameOf(props.conflict) : null));
/** Told and usual on one measure, the longer of them as long as the piece. */
const bars = computed(() => {
    const [found, usual] = [Math.abs(Number(read.value.found)), Math.abs(Number(read.value.usual))];
    const most = Math.max(found, usual) || 1;

    return [{ key: 'toldThen', share: (found / most) * 100 }, { key: 'usual', share: (usual / most) * 100 }];
});
/** One or two figures are named, more are counted. */
const rests = computed(() => {
    const names = (props.drift?.touches ?? []).map((one) => one[locale.value] ?? one.en);

    return names.length === 0 ? word('noFigure') : names.length < 3 ? `${word('touches')}: ${formatList(names, locale.value)}` : tn('enterprise.trust.restOnIt', names.length);
});
/** So many of the figures that rest on it are named here; the list below names them all. */
const FEW = 5;
const look = computed(() => (props.leads ? onSignal(props.mayDecide) : {}));
</script>

<template>
  <Tile v-bind="look" class="question" :class="{ 'question--leads': leads }" :title="leads ? word('lookFirst') : title" :wide="12" :grips="grips">
    <template v-if="conflict">
      <p class="question__what">{{ isolateFigures(name) }}</p>
      <p>{{ say(conflict.kind_title) }}</p>
      <p class="question__quiet">{{ isolateFigures(inOneLine([between(conflict), day(conflict.day)], locale)) }}</p>
      <p class="question__quiet">{{ say(conflict.weight) }}</p>
      <div class="question__acts"><UiButton :variant="leads && mayDecide ? 'primary' : 'secondary'" :to="to(conflict)" :aria-label="calledBy(word(mayDecide ? 'answerIt' : 'openIt'), name)">{{ word(mayDecide ? 'answerIt' : 'openIt') }}</UiButton></div>
      <ul v-if="others.length > 0" class="question__others">
        <li v-for="one in others" :key="one.id"><OpenableLink :to="to(one)">{{ isolateFigures(nameOf(one)) }}</OpenableLink><span>{{ isolateFigures(inOneLine([say(one.kind_title), amidLine(between(one)), day(one.day)], locale)) }}</span><span>{{ say(one.weight) }}</span></li>
      </ul>
    </template>
    <template v-else>
      <p v-if="read" class="question__sum"><FigureText :value="read.found" :currency="read.currency" :kind="kind" /></p>
      <dl v-if="read" class="question__bars">
        <div v-for="bar in bars" :key="bar.key" :class="{ 'sr-only': bar.share === 0 }"><dt>{{ word(bar.key) }}</dt><dd v-if="bar.key === 'usual'"><FigureText :value="read.usual" :currency="read.currency" :kind="kind" /></dd><dd v-else class="sr-only"><FigureText :value="read.found" :currency="read.currency" :kind="kind" /></dd><i :class="`is-${bar.key}`" :style="{ inlineSize: `max(4px, ${bar.share}%)` }" aria-hidden="true" /></div>
      </dl>
      <p v-else class="question__what">{{ isolateFigures(say(drift.says)) }}</p>
      <p><bdi>{{ drift.source }}</bdi></p>
      <p class="question__quiet">{{ isolateFigures(inOneLine([say(drift.kind_title), say(drift.dataset_title), day(drift.day)], locale)) }}</p>
      <p v-if="leads" class="question__mend">{{ say(drift.mend) }}</p>
      <div v-if="mayDecide && drift.may_look" class="question__acts"><UiButton :variant="leads ? 'primary' : 'secondary'" @click="$emit('look', drift)">{{ word('lookedAt') }}</UiButton></div>
      <p v-else-if="leads" class="question__mend">{{ word('mayNotLook') }}</p>
      <div v-if="leads && drift.touches.length > 0" class="question__rest">
        <p class="question__quiet">{{ word('touches') }}</p>
        <ul><li v-for="one in drift.touches.slice(0, FEW)" :key="one.en">{{ one[locale] ?? one.en }}</li></ul>
        <p v-if="drift.touches.length > FEW" class="question__quiet">{{ isolateFigures(word('andMore', { n: formatNumber(drift.touches.length - FEW, { locale }) })) }}</p>
      </div>
      <p v-else class="question__quiet question__rest">{{ rests }}</p>
    </template>
  </Tile>
</template>

<style scoped>
.question p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.question p.question__sum { margin-block-start: var(--space-3); font-size: var(--type-6); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.question p.question__what { margin-block: var(--space-3) var(--space-1); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.question__bars { display: grid; gap: var(--space-2); margin: var(--space-2) 0 var(--space-4); font-size: var(--type-1); }
.question__bars div:not(.sr-only) { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-1) var(--space-2); }
.question__bars dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.question__bars i { grid-column: 1 / -1; box-sizing: border-box; block-size: 14px; border-radius: var(--corner-mark); background: var(--amber); }
.question__bars .is-usual { background: var(--text-3); }
.question--leads .question__bars i { background: currentcolor; }
.question--leads .question__bars .is-usual { border: 2px solid currentcolor; background: none; }
.question__others { display: grid; gap: var(--space-3); margin: auto 0 0; padding: var(--space-5) 0 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.question__others li { display: grid; justify-items: start; padding-inline-start: var(--space-3); border-inline-start: 3px solid currentcolor; overflow-wrap: anywhere; }
.question__others a { display: inline-flex; align-items: center; min-block-size: 32px; font-size: var(--type-2); font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; text-underline-offset: 4px; }
.question p.question__quiet { font-size: var(--type-1); }
.question p.question__mend { margin-block-start: var(--space-3); font-weight: var(--weight-name); }
.question__acts { margin-block-start: var(--space-4); }
.question .question__rest { margin: auto 0 0; padding-block-start: var(--space-4); }
.question__rest ul { display: grid; gap: var(--space-1); margin: var(--space-1) 0; padding: 0; list-style: none; font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
</style>
