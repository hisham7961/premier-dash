<script setup>
/*
 * What parts the options: one line a criterion, and in it a mark for every option, drawn from the fifty that leaving things as they are has.
 * A line opens why each has its points. Where all have the same, or nobody knows it of any, it is one sentence with its reasons folded under it.
 */
import { computed, ref, useId } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpensUnder from '../../motion/OpensUnder.vue';
import SaidLines from '../SaidLines.vue';
import UiIcon from '../../UiIcon.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { pointsOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { sharesOf } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });
const { t, locale } = useI18n();
const id = useId();
const word = (key, values) => t(`strategy.board.matrix.${key}`, values);
const points = (value) => pointsOf(value, locale.value);
const isKnown = (mark) => mark?.value !== null && mark?.value !== undefined;
const open = ref(null);

const things = computed(() => props.result.options.filter((one) => !one.is_nothing));
const base = computed(() => props.result.options.find((one) => one.is_nothing) ?? null);
const shares = computed(() => sharesOf(props.result.weights));
const lines = computed(() => (props.result.options[0]?.marks ?? []).map(({ criterion, name }) => {
    const markOf = (one) => one?.marks.find((mark) => mark.criterion === criterion);
    const marks = things.value.map((one) => {
        const mark = markOf(one);
        const value = isKnown(mark) ? Number(mark.value) : null;

        return {
            key: one.key, name: asWritten(one.name), value, says: value === null ? t('strategy.parts.notKnown') : points(value), why: mark?.why, isInTheWay: Boolean(mark?.stands_in_the_way),
            style: value === null ? null : { 'inset-inline-start': `${Math.min(50, value)}%`, 'inline-size': `${Math.max(1.5, Math.abs(value - 50))}%` }, isUnder: value !== null && value < 50,
        };
    });
    const known = marks.filter(({ value }) => value !== null), line = markOf(base.value);
    const all = [...known.map(({ value }) => value), ...(isKnown(line) ? [Number(line.value)] : [])];

    return {
        key: criterion, label: sentenceOf(name, locale.value), weighs: word('weighs', { share: shareOf(shares.value[criterion], locale.value) }), marks,
        group: marks.some(({ isInTheWay }) => isInTheWay) ? 'part' : known.length === 0 ? 'unknown' : known.length === marks.length && new Set(all).size === 1 ? 'same' : 'part',
    };
}));
const of = (group) => lines.value.filter((one) => one.group === group);
const rest = computed(() => ['same', 'unknown'].map((group) => ({ group, lines: of(group) })).filter(({ lines: its }) => its.length > 0).map(({ group, lines: its }) => ({ group, lines: its, label: word(group === 'same' ? 'sameOf' : 'unknownOf', { of: formatList(its.map(({ label }) => label), locale.value) }) })));
</script>

<template>
  <div class="matrix" :style="{ '--things': things.length }">
    <div v-if="of('part').length > 0" class="matrix__head" aria-hidden="true"><span /><b v-for="one in things" :key="one.key"><bdi>{{ asWritten(one.name) }}</bdi></b><span /></div>
    <ul class="matrix__lines">
      <li v-for="line in of('part')" :key="line.key">
        <button type="button" class="line" :aria-expanded="open === line.key" :aria-controls="`${id}-${line.key}`" @click="open = open === line.key ? null : line.key">
          <span class="line__name">{{ line.label }}<small>{{ isolateFigures(line.weighs) }}</small></span>
          <span v-for="mark in line.marks" :key="mark.key" class="mark" :class="{ 'is-under': mark.isUnder, 'is-stop': mark.isInTheWay }">
            <span class="mark__of"><bdi>{{ mark.name }}</bdi></span>
            <span class="mark__track" :class="{ 'is-unknown': mark.value === null }" aria-hidden="true"><i v-if="mark.style" :style="mark.style" /></span>
            <span class="mark__says" :class="{ num: mark.value !== null }">{{ mark.says }}</span>
          </span>
          <UiIcon name="chevron" :size="16" />
        </button>
        <OpensUnder :id="`${id}-${line.key}`" :open="open === line.key">
          <dl class="why"><div v-for="mark in line.marks" :key="mark.key"><dt><bdi>{{ mark.name }}</bdi></dt><dd><p v-if="mark.isInTheWay" class="why__stops">{{ word('stands') }}</p><SaidLines :said="mark.why" /></dd></div></dl>
        </OpensUnder>
      </li>
    </ul>
    <FoldedPart v-for="group in rest" :key="group.group" :label="group.label">
      <dl v-for="line in group.lines" :key="line.key" class="why why--rest"><dt>{{ line.label }}<small>{{ isolateFigures(line.weighs) }}</small></dt><dd v-for="mark in line.marks" :key="mark.key"><bdi>{{ mark.name }}</bdi><span v-if="mark.value !== null" class="num">{{ mark.says }}</span><SaidLines :said="mark.why" /></dd></dl>
    </FoldedPart>
  </div>
