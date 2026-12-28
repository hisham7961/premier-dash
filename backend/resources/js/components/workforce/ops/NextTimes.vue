<script setup>
/* The next times of an office: which schedule, when by the clock of the office, and who does it. */
import OpenableLink from '../../legal/OpenableLink.vue';
import OpenableName from '../../OpenableName.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `[{ schedule, names, who, at }]` */
    next: { type: Array, required: true },
    zone: { type: String, required: true },
    /** Under a heading of the page itself: the list alone. */
    bare: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const word = (key) => t(`workforce.ops.tower.${key}`);
</script>

<template>
  <component :is="bare ? 'div' : WorkforceRegion" v-bind="bare ? {} : { title: word('next'), isEmpty: () => next.length === 0, empty: word('noNext') }">
    <template v-if="!bare" #actions><OpenableLink class="next__all" to="/workforce/schedules?show=coming">{{ word('allTimes') }}</OpenableLink></template>
    <ul class="next">
      <li v-for="one in next" :key="`${one.schedule} ${one.at}`">
        <span class="next__at">{{ isolateFigures(formatDateTime(one.at, locale, zone)) }}</span>
        <span class="next__what"><OpenableName :to="`/workforce/schedules/${one.schedule}`"><bdi>{{ saidIn(one.names, locale) }}</bdi></OpenableName> <small><bdi>{{ one.who ? inLocale(one.who, 'name', locale) : t('workforce.ops.coming.summary') }}</bdi></small></span>
      </li>
    </ul>
  </component>
</template>

<style scoped>
.next { margin: 0; padding: 0; list-style: none; }
.next li { display: grid; gap: 0 var(--space-4); padding: var(--space-2) 0; border-block-end: 1px solid var(--border); font-size: var(--type-1); line-height: var(--leading-read); }
.next li:last-child { border-block-end: 0; }
.next__at { color: var(--text-muted); }
.next__what { overflow-wrap: anywhere; }
.next small { font-size: var(--type-1); color: var(--text-muted); }
.next__all { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
@media (min-width: 640px) { .next li { grid-template-columns: 190px minmax(0, 1fr); } }
</style>
