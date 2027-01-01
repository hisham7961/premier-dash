<script setup>
/*
 * How often a procedure was followed: the cases as one band by how they went, what no step on the road above can say, and the cases that went
 * otherwise, each with the step it went around.
 */
import { computed } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ followed: { type: Object, required: true }, /** `elsewhere` and `unmeasured` of `wayOf`: what the road does not show. */ way: { type: Object, required: true }, /** `stepSaid` of the versions: a step in words, where the source has a code. */ said: { type: Function, default: (activity) => activity } });

const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.keep.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const number = (value) => formatNumber(value, { locale: locale.value });
const HUES = { as_written: 'teal', skipped: 'coral', other_order: 'amber', still_open: 'graphite' };
const counts = computed(() => props.followed.counts.map((one) => ({ ...one, hue: HUES[one.key] ?? 'graphite', isOpen: one.key === 'still_open', share: props.followed.cases > 0 ? one.count / props.followed.cases : 0 })));
const FIRST = 6;
const cases = computed(() => [{ key: 'first', its: props.followed.otherwise.slice(0, FIRST) }, { key: 'rest', its: props.followed.otherwise.slice(FIRST) }].filter(({ its }) => its.length > 0));
const notes = computed(() => [
    props.followed.is_all ? null : word('notAllCases'), props.followed.before > 0 ? word('beforeAny', { n: number(props.followed.before) }) : null,
    ...props.way.elsewhere.map((one) => `${asWritten(props.said(one.activity))}: ${say(one.title)} (${number(one.count)})`), props.way.unmeasured.length > 0 ? word('notMeasured', { steps: inOneLine(props.way.unmeasured, locale.value) }) : null,
].filter(Boolean));
</script>

<template>
  <div class="followed" :class="{ 'has-cases': followed.otherwise.length > 0 }">
    <div>
      <div class="followed__band" aria-hidden="true"><i v-for="one in counts.filter(({ count }) => count > 0)" :key="one.key" :class="`hue-${one.hue}`" :style="{ flexGrow: one.share }"><Stretch :look="one.isOpen ? 'open' : 'full'" :hue="one.hue" :round="0" /></i></div>
      <dl class="followed__counts"><div v-for="one in counts" :key="one.key" :class="[`hue-${one.hue}`, { 'is-none': one.count === 0 }]"><dt>{{ say(one.title) }}</dt><dd>{{ number(one.count) }}</dd></div></dl>
      <p v-for="note in notes" :key="note">{{ note }}</p>
    </div>
    <div v-if="followed.otherwise.length > 0">
      <h3>{{ word('theCases') }}</h3>
      <component :is="part.key === 'rest' ? FoldedPart : 'div'" v-for="part in cases" :key="part.key" v-bind="part.key === 'rest' ? { label: word('moreCases', { n: number(part.its.length) }) } : {}">
        <ul>
          <li v-for="one in part.its" :key="one.key">
            <p class="followed__name"><OpenableName v-if="one.link" :to="one.link"><bdi>{{ one.key }}</bdi></OpenableName><bdi v-else>{{ one.key }}</bdi></p>
            <p class="followed__how" :class="one.how === 'skipped' ? 'hue-coral' : 'hue-amber'"><b>{{ say(one.title) }}</b>{{ `: ${inOneLine(one.steps.map((step) => asWritten(said(step, one.version))), locale)}` }}</p>
            <p>{{ word('caseLine', { day: formatDate(one.began, locale), n: one.version }) }}</p>
          </li>
        </ul>
      </component>
    </div>
  </div>
</template>

<style scoped>
.followed { display: grid; gap: var(--space-5) var(--space-6); align-items: start; margin-block-start: var(--space-3); }
.followed p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); overflow-wrap: anywhere; }
.followed__band { display: flex; gap: var(--space-1); block-size: 56px; }
.followed__band i { flex: 1 1 0; min-inline-size: 6px; overflow: hidden; border-radius: var(--corner-mark); }
.followed__band svg { block-size: 100%; }
.followed__counts { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-3) var(--space-4); margin: var(--space-4) 0; }
.followed__counts div { display: grid; align-content: space-between; }
.followed__counts dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.followed__counts dd { margin: 0; font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); color: var(--hue-ink); }
.followed__counts .is-none dd { color: var(--text-3); }
.followed h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-name); }
.followed ul { margin: 0; padding: 0; list-style: none; }
.followed li { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 4fr) minmax(0, 5fr); gap: 0 var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--border); }
.followed .followed__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.followed__how b { font-weight: var(--weight-name); color: var(--hue-ink); }
@media (min-width: 1081px) { .has-cases { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); } }
@media (max-width: 640px) { .followed__counts { grid-template-columns: repeat(2, minmax(0, 1fr)); } .followed li { grid-template-columns: minmax(0, 1fr); } }
</style>