</template>

<style scoped>
.matrix { display: grid; gap: var(--space-1); }
.matrix__head, .line { display: grid; grid-template-columns: minmax(7rem, 1.1fr) repeat(var(--things), minmax(0, 2fr)) 16px; gap: var(--space-2) var(--space-5); align-items: center; inline-size: 100%; }
.matrix__head { padding-block-end: var(--space-2); border-block-end: 1px solid var(--line); font-size: var(--type-1); line-height: var(--leading-head); }
.matrix__head b { font-weight: var(--weight-name); overflow-wrap: anywhere; }
.matrix__lines { margin: 0; padding: 0; list-style: none; }
.line { min-block-size: 52px; padding: var(--space-2) 0; border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; }
.line:hover .line__name { text-decoration: underline; }
.line > :deep(svg) { rotate: 90deg; color: var(--text-3); }
.line[aria-expanded='true'] > :deep(svg) { rotate: -90deg; }
.line__name { font-size: var(--type-2); font-weight: var(--weight-word); color: var(--text); }
small { display: block; font-size: var(--type-0); font-weight: var(--weight-text); color: var(--text-3); }
.mark { display: grid; grid-template-columns: minmax(0, 1fr) 4.5rem; align-items: center; gap: 0 var(--space-2); }
.mark__of { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.mark__track { position: relative; block-size: 20px; border-radius: var(--corner-mark); background: var(--control); }
.mark__track::before { content: ''; position: absolute; z-index: 1; inset-block: -6px; inset-inline-start: 50%; border-inline-start: 2px dotted var(--text-3); }
.mark__track i { position: absolute; inset-block: var(--space-1); border-radius: var(--corner-mark); background: var(--teal-hue); }
.is-under .mark__track i { background: var(--amber-hue); }
.is-stop .mark__track i { background: var(--coral-hue); }
.mark__track.is-unknown { background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 7px); }
.mark__says { font-size: var(--type-1); color: var(--text-3); }
.mark__says.num { font-size: var(--type-3); font-weight: var(--weight-name); color: var(--text); }
.why { display: grid; gap: var(--space-3); margin: 0; padding: var(--space-1) 0 var(--space-4); font-size: var(--type-1); }
.why dt { font-weight: var(--weight-name); color: var(--text); }
.why dd { margin: 0; }
.why--rest dd { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); }
.why__stops { margin: 0; color: var(--critical); }
@media (min-width: 720px) { .why { grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr)); } }
@media (max-width: 719px) {
    .matrix__head { display: none; }
    .line { grid-template-columns: minmax(0, 1fr) 16px; }
    .line__name { grid-area: 1 / 1; display: flex; align-items: baseline; gap: var(--space-2); }
    .line > :deep(svg) { grid-area: 1 / 2; }
    .mark { grid-column: 1 / -1; }
    .mark__of { position: static; grid-column: 1 / -1; inline-size: auto; block-size: auto; clip-path: none; white-space: normal; font-size: var(--type-1); color: var(--text-2); }
}
</style>
