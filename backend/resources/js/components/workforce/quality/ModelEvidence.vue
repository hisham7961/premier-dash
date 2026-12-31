<script setup>
/*
 * What the answer for one kind of work rests on: each model with whether it is good enough and why, how many cases it answered right, how long it
 * takes and what a case costs beside the others, what people said of its work here, and where the data goes. Of one that
 * was asked too little the cases it still wants are drawn, and of one that was never asked nothing else is said.
 */
import { computed } from 'vue';
import DotCount from '../../layout/DotCount.vue';
import StateMark from '../shared/StateMark.vue';
import { amidLine, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { bestFirst, countsOf, markOf, shareText } from '../../../lib/workforce/quality.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { written } from '../../../lib/workforce/cost.js';

const props = defineProps({
    /** The models of a line of `GET quality/models`. */
    models: { type: Array, required: true },
    /** Under so many cases nothing is said of a model. */
    least: { type: Number, required: true },
    mayCost: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.models.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });
const missing = computed(() => t('strategy.parts.notKnown'));
/** How much of the most of them all, where there is more than one to lay beside another. */
const partOf = (key, value) => { const all = props.models.map((one) => one[key]).filter((one) => one !== null && one !== undefined); return all.length > 1 && value !== null && Math.max(...all) > 0 ? `${(value / Math.max(...all)) * 100}%` : null; };
const reviewed = ({ work }) => (work.looked_at > 0 ? word('accepted', { n: count(work.accepted), all: count(work.looked_at) }) : null);
const told = computed(() => bestFirst(props.models).map((one) => ({
    one, isAsked: one.cases > 0 || one.evaluated_on !== null, name: inLocale(one, 'name', locale.value),
    figures: [
        { key: 'right', label: word('right'), said: shareText(one.share, locale.value) ?? missing.value, under: inOneLine([countsOf({ numerator: one.right, denominator: one.cases }, t, locale.value), one.broke > 0 ? amidLine(word('broke', { n: count(one.broke) })) : null].filter(Boolean), locale.value) },
        { key: 'time', label: word('time'), said: one.milliseconds === null ? missing.value : word('seconds', { n: formatNumber(String(one.milliseconds / 1000), { locale: locale.value, decimals: 1 }) }), part: partOf('milliseconds', one.milliseconds) },
        ...(props.mayCost ? [{ key: 'cost', label: word('cost'), said: one.cost_micros === null ? missing.value : written(String(one.cost_micros / 1000000), 'USD', locale.value), part: partOf('cost_micros', one.cost_micros) }] : []),
    ],
    lines: [
        { key: 'work', label: word('reviewed'), said: reviewed(one) ?? word('notReviewed') },
        { key: 'where', label: word('where'), said: word(one.evaluated_on === null ? 'whereUnknown' : one.is_local ? 'inside' : 'outside') },
        { key: 'asked', label: word('asked'), said: one.evaluated_on ? formatDate(one.evaluated_on, locale.value) : word('never') },
    ],
})));
const hasNever = computed(() => told.value.some(({ isAsked }) => !isAsked));
</script>

<template>
  <div class="rests">
    <section v-for="{ one, name, isAsked, figures, lines } in told" :key="one.id">
      <header><b><bdi>{{ name }}</bdi></b><small v-if="one.provider"><bdi>{{ one.provider }}</bdi></small></header>
      <StateMark :told="markOf('fit', one.state)" :why="one.why ? { text: one.why.en, text_ar: one.why.ar } : null" />
      <div v-if="one.cases < least" class="rests__cases"><DotCount :count="one.cases" :of="least" :large="models.length === 1 ? (isAsked ? 3 : 4) : false" :most="isAsked ? 36 : 60" /><small>{{ isolateFigures(word('casesAsked', { n: count(one.cases), all: count(least) })) }}</small></div>
      <template v-if="isAsked">
        <dl class="rests__figures"><div v-for="each in figures" :key="each.key"><dt>{{ each.label }}</dt><dd>{{ isolateFigures(each.said) }}<small v-if="each.under">{{ isolateFigures(each.under) }}</small></dd><i v-if="each.part" aria-hidden="true"><i :style="{ inlineSize: each.part }" /></i></div></dl>
        <dl class="rests__lines"><div v-for="each in lines" :key="each.key"><dt>{{ each.label }}</dt><dd>{{ isolateFigures(each.said) }}</dd></div></dl>
      </template>
      <p v-else-if="reviewed(one)">{{ isolateFigures(inOneLine([word('reviewed'), amidLine(reviewed(one))], locale)) }}</p>
    </section>
    <p v-if="hasNever" class="rests__note">{{ word('onceAsked') }}</p>
  </div>
</template>

<style scoped>
.rests { container: rests / inline-size; display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.rests section { display: grid; grid-template-columns: minmax(0, 1fr); justify-items: start; gap: var(--space-2); }
.rests section + section { padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
.rests header { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.rests header b { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.rests small, .rests dt { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.rests dl, .rests dd, .rests p { margin: 0; }
.rests__cases { display: grid; gap: var(--space-1); inline-size: 100%; padding-block: var(--space-1); }
.rests__figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(110px, 1fr)); gap: var(--space-3) var(--space-4); inline-size: 100%; }
.rests__figures div { display: grid; align-content: start; gap: var(--space-1); }
.rests__figures dd { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-figure); }
.rests__figures dd small { display: block; }
.rests__figures div > i { display: block; block-size: 6px; border-radius: var(--corner-pill); background: var(--rest); }
.rests__figures div > i i { display: block; block-size: 100%; border-radius: inherit; background: var(--text); }
.rests__lines { display: grid; gap: var(--space-1); inline-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); }
.rests__lines div { display: flex; justify-content: space-between; gap: var(--space-3); }
.rests__lines dd { text-align: end; }
.rests p { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
