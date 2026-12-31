<script setup>
/*
 * Who looked or was told, day by day and the last first: the hour, what was asked (or what it was for, where nothing was asked), what was told of it, by whom and through whom.
 * The same reader who looks at the same things again right after is one row with how often and since when. An item the reader may not read is counted and not named.
 */
import { computed, ref } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { asWritten, inLocale, inOneLine } from '../../../lib/bilingual.js';
import { clockInView, formatDate, formatNumber, formatTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { todayIn } from '../../../lib/workforce/ops.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Lines of `GET knowledge/reads`, the last first. */
    reads: { type: Array, required: true },
    /** The one the log is narrowed to is named first. */
    of: { type: Number, default: null },
});
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.reads.${key}`, values);
const named = (row) => [...new Map(row.items.filter(({ kind, id }) => kind === 'knowledge' && id !== null).map((one) => [one.id, { ...one, about: one.about ?? t('workforce.memory.list.removed') }])).values()].sort((one, other) => (other.id === props.of) - (one.id === props.of));
/** What came from a record is no item of the memory, and what stays closed is told by its number alone. */
const others = (row) => [['records', row.items.filter(({ kind }) => kind !== 'knowledge').length], ['closed', row.items.filter(({ kind, id }) => kind === 'knowledge' && id === null).length]]
    .filter(([, n]) => n > 0).map(([key, n]) => tn(`workforce.memory.reads.${key}`, n, { n: formatNumber(n, { locale: locale.value }) }));
/** In a hand a look at everything names the first few, and the others behind how many they are. */
const FIRST = 3;
const whole = ref(new Set());
const restOf = (row) => (whole.value.has(row.id) || named(row).length <= FIRST + 1 ? 0 : named(row).length - FIRST);
const by = ({ row, times, since }) => inOneLine([row.about && word(`purposes.${row.purpose}`), row.by.name ?? t('workforce.memory.item.nobody'), row.through && word('through', { name: asWritten(inLocale(row.through, 'name', locale.value)) }), times > 1 && tn(`workforce.memory.reads.${formatTime(since, locale.value) === formatTime(row.at, locale.value) ? 'often' : 'again'}`, times, { n: formatNumber(times, { locale: locale.value }), at: formatTime(since, locale.value) })], locale.value);
/** What two rows have to share to be one look that went on. */
const looks = (row) => JSON.stringify([row.purpose, row.about, row.by.name, row.through, row.items.map(({ kind, id }) => [kind, id])]);
const joined = (rows) => rows.reduce((all, row) => {
    const last = all.at(-1);
    if (last && looks(last.row) === looks(row)) { last.times += 1; last.since = row.at; } else all.push({ row, times: 1, since: row.at });
    return all;
}, []);
const days = computed(() => [...Map.groupBy(props.reads, ({ at }) => todayIn(clockInView(), new Date(at)))].map(([day, rows]) => ({ day, rows: joined(rows) })));
</script>

<template>
  <section v-for="{ day, rows } in days" :key="day" class="day" :aria-label="formatDate(day, locale)">
    <h3><bdi>{{ isolateFigures(formatDate(day, locale)) }}</bdi></h3>
    <ol>
      <li v-for="{ row, times, since } in rows" :key="row.id">
        <time :datetime="row.at">{{ formatTime(row.at, locale) }}</time>
        <div>
          <p class="day__asked"><bdi v-if="row.about">{{ row.about }}</bdi><template v-else>{{ word(`purposes.${row.purpose}`) }}</template></p>
          <p class="quiet">{{ isolateFigures(by({ row, times, since })) }}</p>
        </div>
        <ul class="day__told" :aria-label="word('items')">
          <li v-for="(one, n) in named(row)" :key="one.id" :class="{ 'is-rest': restOf(row) > 0 && n >= FIRST }"><OpenableName :to="`/workforce/memory/${one.id}`"><bdi>{{ one.about }}</bdi></OpenableName></li>
          <li v-if="restOf(row) > 0" class="day__more"><button type="button" @click="whole.add(row.id)">{{ isolateFigures(tn('workforce.memory.reads.more', restOf(row), { n: formatNumber(restOf(row), { locale }) })) }}</button></li>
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
.day__more { display: none; }
.day__more button { min-block-size: 44px; padding: 0; font: inherit; font-weight: var(--weight-word); color: var(--text-2); text-decoration: underline; text-underline-offset: 0.3em; background: none; border: 0; cursor: pointer; }
.quiet { color: var(--text-3); }
@media (max-width: 640px) {
    .day__told > .is-rest { display: none; }
    .day__more { display: block; }
    .day__told > li:not(.day__more, .quiet) { padding-block: var(--space-1); inline-size: 100%; }
}
@media (min-width: 1000px) { .day { grid-template-columns: minmax(140px, 1fr) minmax(0, 6fr); } .day ol > li { grid-template-columns: 3.4em minmax(0, 1fr) minmax(0, 2.4fr); } .day ul { grid-column: 3; } }
</style>
