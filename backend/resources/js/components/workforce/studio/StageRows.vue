<script setup>
/* Those who wait at one stage: who, since when, what is in the way of the next one, and whether it is the reader's to settle. */
import OpenableLink from '../../legal/OpenableLink.vue';
import FirstFew from '../../FirstFew.vue';
import WhoLine from '../shared/WhoLine.vue';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { whoIs } from '../../../lib/workforce/studio.js';

/** `employees` of a stage of `GET studio`. */
defineProps({ rows: { type: Array, required: true } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.studio.stage.${key}`, values);

/** Nothing is said of what comes next where the server did not look at it. */
function says({ next }) {
    if (!next) return null;
    if (next.in_the_way.length > 1) return tn('workforce.studio.stage.lacks', next.in_the_way.length, { first: saidIn(next.in_the_way[0], locale.value) });
    if (next.in_the_way.length === 1) return saidIn(next.in_the_way[0], locale.value);

    return next.you_may ? word(`yours.${next.to}`) : word('others', { rights: formatList(next.takes.map((one) => inLocale(one, 'name', locale.value)), locale.value) });
}
const isYours = ({ next }) => Boolean(next?.you_may) && next.in_the_way.length === 0;
</script>

<template>
  <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="8">
    <ul class="stage">
      <li v-for="one in shown" :key="one.employee.id">
        <WhoLine :who="{ ...whoIs(one.employee), to: null }" :size="40" />
        <p class="stage__says" :class="{ 'stage__says--yours': isYours(one) }">
          <span v-if="says(one)">{{ isolateFigures(says(one)) }}</span>
          <small>{{ isolateFigures([one.is_new ? null : word('later', { n: one.version.number }), one.since ? word('since', { when: formatDate(one.since, locale) }) : null].filter(Boolean).join(locale === 'ar' ? '، ' : ', ')) }}</small>
        </p>
        <OpenableLink class="stage__open" :to="`/workforce/studio/versions/${one.version.id}`" :aria-label="`${word('open')}: ${inLocale(one.employee, 'name', locale)}`">{{ word(one.version.may.includes('write') ? 'goOn' : 'open') }}</OpenableLink>
      </li>
    </ul>
  </FirstFew>
</template>

<style scoped>
.stage { list-style: none; margin: 0; padding: 0; }
.stage li { display: grid; grid-template-columns: minmax(220px, 5fr) minmax(0, 7fr) auto; gap: var(--space-2) var(--space-5); align-items: center; padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.stage li:last-child { border-block-end: 0; }
.stage__says { margin: 0; display: grid; line-height: var(--leading-body); }
.stage__says--yours > span { font-weight: 500; }
.stage__says small { font-size: var(--type-0); color: var(--text-muted); }
.stage__open { display: inline-flex; align-items: center; min-height: 40px; color: var(--brand-ink); font-weight: 500; }
@media (max-width: 760px) { .stage li { grid-template-columns: minmax(0, 1fr); gap: var(--space-1); } .stage__says { padding-inline-start: var(--space-7); } .stage__open { padding-inline-start: var(--space-7); } }
</style>
