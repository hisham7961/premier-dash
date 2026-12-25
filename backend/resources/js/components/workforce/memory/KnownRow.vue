<script setup>
/* Something that is known, from a record of the company or from what is remembered: the words, where they come from, and of which day. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StandingChip from '../../strategy/StandingChip.vue';
import { directionOf, inLocale } from '../../../lib/bilingual.js';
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
const facts = computed(() => [
    props.known.source && [wordOf(t, 'source', props.known.source.kind), props.known.source.title].filter(Boolean).join(locale.value === 'ar' ? '، ' : ', '),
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
      <p class="known__name"><bdi :dir="directionOf(about, locale)">{{ isolateFigures(about) }}</bdi></p>
      <StandingChip :standing="known.standing" />
    </div>
    <p class="known__text"><bdi>{{ text }}</bdi></p>
    <p v-if="known.out_of_date" class="known__late">{{ wordOf(t, 'outOfDate', known.out_of_date) }}</p>
    <p v-if="known.is_cut" class="known__late">{{ word('cut') }}</p>
    <ul class="known__facts"><li v-for="fact in facts" :key="fact"><bdi :dir="directionOf(fact, locale)">{{ isolateFigures(fact) }}</bdi></li></ul>
    <slot />
    <OpenableLink v-if="to" class="known__to" :to="to" :aria-label="`${word('read')}: ${about}`">{{ word('read') }}</OpenableLink>
  </li>
</template>

<style scoped>
.known { padding: 14px 16px; }
.known + .known { border-block-start: 1px solid var(--border); }
.known__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 4px 12px; }
.known__name { margin: 0; flex: 1 1 200px; min-width: 0; font-size: 15px; line-height: 1.6; font-weight: 600; color: var(--text); overflow-wrap: anywhere; }
.known__text { margin: 2px 0 0; max-width: 78ch; font-size: 14px; line-height: 1.75; color: var(--text); overflow-wrap: anywhere; white-space: pre-line; }
.known__late { margin: 4px 0 0; font-size: 13px; line-height: 1.6; color: var(--warning-text); }
.known__facts { list-style: none; margin: 6px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 2px 16px; font-size: 12.5px; line-height: 1.6; color: var(--text-muted); }
.known__facts li { min-width: 0; overflow-wrap: anywhere; }
.known__to { display: inline-flex; align-items: center; min-height: 40px; font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
</style>
