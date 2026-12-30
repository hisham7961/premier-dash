<script setup>
/*
 * What was found and nobody has looked at yet, the highest in the order first. Nearly all of them are known too little to be scored, for the same
 * reason: that is said once under them, and a score beside a name is one of the few that have one.
 */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableName from '../../OpenableName.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, priorityOf } from '../../../lib/strategy/chances.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { theUsual } from '../../../lib/sameForAll.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ rows: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const read = computed(() => props.rows.map((one) => ({
    id: one.id, name: inLocale(one, 'title', locale.value), to: `/strategy/pipeline/${one.id}`, says: priorityOf(one.score, { t, locale: locale.value }), hasScore: one.score.value !== null,
    blockers: sentencesOf(one.blockers, locale.value),
    about: formatFacts([labelOf(one.type, locale.value), one.country ? countryName(one.country, locale.value) : null, one.reopened ? word('reopened') : null, one.owner ? asWritten(one.owner.name) : null, one.next_step ? word(one.next_step_on ? 'nextOn' : 'next', { step: asWritten(one.next_step), day: one.next_step_on ? formatDate(one.next_step_on, locale.value) : null }) : null].filter(Boolean), locale.value),
})));
const usual = computed(() => { const said = theUsual(read.value.map(({ says }) => says)); return said !== null && !read.value.some(({ says, hasScore }) => hasScore && says === said) ? said : null; });
</script>

<template>
  <div class="found">
    <ul>
      <li v-for="one in read" :key="one.id">
        <p class="found__name"><OpenableName :to="one.to"><bdi>{{ one.name }}</bdi></OpenableName></p>
        <p>{{ isolateFigures(one.about) }}</p>
        <p v-if="one.says !== usual" :class="{ found__score: one.hasScore }">{{ isolateFigures(one.says) }}</p>
        <span v-else class="sr-only">{{ isolateFigures(one.says) }}</span>
        <p v-for="line in one.blockers" :key="line" class="found__blocker">{{ isolateFigures(word('inTheWay', { what: line })) }}</p>
      </li>
    </ul>
    <NoteLine v-if="usual" :notes="[word('usualScore', { what: usual })]" />
  </div>
</template>

<style scoped>
.found { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.found ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.found li { display: grid; align-content: start; gap: var(--space-1); min-width: 0; }
.found p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.found .found__name { font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); color: var(--text); }
.found .found__score { color: var(--teal-ink); font-weight: var(--weight-name); }
.found .found__blocker { color: var(--critical); }
</style>
