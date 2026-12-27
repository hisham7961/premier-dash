<script setup>
/* What happened, by the day it happened on and the clock its reader lives by, the latest first as the server sends it. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import ToneMark from '../ToneMark.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ block: { type: Object, required: true } });
const { locale } = useI18n();
const said = (one) => sentenceOf(one, locale.value);
/** Of some things only the day is known. No hour is told of them. */
const isMoment = (at) => at.length > 10;
const entries = computed(() => props.block.entries.map((entry, at) => ({ ...entry, id: `${entry.at} ${at}`, day: formatDate(entry.at, locale.value), time: isMoment(entry.at) ? formatTime(entry.at, locale.value) : null })));
/** The day is written once, above the first thing that happened on it. */
const isFirst = (rows, at) => at === 0 || rows[at - 1].day !== rows[at].day;
</script>

<template>
  <div class="happened">
    <FirstFew v-slot="{ rows }" :rows="entries" :most="8">
      <ol class="happened__all">
        <li v-for="(entry, at) in rows" :key="entry.id" class="entry">
          <p v-if="isFirst(rows, at)" class="entry__day figures">{{ entry.day }}</p>
          <span v-if="entry.time" class="entry__time num">{{ entry.time }}</span>
          <div class="entry__what">
            <p class="entry__title"><ToneMark :tone="entry.tone" />{{ ' ' }}<OpenableName :to="entry.link">{{ isolateFigures(said(entry.title)) }}</OpenableName></p>
            <p v-if="entry.says || entry.source" class="entry__says">{{ isolateFigures(said(entry.says)) }}<span v-if="entry.source" class="entry__source">{{ isolateFigures(said(entry.source)) }}</span></p>
          </div>
        </li>
      </ol>
    </FirstFew>
  </div>
</template>

<style scoped>
.happened { container-type: inline-size; padding: var(--space-4) var(--space-4); background: var(--surface); border-radius: var(--radius-lg); }
.happened__all { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.entry { display: grid; grid-template-columns: 4.5rem minmax(0, 1fr); gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.entry__day { grid-column: 1 / -1; margin: var(--space-1) 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text); }
.entry__time { justify-self: start; color: var(--text-muted); font-size: var(--type-1); line-height: var(--leading-body); text-align: start; }
.entry__title { display: flex; align-items: flex-start; gap: var(--space-2); margin: 0; color: var(--text); }
.entry__title > :last-child { min-width: 0; overflow-wrap: anywhere; }
.entry__what { grid-column: 2; min-width: 0; }
.entry__says { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); margin: var(--space-1) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.entry__source { font-weight: 500; }
@container (max-width: 18rem) {
    .entry { grid-template-columns: minmax(0, 1fr); }
    .entry__what { grid-column: 1; }
}
</style>
