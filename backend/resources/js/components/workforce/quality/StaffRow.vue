<script setup>
/*
 * One AI employee among the others: the measures of its role, each with what it was counted from, and what lies on
 * its table. What cannot be said yet is named once and takes no room. Nothing here puts one before another.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import WhoLine from '../shared/WhoLine.vue';
import { countsOf, markOf, measured } from '../../../lib/workforce/quality.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true }, to: { type: Object, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.quality.measures.${key}`, values);
const known = computed(() => props.one.measures.filter((measure) => measured(measure, t, locale.value) !== null));
const unknown = computed(() => props.one.measures.filter((measure) => measured(measure, t, locale.value) === null).map((measure) => inLocale(measure, 'name', locale.value)));
const load = computed(() => {
    const { open, late, in_review: review, stuck } = props.one.load;

    return [tn('workforce.quality.measures.open', open), late > 0 ? tn('workforce.quality.measures.late', late) : null, review > 0 ? tn('workforce.quality.measures.inReview', review) : null, stuck > 0 ? tn('workforce.quality.measures.stuck', stuck) : null].filter(Boolean);
});
const below = (measure) => [
    measure.share === null ? null : countsOf(measure, t, locale.value),
    measure.target === null ? null : word(measure.more_is_better ? 'goalUp' : 'goalDown', { goal: `${Number(measure.target)}%` }),
].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', ');
</script>

<template>
  <li class="staff">
    <div class="staff__who">
      <WhoLine :who="one.who" />
      <p>{{ isolateFigures(load.join(locale === 'ar' ? '، ' : ', ')) }}</p>
      <OpenableLink class="staff__way" :to="to">{{ word('details') }}</OpenableLink>
    </div>
    <div class="staff__is">
      <dl v-if="known.length > 0">
        <div v-for="measure in known" :key="measure.key">
          <dt>{{ inLocale(measure, 'name', locale) }}</dt>
          <dd><strong class="figures">{{ isolateFigures(measured(measure, t, locale)) }}</strong><StateMark v-if="measure.reaches === false" :told="{ tone: 'warning', icon: 'alert', en: word('short'), ar: word('short') }" /></dd>
          <dd v-if="below(measure)" class="staff__below">{{ isolateFigures(below(measure)) }}</dd>
          <dd v-if="measure.state.code !== 'verified'"><StateMark :told="markOf('measure', measure.state)" /></dd>
        </div>
      </dl>
      <p v-if="unknown.length > 0" class="staff__unknown">{{ word(known.length > 0 ? 'unknown' : 'allUnknown', { names: formatList(unknown, locale) }) }}</p>
    </div>
  </li>
</template>

<style scoped>
.staff { display: grid; grid-template-columns: minmax(13rem, 1fr) minmax(0, 3fr); gap: var(--space-3) var(--space-5); padding: var(--space-4); border-block-end: 1px solid var(--border); }
.staff:last-child { border-block-end: 0; }
.staff p { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.staff__way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.staff dl { display: grid; grid-template-columns: repeat(auto-fill, minmax(11.5rem, 1fr)); gap: var(--space-3) var(--space-4); margin: 0; }
.staff dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.staff dd { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; }
.staff dd strong { font-size: var(--type-3); line-height: var(--leading-body); }
.staff .staff__below { font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 860px) { .staff { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 520px) { .staff dl { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
