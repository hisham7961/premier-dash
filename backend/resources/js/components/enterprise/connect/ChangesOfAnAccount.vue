<script setup>
/* What was done with an account, the last first: under the day it was done on, with the hour, and with who did it where that was not always the same person. */
import { computed } from 'vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatTime } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ /** `changes` of `GET accounts/{account}`. */ changes: { type: Array, required: true } });
const { t, locale } = useI18n();
const days = computed(() => {
    const all = new Map();
    props.changes.forEach((one, key) => {
        const day = formatDate(one.at, locale.value);
        all.set(day, [...all.get(day) ?? [], { ...one, key }]);
    });

    return [...all].map(([day, done]) => ({ day, done }));
});
/** One person did all of it: named once over the whole. */
const byOne = computed(() => { const all = new Set(props.changes.map(({ by }) => by ?? null)); return props.changes.length > 1 && all.size === 1 ? [...all][0] : null; });
</script>

<template>
  <div class="changes">
    <p v-if="byOne" class="by">{{ t('enterprise.center.account.allBy', { name: asWritten(byOne) }) }}</p>
    <section v-for="one in days" :key="one.day" class="day">
      <h3>{{ isolateFigures(one.day) }}</h3>
      <ol>
        <li v-for="it in one.done" :key="it.key"><time :datetime="it.at" class="num" :title="formatDateTime(it.at, locale)">{{ formatTime(it.at, locale) }}</time><span>{{ inLanguage(locale, it.label, it.label_ar) }}</span><bdi v-if="it.by && !byOne" class="who">{{ asWritten(it.by) }}</bdi></li>
      </ol>
    </section>
  </div>
</template>

<style scoped>
.changes { display: grid; gap: var(--space-5); }
.by { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.day { display: grid; grid-template-columns: minmax(0, 11rem) minmax(0, 1fr); gap: var(--space-2) var(--space-5); }
.day h3 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.day ol { margin: 0; padding: 0; list-style: none; border-inline-start: 2px solid var(--border-control); }
.day li { position: relative; display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); padding-block-end: var(--space-3); padding-inline-start: var(--space-5); font-size: var(--type-2); line-height: var(--leading-body); }
.day li:last-child { padding-block-end: 0; }
.day li::before { content: ''; position: absolute; inset-block-start: 7px; inset-inline-start: -7px; inline-size: 12px; block-size: 12px; background: var(--teal-hue); border: 2px solid var(--surface); border-radius: var(--corner-pill); }
.day time, .who { font-size: var(--type-1); line-height: inherit; color: var(--text-muted); }
@media (max-width: 760px) { .day { grid-template-columns: minmax(0, 1fr); } }
</style>
