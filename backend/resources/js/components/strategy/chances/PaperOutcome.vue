<script setup>
/*
 * What a paper asks somebody to decide: whether what was set for it is met, large, or what it lacks before anything can be recommended. Under it
 * the money it needs at once within its budget, and every condition on a scale of its own, between the worse and the better case of the chosen way.
 */
import { computed } from 'vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { comesTo, conditionScale, criterionOf, labelOf, shareWithin, sumOf } from '../../../lib/strategy/chances.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ shown: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const content = computed(() => props.shown.content);
const lacks = computed(() => props.shown.gaps.rows.length > 0);
const way = computed(() => props.shown.figures.alternatives?.[content.value.alternatives.find((one) => one.is_chosen)?.key] ?? null);
const currency = computed(() => way.value?.currency ?? null);
const needed = computed(() => sumOf(props.shown.figures.needed, locale.value));
const budget = computed(() => sumOf(content.value.budget, locale.value));
const share = computed(() => shareWithin(props.shown.figures.needed, content.value.budget));
const met = (one) => (one.is_met === null ? ['neutral', word('metUnknown')] : one.is_met ? ['positive', word('isMet')] : ['danger', word('isNotMet')]);
const criteria = computed(() => props.shown.criteria.map((one) => {
    const says = (value) => comesTo(one.measure, value, currency.value, locale.value);
    const scale = conditionScale(one, way.value);

    return {
        key: one.measure, name: sentenceOf(one.label, locale.value), asked: criterionOf(one, currency.value, { t, locale: locale.value }), met: met(one), scale,
        came: one.came_to === null ? word(one.is_met === null ? 'notWorkedOut' : one.is_met ? 'neverOut' : 'never') : says(one.came_to),
        ends: scale ? (scale.turned ? ['best', 'worst'] : ['worst', 'best']).map((key) => [key, scale[key]]).map(([key, value]) => ({ key, label: t(`strategy.parts.project.cases.${key}`), value: says(value) })) : [],
    };
}));
</script>

<template>
  <div class="asks">
    <div class="asks__head" :class="{ 'is-lacking': lacks }">
      <p class="asks__verdict">{{ labelOf(shown.verdict, locale) }}</p>
      <SaidLines v-if="lacks" :said="shown.gaps.rows" :title="word('lacks')" tone="danger" />
      <p v-for="line in sentencesOf(shown.verdict.because, locale)" :key="line">{{ isolateFigures(line) }}</p>
    </div>
    <section class="needs" :aria-label="word('needed')">
      <p class="needs__sum" :class="{ 'is-none': !needed }">{{ isolateFigures(needed ?? word('notWorkedOut')) }}</p>
      <p>{{ word('needed') }}</p>
      <div v-if="share !== null" class="needs__bar" aria-hidden="true"><Stretch look="open" hue="azure" :round="8" :style="{ inlineSize: `${share}%` }" /><Stretch v-if="share < 100" look="empty" :round="8" /></div>
      <p v-if="budget" class="needs__budget">{{ word('budget') }} <b>{{ isolateFigures(budget) }}</b></p>
      <p class="needs__note">{{ word('neededNote') }}</p>
    </section>
    <ul v-if="criteria.length > 0" class="tests" :aria-label="word('criteria.measure')">
      <li v-for="row in criteria" :key="row.key">
        <div class="tests__says">
          <h3>{{ row.name }}</h3><StatusChip :tone="row.met[0]" :label="row.met[1]" />
          <p><b>{{ isolateFigures(row.came) }}</b> <span>{{ word('criteria.asked') }}: {{ isolateFigures(row.asked) }}</span></p>
        </div>
        <template v-if="row.scale">
          <div class="tests__scale" dir="ltr" aria-hidden="true">
            <Stretch class="tests__range" look="open" hue="violet" :round="10" :style="{ insetInlineStart: `${row.scale.from}%`, inlineSize: `${row.scale.wide}%` }" />
            <i class="tests__base" :style="{ insetInlineStart: `${row.scale.base}%` }" />
            <i v-for="mark in row.scale.bounds" :key="mark" class="tests__bound" :style="{ insetInlineStart: `${mark}%` }"><small><bdi>{{ word('criteria.asked') }}</bdi></small></i>
          </div>
          <dl><div v-for="end in row.ends" :key="end.key"><dt>{{ end.label }}</dt><dd>{{ isolateFigures(end.value) }}</dd></div></dl>
        </template>
      </li>
    </ul>
    <p class="asks__about">{{ sentenceOf(shown.about, locale) }}</p>
  </div>
</template>

<style scoped>
.asks { container: asks / inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-5); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.asks p { margin: 0; }
.asks__head { display: grid; gap: var(--space-2); }
.asks .asks__verdict { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); color: var(--text); }
.needs { display: grid; align-content: start; gap: var(--space-1); }
/* In a hand the verdict is read in two lines, and the sum begins in the first half of the window. */
@media (max-width: 719px) { .asks .asks__verdict { font-size: var(--type-5); } }
.needs .needs__sum { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); color: var(--text); }
.needs .needs__sum.is-none { font-size: var(--type-3); }
.needs__bar { display: flex; gap: var(--space-1); block-size: 40px; margin-block: var(--space-2); }
.needs__bar :deep(svg) { flex: none; block-size: 100%; }
.needs__bar :deep(svg:last-child) { flex: 0 1 auto; }
.needs__budget b, .tests b { font-weight: var(--weight-figure); color: var(--text); }
.needs__note, .asks__about { color: var(--text-3); }
.asks__about { max-width: 60rem; }
.tests { display: grid; align-content: start; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.tests__says { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-3); }
.tests__says p { flex: 1 0 100%; display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.tests__says p b { font-size: var(--type-5); line-height: var(--leading-tight); }
.tests h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.tests__scale { position: relative; block-size: 40px; margin-block: var(--space-6) var(--space-1); border-block-end: 2px solid var(--ring-rest); }
.tests__range { position: absolute; inset-block-start: 6px; block-size: 26px; }
.tests__base { position: absolute; inset-block: 0 4px; inline-size: 4px; translate: -50%; border-radius: var(--corner-mark); background: var(--text); }
.tests__bound { position: absolute; inset-block: 0; border-inline-start: 2px dashed var(--amber-hue); }
.tests__bound small { position: absolute; inset-block-end: 100%; inset-inline-start: 0; translate: -50%; font-size: var(--type-1); font-style: normal; line-height: var(--leading-head); white-space: nowrap; color: var(--text-2); }
.tests dl { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-2) var(--space-4); margin: 0; direction: ltr; }
.tests dd { margin: 0; font-weight: var(--weight-name); color: var(--text); }
@container asks (min-width: 640px) { .asks { grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: var(--space-6); } .asks__head, .asks__about { grid-column: 1 / -1; } }
</style>
