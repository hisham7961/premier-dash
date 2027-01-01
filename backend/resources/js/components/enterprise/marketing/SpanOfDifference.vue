<script setup>
/*
 * What experiments showed, each as the span its difference lies in, on one scale around nought: more among those who saw it runs with the
 * reading in teal, less runs against it in coral. Solid where chance decided who was left out, hatched where it was only observed. A span
 * that holds nought is plain hatching, because nobody can tell, and an outline had too few people. The stroke in it is what was seen.
 *
 *     <SpanOfDifference :items="[one]" lone />      one line, large, for the page of that experiment
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import UiLink from '../../OpenableName.vue';
import { formatNumber } from '../../../lib/format.js';
import { amidLine, inOneLine } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** Experiments that were read and compared, as the server tells them. */ items: { type: Array, required: true }, lone: Boolean, /** The way to one of them. */ to: { type: Function, default: null } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.marketing.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value, decimals: 2 });
const ends = computed(() => {
    const all = props.items.flatMap(({ measured }) => [Number(measured.from), Number(measured.to)]);
    const [low, high] = [Math.min(0, ...all), Math.max(0, ...all)];
    const room = (high - low || 1) * 0.06;

    return [low - room, high + room];
});
/** Nought this near to an end leaves no room for the word of that end. */
const NEAR = 24;
const at = (value) => ((Number(value) - ends.value[0]) / (ends.value[1] - ends.value[0])) * 100;
const lookOf = ({ verdict, result }) => {
    if (verdict === 'no_difference') return { look: 'unknown' };
    if (!['more', 'less'].includes(verdict)) return { look: 'empty' };

    return { look: result === 'randomised' ? 'full' : 'open', hue: verdict === 'more' ? 'teal' : 'coral' };
};
const lanes = computed(() => props.items.map((one) => ({
    one, look: lookOf(one), start: `${at(one.measured.from)}%`, wide: `${at(one.measured.to) - at(one.measured.from)}%`, seen: `${at(one.measured.difference)}%`,
    says: inOneLine([word(`verdicts.${one.verdict}`), amidLine(word(`results.${one.result}`))], locale.value),
})));
</script>

<template>
  <div class="spans" :class="{ 'spans--lone': lone }" :style="{ '--nought': `${at(0)}%` }">
    <ul>
      <li v-for="lane in lanes" :key="lane.one.id">
        <span v-if="!lone" class="spans__name"><UiLink :to="to?.(lane.one)"><bdi>{{ lane.one.title }}</bdi></UiLink><small>{{ lane.says }}</small></span>
        <span class="spans__bar" aria-hidden="true">
          <Stretch v-bind="lane.look" :round="lone ? 14 : 8" class="spans__part" :style="{ insetInlineStart: lane.start, inlineSize: lane.wide }" />
          <i class="spans__seen" :style="{ insetInlineStart: lane.seen }" />
        </span>
        <span v-if="!lone" class="spans__figure">{{ number(lane.one.measured.difference) }}</span>
        <span class="sr-only">{{ word('span') }} {{ word('fromToPoints', { from: number(lane.one.measured.from), to: number(lane.one.measured.to) }) }}</span>
      </li>
    </ul>
    <p class="spans__axis" aria-hidden="true"><span><b>{{ at(0) < NEAR ? '' : word('less') }}</b><i :class="{ 'is-first': at(0) < 12, 'is-last': at(0) > 88 }">{{ word('noDifference') }}</i><b>{{ at(0) > 100 - NEAR ? '' : word('more') }}</b></span></p>
  </div>
</template>

<style scoped>
.spans { display: grid; align-content: end; flex: 1 1 auto; gap: var(--space-2); margin-block-start: var(--space-4); }
.spans ul { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 8fr) auto; gap: var(--space-3) var(--space-5); margin: 0; padding: 0; list-style: none; }
.spans li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; }
.spans__name { display: grid; gap: var(--space-1); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.spans__name small { font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.spans__figure { font-size: var(--type-3); font-weight: var(--weight-figure); text-align: end; }
.spans__bar { position: relative; block-size: 36px; }
.spans__bar::before { content: ''; position: absolute; inset-block: calc(var(--space-3) / -2); inset-inline-start: var(--nought); inline-size: 2px; background: var(--text-3); }
.spans__part { position: absolute; inset-block: var(--space-2); block-size: calc(100% - var(--space-4)); }
.spans__seen { position: absolute; inset-block: 0; inline-size: 4px; border-radius: var(--corner-pill); background: var(--text); translate: -50% 0; }
.spans__seen:dir(rtl) { translate: 50% 0; }
.spans__axis { display: grid; grid-template-columns: minmax(0, 5fr) minmax(0, 8fr) auto; gap: var(--space-5); margin: 0; font-size: var(--type-0); color: var(--text-2); }
.spans__axis > span { position: relative; grid-column: 2; display: flex; justify-content: space-between; min-block-size: var(--space-5); }
.spans__axis b { font-weight: var(--weight-text); }
.spans__axis i { position: absolute; inset-inline-start: var(--nought); font-style: normal; white-space: nowrap; translate: -50% 0; }
.spans__axis i:dir(rtl) { translate: 50% 0; }
.spans__axis i.is-first { inset-inline-start: 0; translate: none; }
.spans__axis i.is-last { inset-inline: auto 0; translate: none; }
.spans--lone ul, .spans--lone .spans__axis { grid-template-columns: minmax(0, 1fr); }
.spans--lone .spans__axis > span { grid-column: 1; }
.spans--lone .spans__bar { block-size: 84px; }
@media (max-width: 640px) {
  .spans ul { grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-4) var(--space-3); }
  .spans li { gap: var(--space-2) var(--space-3); }
  .spans__bar { grid-column: 1 / -1; grid-row: 2; }
  .spans__axis { grid-template-columns: minmax(0, 1fr); }
  .spans__axis > span { grid-column: 1; }
  .spans--lone .spans__bar { block-size: 64px; }
}
</style>
