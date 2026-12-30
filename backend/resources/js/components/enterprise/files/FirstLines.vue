<script setup>
/*
 * The lines of a file by themselves: those that are left out, a reason each with the numbers of its lines, and the first ones as
 * they will be taken in. A column that says the same on every line, or nothing on any, is no column: it is said once over them.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { byReason, columnsOf, isFigure, readable } from '../../../lib/enterprise/files.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    file: { type: Object, required: true },
    /** What the columns mean can be said another way from here. */
    explains: Boolean,
});
const emit = defineEmits(['explain']);
const { t, locale } = useI18n();
const word = (key, more) => t(`enterprise.files.file.${key}`, more);
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);
const number = (value) => formatNumber(value, { locale: locale.value });

const reasons = computed(() => byReason(props.file.seen?.lines ?? []));
const found = computed(() => columnsOf(props.file.sample));
const columns = computed(() => [{ key: 'line', label: word('line') }, ...found.value.differ.map((column, place) => ({ ...column, label: named(column), primary: place === 0, align: isFigure(column) ? 'end' : undefined }))]);
const rows = computed(() => props.file.sample.rows.map(({ line, values }) => ({ id: line, line, ...values })));
const once = computed(() => [
    ...found.value.alike.map((column) => ({ key: column.key, label: named(column), value: readable(props.file.sample.rows[0].values[column.key], column, locale.value, t) })),
    { key: 'blank', label: word('blank'), value: inOneLine(found.value.blank.map(named), locale.value) },
].filter(({ value }) => value));
</script>

<template>
  <Tile v-if="reasons.length > 0" class="lines" :title="word('refused')" :period="file.seen.refused > file.seen.lines.length ? word('refusedMore', { n: number(file.seen.lines.length), all: number(file.seen.refused) }) : null" :wide="12">
    <ul class="left">
      <li v-for="one in reasons" :key="one.key">
        <h3><template v-if="one.field">{{ named(one.field) }}: </template>{{ isolateFigures(inLanguage(locale, one.text, one.text_ar)) }}</h3>
        <p>{{ word('line') }} <bdi v-for="line in one.lines" :key="line">{{ number(line) }}</bdi></p>
      </li>
    </ul>
  </Tile>
  <Tile v-if="file.sample !== null && file.sample.rows.length > 0" class="lines" :title="word('sample')" :wide="12">
    <template v-if="explains" #acts><UiButton size="sm" @click="emit('explain')">{{ t('enterprise.files.shape.title') }}</UiButton></template>
    <div v-if="found.alike.length + found.blank.length > 0" class="once" role="group" :aria-label="t('enterprise.files.shape.always')">
      <p v-if="found.alike.length > 0">{{ t('enterprise.files.shape.always') }}</p>
      <dl><div v-for="one in once" :key="one.key"><dt>{{ one.label }}</dt><dd><bdi>{{ one.value }}</bdi></dd></div></dl>
    </div>
    <DataTable :columns="columns" :rows="rows">
      <template v-for="column in found.differ" :key="column.key" #[`cell-${column.key}`]="{ row }"><bdi :dir="isFigure(column) ? 'ltr' : undefined" class="value">{{ readable(row[column.key], column, locale, t) }}</bdi></template>
    </DataTable>
    <p class="hidden">{{ word('sampleHidden') }}</p>
  </Tile>
</template>

<style scoped>
.left { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr)); gap: var(--space-5) var(--space-6); margin: 0; padding: 0; list-style: none; }
.left h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.left p { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); margin: 0; font-size: var(--type-1); color: var(--text-2); }
.left bdi { min-inline-size: 32px; padding: var(--space-1) var(--space-2); border: 1.5px dashed var(--coral-hue); border-radius: var(--corner-pill); color: var(--text); font-variant-numeric: tabular-nums; text-align: center; }
.once { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-2) var(--space-6); margin-block-end: var(--space-4); font-size: var(--type-1); }
.once p { margin: 0; font-weight: var(--weight-name); }
.once dl { display: flex; flex-wrap: wrap; gap: var(--space-2) var(--space-6); margin: 0; }
.once dl div { display: flex; gap: var(--space-2); }
.once dt { color: var(--text-2); }
.once dd { margin: 0; font-weight: var(--weight-name); }
.value { font-variant-numeric: tabular-nums; }
.hidden { margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-3); }
</style>
