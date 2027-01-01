<script setup>
/* One thing that is counted in every company, on one scale: the company, how many, and a bar as long as its count beside the most any of them has. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { dayOn, formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { isTold, pageOf } from '../../../lib/strategy/group.js';
import { numberOf } from '../../../lib/strategy/standing.js';
import { sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line as the server sends it: `{ title, of }`. */
    line: { type: Object, required: true },
    called: { type: Function, required: true },
    /** They have the block to themselves. */
    large: { type: Boolean, default: false },
});
const { t, locale } = useI18n();
const most = computed(() => Math.max(1, ...props.line.of.map((of) => numberOf(of) ?? 0)));
const days = computed(() => [...new Set(props.line.of.filter(isTold).map(({ fact }) => dayOn(fact.as_of ?? '')))]);
const asOf = (day) => t('strategy.group.lines.asOf', { day: formatDate(day, locale.value) });
const rows = computed(() => props.line.of.map((of) => ({
    id: of.company_id, name: props.called(of.company_id), isKnown: isTold(of), to: of.fact?.link ? pageOf(of.fact.link, of.company_id) : null,
    count: numberOf(of), why: sentenceOf(of.fact?.why_none ?? of.why_none, locale.value) ?? t('strategy.parts.notKnown'),
    /** What has to be known to read the count, and its own day where they are not all of one. */
    about: isTold(of) ? [
        sentenceOf(of.fact.why_none, locale.value), days.value.length > 1 && of.fact.as_of ? asOf(of.fact.as_of) : null,
        (of.fact.coverage ?? null) !== null && Number(of.fact.coverage) < 100 ? t('strategy.parts.coverage.says', { share: shareOf(of.fact.coverage, locale.value) }) : null,
    ].filter(Boolean) : [],
})).sort((one, other) => (other.count ?? -1) - (one.count ?? -1)));
/** One day for all of them, said once. */
const day = computed(() => (days.value.length === 1 && days.value[0] !== '' ? asOf(days.value[0]) : null));
</script>

<template>
  <div class="counted" :class="{ 'counted--large': large }">
    <ul>
      <li v-for="one in rows" :key="one.id">
        <OpenableName :to="one.to" class="counted__name"><bdi>{{ one.name }}</bdi></OpenableName>
        <b v-if="one.isKnown && one.count !== null">{{ formatNumber(one.count, { locale }) }}</b>
        <i v-if="one.count > 0" aria-hidden="true"><span :style="{ inlineSize: `${(one.count / most) * 100}%` }" /></i>
        <small v-if="!one.isKnown">{{ isolateFigures(one.why) }}</small>
        <small v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</small>
      </li>
    </ul>
    <p v-if="day">{{ isolateFigures(day) }}</p>
  </div>
</template>

<style scoped>
.counted { display: grid; gap: var(--space-3); min-width: 0; }
.counted ul { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.counted li { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: end; gap: var(--space-1) var(--space-3); }
.counted__name { font-size: var(--type-2); line-height: var(--leading-head); overflow-wrap: anywhere; }
.counted b { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.counted--large li:first-child b { font-size: var(--type-6); }
.counted i { grid-column: 1 / -1; display: block; block-size: 14px; }
.counted i span { display: block; min-inline-size: 6px; block-size: 100%; border-radius: var(--corner-pill); background: currentColor; }
.counted small { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); }
.counted p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
</style>
