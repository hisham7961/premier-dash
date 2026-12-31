<script setup>
/* Who looked or was told, day by day and the last first: the hour, what was asked, what was told of it, by whom and through whom. An item the reader may not read is counted and not named. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { clockInView, formatDate, formatNumber, formatTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { todayIn } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET knowledge/reads`, the last first. */
    reads: { type: Array, required: true },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.reads.${key}`, values);
const named = (row) => [...new Map(row.items.filter(({ about }) => about).map((one) => [one.id, one])).values()];
/** What came from a record is no item of the memory, and what stays closed is told by its number alone. */
const others = (row) => [['records', row.items.filter(({ kind }) => kind !== 'knowledge').length], ['closed', row.items.filter(({ kind, id }) => kind === 'knowledge' && id === null).length]]
    .filter(([, n]) => n > 0).map(([key, n]) => tn(`workforce.memory.reads.${key}`, n, { n: formatNumber(n, { locale: locale.value }) }));
const by = (row) => inOneLine([word(`purposes.${row.purpose}`), row.by.name ?? t('workforce.memory.item.nobody'), row.through && word('through', { name: asWritten(inLocale(row.through, 'name', locale.value)) })], locale.value);
const days = computed(() => [...Map.groupBy(props.reads, ({ at }) => todayIn(clockInView(), new Date(at)))].map(([day, rows]) => ({ day, rows })));
</script>

<template>
  <section v-for="{ day, rows } in days" :key="day" class="day" :aria-label="formatDate(day, locale)">
    <h3><bdi>{{ isolateFigures(formatDate(day, locale)) }}</bdi></h3>
    <ol>
      <li v-for="row in rows" :key="row.id">
        <time :datetime="row.at">{{ formatTime(row.at, locale) }}</time>
        <div>
          <p class="day__asked"><bdi v-if="row.about">{{ row.about }}</bdi><span v-else class="quiet">{{ word('noQuestion') }}</span></p>
          <p class="quiet"><bdi>{{ isolateFigures(by(row)) }}</bdi></p>
        </div>
        <ul class="day__told" :aria-label="word('items')">
          <li v-for="one in named(row)" :key="one.id"><OpenableName :to="`/workforce/memory/${one.id}`"><bdi>{{ one.about }}</bdi></OpenableName></li>
          <li v-for="line in others(row)" :key="line" class="quiet">{{ isolateFigures(line) }}</li>
          <li v-if="row.items.length === 0" class="quiet">{{ word('nothing') }}</li>
        </ul>
      </li>
    </ol>
  </section>
</template>

<style scoped>
.day { display: grid; grid-template-columns: minmax(0, 1fr); gap: 0 var(--space-6); padding: var(--space-4) var(--table-inset); }
.day + .day { border-block-start: 1px solid var(--line); }
.day h3 { margin: 0; padding-block: var(--space-3); font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); }
.day ol, .day ul { margin: 0; padding: 0; list-style: none; }
.day ol > li { display: grid; grid-template-columns: 3.4em minmax(0, 1fr); gap: var(--space-1) var(--space-4); padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.day time { font-size: var(--type-2); font-weight: var(--weight-figure); font-variant-numeric: tabular-nums; }
.day p { margin: 0; overflow-wrap: anywhere; }
.day .day__asked { font-size: var(--type-2); line-height: var(--leading-head); font-weight: var(--weight-name); }
.day ul { grid-column: 2; }
/* What was told of runs on in lines, one name after the other: a look at everything names many. */
.day__told { display: flex; flex-wrap: wrap; align-content: start; gap: 0 var(--space-5); }
.quiet { color: var(--text-3); }
@media (min-width: 1000px) { .day { grid-template-columns: minmax(140px, 1fr) minmax(0, 6fr); } .day ol > li { grid-template-columns: 3.4em minmax(0, 1fr) minmax(0, 2.4fr); } .day ul { grid-column: 3; } }
</style>
