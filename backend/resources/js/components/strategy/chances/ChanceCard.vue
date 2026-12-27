<script setup>
/* One opportunity on the board: its place in the order with what is known, what stands in the way, and what comes next. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { labelOf, priorityOf } from '../../../lib/strategy/chances.js';
import { sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.pipeline.${key}`, values);
const about = computed(() => formatFacts([labelOf(props.one.type, locale.value), props.one.country ? countryName(props.one.country, locale.value) : null, props.one.reopened ? word('reopened') : null].filter(Boolean), locale.value));
const next = computed(() => {
    const { next_step: step, next_step_on: on, owner } = props.one;

    return [
        // Of what was only just found, that nobody has it goes without saying.
        owner ? word('of', { name: asWritten(owner.name) }) : props.one.stage?.value === 'discover' ? null : word('nobody'),
        step ? word(on ? 'nextOn' : 'next', { step: asWritten(step), day: on ? formatDate(on, locale.value) : null }) : null,
        props.one.deferred_until ? word('deferred', { day: formatDate(props.one.deferred_until, locale.value) }) : null,
    ].filter(Boolean);
});
</script>

<template>
  <article class="chance">
    <OpenableLink class="chance__name" :to="`/strategy/pipeline/${one.id}`"><bdi>{{ inLocale(one, 'title', locale) }}</bdi></OpenableLink>
    <p class="chance__about">{{ about }}</p>
    <p class="chance__priority">{{ isolateFigures(priorityOf(one.score, { t, locale })) }}</p>
    <p v-for="line in sentencesOf(one.blockers, locale)" :key="line" class="chance__blocker">{{ isolateFigures(word('inTheWay', { what: line })) }}</p>
    <p v-for="line in next" :key="line" class="chance__about">{{ isolateFigures(line) }}</p>
  </article>
</template>

<style scoped>
.chance { padding: var(--space-3) var(--space-3); border-radius: var(--radius-md); background: var(--surface); }
.chance p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.chance__name { display: block; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--brand-ink); text-decoration: none; overflow-wrap: anywhere; }
.chance__name:hover { text-decoration: underline; }
.chance__about { color: var(--text-muted); }
.chance__priority { color: var(--text); font-variant-numeric: tabular-nums; }
.chance__blocker { color: var(--danger-text); }
</style>
