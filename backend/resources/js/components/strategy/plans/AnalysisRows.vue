<script setup>
/*
 * The analyses there are, each by the shape of its kind and with a dot for every point that was kept in it; what the figures suggested and nobody
 * decided on stands as rings behind them. One nothing was written into has a hollow shape. Who began them is said once where it was one person.
 */
import { computed } from 'vue';
import KindShape from '../../marks/KindShape.vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableName from '../../OpenableName.vue';
import { analysisAt } from '../../../lib/strategy/plans.js';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ analyses: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.studies.${key}`, values);
/** More than this many dots are read no quicker than their figure. */
const MOST = 24;
const usual = computed(() => {
    const names = new Set(props.analyses.map(({ made_by: by }) => by));

    return names.size === 1 && props.analyses.length > 1 ? [...names][0] : null;
});
const rows = computed(() => props.analyses.map((one) => ({
    ...one, to: analysisAt(one.id), isEnded: one.state?.value === 'ended',
    about: formatFacts([t(`strategy.plans.kinds.${one.kind.value}.short`), one.plan ? word('ofPlan', { name: asWritten(one.plan.name) }) : null].filter(Boolean), locale.value),
    begun: usual.value === null ? word('begun', { name: asWritten(one.made_by), at: formatDate(one.made_at, locale.value) }) : word('begunOn', { day: formatDate(one.made_at, locale.value) }),
    dots: one.points + one.suggested > MOST ? [] : [...Array(one.points).fill('kept'), ...Array(one.suggested).fill('open')],
    holds: formatFacts([one.points > 0 ? tn('strategy.plans.studies.points', one.points) : one.suggested > 0 ? null : word('empty'), one.suggested > 0 ? tn('strategy.plans.studies.wait', one.suggested) : null].filter(Boolean), locale.value),
})));
</script>

<template>
  <div class="holds">
    <ul>
      <li v-for="row in rows" :key="row.id">
        <KindShape :kind="row.kind.value" :is-open="row.points === 0" />
        <div class="holds__is"><OpenableName class="holds__name" :to="row.to"><bdi>{{ row.name }}</bdi></OpenableName><p>{{ isolateFigures(row.about) }}</p></div>
        <div class="holds__what"><span v-if="row.dots.length > 0" class="holds__dots" aria-hidden="true"><i v-for="(dot, at) in row.dots" :key="at" :class="`is-${dot}`" /></span><p>{{ isolateFigures(row.holds) }}</p></div>
        <p class="holds__begun">{{ isolateFigures(row.begun) }}<template v-if="row.isEnded"> <strong>{{ sentenceOf(row.state.label, locale) ?? word('ended') }}</strong></template></p>
      </li>
    </ul>
    <NoteLine v-if="usual" :notes="[word('allBy', { name: asWritten(usual) })]" />
  </div>
</template>

<style scoped>
.holds { container-type: inline-size; }
.holds ul { margin: 0; padding: 0; list-style: none; }
.holds p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.holds li { --shape: 44px; --mark: var(--violet-lit); position: relative; display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: var(--space-1) var(--space-4); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.holds li:first-child { border-block-start: 0; }
.holds li:hover { background: var(--control); }
.holds__is { min-width: 0; }
.holds__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.holds__name { position: static; }
.holds__name::after { content: ''; position: absolute; inset: 0; }
.holds__dots { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.holds__dots i { inline-size: 12px; block-size: 12px; border: 2px solid var(--violet-lit); border-radius: var(--corner-pill); }
.holds__dots .is-kept { background: var(--violet-lit); }
.holds__what, .holds__begun { grid-column: 2; }
.holds__what { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); }
.holds .holds__begun { color: var(--text-3); }
.holds__begun strong { font-weight: var(--weight-name); color: var(--text); }
@container (min-width: 40rem) {
    .holds li { grid-template-columns: auto minmax(0, 6fr) minmax(0, 3fr) minmax(0, 2fr); gap: var(--space-5); }
    .holds__what, .holds__begun { grid-column: auto; }
    .holds__what { display: grid; justify-items: start; }
}
</style>
