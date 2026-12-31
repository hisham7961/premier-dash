<script setup>
/*
 * Something that is known, from a record of the company or from what is remembered: the words, where they come from, and of which day. Words that
 * begin with their own name have it once, and that a person said it is not said twice.
 */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StandingChip from '../../strategy/StandingChip.vue';
import { comma, directionOf, inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { wordOf } from '../../../lib/workforce/memory.js';

const props = defineProps({
    /** `{ key, id, layer, kind, about, about_ar, text, text_ar, source, link, standing, authority, as_of, until, out_of_date, is_cut }` */
    known: { type: Object, required: true },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.known.${key}`, values);
const about = computed(() => inLocale(props.known, 'about', locale.value) ?? wordOf(t, 'source', props.known.source?.kind));
const text = computed(() => inLocale(props.known, 'text', locale.value));
/** A record is opened where it stands, and what is remembered on its own page. */
const to = computed(() => (props.known.id === null ? props.known.link : `/workforce/memory/${props.known.id}`));
/** The authority says already that a person said it. */
const isTheirWord = computed(() => props.known.source.kind === 'person' && props.known.id !== null && props.known.authority === 'person');
/** What an employee is told begins with what it is about. */
const isNamed = computed(() => text.value?.startsWith(`${about.value}:`) === true);
const facts = computed(() => [
    props.known.source && [isTheirWord.value ? null : wordOf(t, 'source', props.known.source.kind), props.known.source.title].filter(Boolean).join(comma(locale.value)),
    t(`workforce.memory.layer.${props.known.layer}`),
    wordOf(t, 'kind', props.known.kind),
    props.known.id !== null && t(`workforce.memory.authority.${props.known.authority}`),
    props.known.as_of && word('asOf', { day: formatDate(props.known.as_of, locale.value) }),
    props.known.until && word('until', { day: formatDate(props.known.until, locale.value) }),
].filter(Boolean));
</script>

<template>
  <li class="known">
    <div class="known__head">
      <p class="known__name" :class="{ 'sr-only': isNamed }"><bdi :dir="directionOf(about, locale)">{{ isolateFigures(about) }}</bdi></p>
      <StandingChip :standing="known.standing" />
    </div>
    <p class="known__text"><bdi>{{ text }}</bdi></p>
    <p v-if="known.out_of_date" class="known__late">{{ wordOf(t, 'outOfDate', known.out_of_date) }}</p>
    <p v-if="known.is_cut" class="known__late">{{ word('cut') }}</p>
    <p class="known__facts"><template v-for="(fact, i) in facts" :key="fact"><bdi :dir="directionOf(fact, locale)">{{ isolateFigures(fact) }}</bdi><template v-if="i < facts.length - 1">{{ comma(locale) }}</template></template></p>
    <slot />
    <OpenableLink v-if="to" class="known__to" :to="to" :aria-label="`${word('read')}: ${about}`">{{ word('read') }}</OpenableLink>
  </li>
</template>

<style scoped>
.known { position: relative; padding-block: var(--space-3); }
.known__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); }
.known__name { margin: 0; min-width: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text-2); overflow-wrap: anywhere; }
.known__text { margin: var(--space-1) 0 0; max-width: 78ch; font-size: var(--type-3); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; white-space: pre-line; }
.known__late { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--watch); }
.known__facts { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.known__to { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
