<script setup>
/*
 * Things on two axes: how one measure stands against another, for each of them.
 *
 * Every point carries a number, and the list under the picture says whose it is with both of its values.
 * The list is there for everybody and is what a screen reader reads. Something with only one of its two
 * values is in the list and not in the picture: a nought would put it in a corner nobody measured.
 *
 * Groups differ by shape as well as by colour. More than three cannot be told apart in one picture.
 */
import { computed } from 'vue';
import DataTable from '../DataTable.vue';
import Points from '../charts/Points.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { valueOf } from '../../lib/strategy/words.js';

/** The most a reader can tell apart in one picture, on the phone as well. The list has all of them. */
const MOST = 24;

const props = defineProps({
    /** `[{ key, name, across, up, group?, to? }]`. A value is a decimal, or null where it is not known. */
    points: { type: Array, required: true },
    /** `{ label, kind?: 'percent'|'number', min?, max?, line? }`. `line` is drawn across the picture and named by `lineLabel`.
     *  `write` puts a value into the words of its own unit, where a plain number would not say it. */
    across: { type: Object, required: true },
    up: { type: Object, required: true },
    /** `[{ key, label }]`, three at the most, in a lasting order: a filter that leaves one out changes no colour. */
    groups: { type: Array, default: () => [] },
    /** What a third figure of each is called, `extra` in a point and written already. It stands in the list and not in the picture. */
    extra: { type: String, default: null },
    /** What the picture shows, for whoever cannot see it. */
    label: { type: String, default: null },
    height: { type: Number, default: 340 },
    /** The names stand on the picture and no numbers do: for the few that have the room. */
    named: { type: Boolean, default: false },
});

const { t, tn, locale } = useI18n();

const word = (key, values) => t(`strategy.parts.chart.${key}`, values);
const isKnown = (value) => value !== null && value !== undefined && value !== '' && Number.isFinite(Number(value));
const rows = computed(() => {
    const placed = props.points.filter((one) => isKnown(one.across) && isKnown(one.up));
    const without = props.points.filter((one) => !placed.includes(one));

    return [...placed, ...without].map((one, index) => ({
        ...one,
        id: one.key,
        isPlaced: index < placed.length,
        // One that is only in the list has no number, because nothing in the picture carries it.
        number: !props.named && index < Math.min(placed.length, MOST) ? index + 1 : null,
        isDrawn: index < Math.min(placed.length, MOST),
        groupName: props.groups.find(({ key }) => key === one.group)?.label ?? null,
    }));
});
const drawn = computed(() => rows.value.filter(({ isDrawn }) => isDrawn));
const counts = computed(() => ({ placed: rows.value.filter(({ isPlaced }) => isPlaced).length, without: rows.value.filter(({ isPlaced }) => !isPlaced).length }));
const says = computed(() => props.label ?? word('scatterSays', { count: props.points.length, across: props.across.label, up: props.up.label }));
const written = (value, axis) => (axis.write && isKnown(value) ? axis.write(value) : valueOf(value, axis.kind ?? 'number', locale.value));
/** On an axis there is no room for the unit, which its name says. */
const ticked = (value, axis) => valueOf(value, axis.kind ?? 'number', locale.value);

const columns = computed(() => [
    { key: 'name', label: word('name'), primary: true },
    ...(props.groups.length > 1 ? [{ key: 'groupName', label: word('group') }] : []),
    { key: 'across', label: props.across.label, numeric: true },
    { key: 'up', label: props.up.label, numeric: true },
    ...(props.extra ? [{ key: 'extra', label: props.extra, numeric: true, sentence: true }] : []),
]);

/** The two measures as the picture takes them. On an axis there is no room for the unit, which its name says. */
/** A share begins at nought, unless one of them has fallen below it. */
const startOf = (axis, side) => axis.min ?? (axis.kind === 'percent' && !props.points.some((one) => Number(one[side]) < 0) ? 0 : undefined);
const axisOf = (axis, side) => ({ name: axis.label, kind: axis.kind, low: startOf(axis, side), high: axis.max, line: axis.line, lineName: axis.lineLabel, write: (value) => written(value, axis) ?? word('notKnown'), tick: (value) => ticked(String(value), axis) });
</script>

<template>
  <div class="scatter">
    <Points v-if="drawn.length > 0" :items="drawn" :across="axisOf(across, 'across')" :up="axisOf(up, 'up')" :groups="groups.map(({ key, label: name }) => ({ key, name }))" :label="says" :height="height" bare />
    <p v-else class="scatter__note">{{ word('nothing') }}</p>
    <p v-if="counts.placed > drawn.length" class="scatter__note">{{ isolateFigures(word('drawn', { n: drawn.length })) }}</p>
    <p v-if="counts.without > 0 && drawn.length > 0" class="scatter__note">{{ isolateFigures(tn('strategy.parts.chart.unplaced', counts.without)) }}</p>
    <DataTable :columns="columns" :rows="rows" :most="6" :row-to="(row) => row.to ?? null">
      <template #cell-name="{ row }"><bdi v-if="named">{{ row.name }}</bdi><span v-else class="scatter__name"><span class="scatter__number num">{{ row.number ?? '' }}</span>{{ ' ' }}<bdi>{{ row.name }}</bdi></span></template>
      <template #cell-across="{ row }">{{ written(row.across, across) ?? word('notKnown') }}</template>
      <template #cell-up="{ row }">{{ written(row.up, up) ?? word('notKnown') }}</template>
    </DataTable>
  </div>
</template>

<style scoped>
.scatter { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.scatter__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
/* The number of the mark hangs before the name, on every line of it; one that is not drawn keeps the place empty. */
.scatter__name { display: inline-grid; grid-template-columns: 1.5em minmax(0, 1fr); gap: var(--space-2); align-items: baseline; }
/* A name of the other script begins at the edge every other name begins at. */
.scatter__name bdi { text-align: -webkit-match-parent; text-align: match-parent; }
.scatter__number { font-weight: var(--weight-name); color: var(--text-3); }
</style>
