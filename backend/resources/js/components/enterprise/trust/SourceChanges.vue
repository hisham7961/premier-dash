<script setup>
/*
 * What changed, gathered by the source that told it: a line for each source with how many and since when, and behind it every day with what was told
 * and what is usual. The figures that rest on a kind of data are named once for the source, and not on each of its days, and what nearly
 * every change of a source was is said once under them (`lib/sameForAll.js`).
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FigureText from '../../ui/FigureText.vue';
import NoteLine from '../../ui/NoteLine.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import UiButton from '../../UiButton.vue';
import { againstUsual } from '../../../lib/enterprise/trust.js';
import { calledBy, inOneLine } from '../../../lib/bilingual.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { named } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As `bySource` gives them. */
    groups: { type: Array, required: true },
    mayDecide: Boolean,
    /** What to do about it where it is the same for all of them, and so stands beside the first. */
    mend: { type: String, default: null },
});
const open = defineModel('open', { type: String, default: null });
defineEmits(['look']);
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.trust.${key}`, values);
const say = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const datasets = ({ lanes }) => [...new Map(lanes.map(({ dataset }) => [dataset.text, dataset])).values()];
const saysOf = (group) => inOneLine([datasets(group).map(say).join(locale.value === 'ar' ? '، ' : ', '), tn('enterprise.trust.changes', group.drifts.length), word('sinceDay', { day: day(group.drifts.map((one) => one.day).sort()[0]) })], locale.value);
/** What rests on each kind of data of a source, once: every change of one kind names the same figures. */
const restOn = (group) => datasets(group).map((dataset) => {
    const names = [...new Map(group.drifts.filter((one) => one.dataset_title.text === dataset.text).flatMap(({ touches }) => touches).map((one) => [one.en, one[locale.value] ?? one.en])).values()];

    return { key: dataset.text, dataset: say(dataset), names, says: names.length === 0 ? word('noFigure') : formatList(names, locale.value) };
});
const rowsOf = (group) => group.drifts.map((one) => ({ ...one, read: againstUsual(one), what: datasets(group).length > 1 ? inOneLine([say(one.dataset_title), say(one.kind_title)], locale.value) : say(one.kind_title) }));
const hasAny = (group, asks) => group.drifts.some(asks);
/** Something that is of this change alone, and so stands in its row. */
const tellsMore = (row) => !row.read || (row.may_look && props.mend === null) || Boolean(row.why || row.looked_by) || !row.may_look;
/** The rows of a source with their columns. What every change was leaves the table, what nearly every one was stays unsaid in its cell; a line under the table says both. */
function tableOf(group) {
    const rows = rowsOf(group);
    const grid = sameForAll([{ key: 'day', label: word('day'), primary: true }, { key: 'what', label: word('what') }, { key: 'found' }, { key: 'usual' }, { key: 'act' }], rows, {
        of: (row, key) => (key === 'what' ? row.what : null),
        said: ({ label }, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label, value }),
    });
    const isSaid = (row) => grid.forAll.length > 0 && (grid.usual.what === undefined || isUsual(row.what, grid.usual.what));
    const hasWhat = rows.some((row) => !isSaid(row) || tellsMore(row));

    return {
        rows: rows.map((row) => ({ ...row, isSaid: isSaid(row) })),
        forAll: grid.forAll.map((one) => isolateFigures(one)),
        columns: [
            { key: 'day', label: word('day'), primary: true },
            ...(hasWhat ? [{ key: 'what', label: word('what'), nothing: (row) => row.isSaid && !tellsMore(row) }] : []),
            ...(hasAny(group, (one) => againstUsual(one) !== null) ? [{ key: 'found', label: word('toldThen'), numeric: true }, { key: 'usual', label: word('usual'), numeric: true }] : []),
            ...(props.mayDecide && hasAny(group, (one) => one.may_look) ? [{ key: 'act', label: '', align: 'end' }] : []),
        ],
    };
}
const table = computed(() => { const group = props.groups.find(({ source }) => source === open.value); return group ? tableOf(group) : null; });
</script>

<template>
  <div class="changes">
    <FoldedPart v-for="group in groups" :key="group.source" :label="named(group.source)" :says="saysOf(group)" :open="open === group.source" @toggle="(event) => { if (event.target.open) open = group.source; else if (open === group.source) open = null; }">
      <template v-if="open === group.source">
        <DataTable :columns="table.columns" :rows="table.rows">
          <template #cell-day="{ row }"><span class="num">{{ day(row.day) }}</span></template>
          <template #cell-what="{ row }">
            <span class="what">
              <span :class="{ 'sr-only': row.isSaid }">{{ row.what }}</span>
              <span v-if="!row.read">{{ isolateFigures(say(row.says)) }}</span>
              <span v-if="row.may_look && mend === null">{{ say(row.mend) }}</span>
              <span v-if="row.why" class="what__why"><bdi><q>{{ row.why }}</q></bdi></span>
              <span v-if="row.looked_by">{{ isolateFigures(word('lookedBy', { name: named(row.looked_by), day: day(row.looked_at) })) }}</span>
              <span v-if="!row.may_look && !row.why">{{ say(row.state_title) }}</span>
            </span>
          </template>
          <template #cell-found="{ row }"><strong v-if="row.read"><FigureText :value="row.read.found" :currency="row.read.currency" :kind="row.read.currency ? 'money' : 'count'" /></strong></template>
          <template #cell-usual="{ row }"><FigureText v-if="row.read" :value="row.read.usual" :currency="row.read.currency" :kind="row.read.currency ? 'money' : 'count'" /></template>
          <template #cell-act="{ row }"><UiButton v-if="row.may_look" size="sm" variant="ghost" :aria-label="calledBy(word('lookedAt'), inOneLine([row.what, day(row.day)], locale))" @click="$emit('look', row)">{{ word('lookedAt') }}</UiButton></template>
        </DataTable>
        <NoteLine v-if="table.forAll.length > 0" class="changes__once" :notes="table.forAll" />
        <dl class="rest">
          <div v-for="one in restOn(group)" :key="one.key"><dt>{{ isolateFigures(one.names.length > 0 ? `${word('touches')} (${formatNumber(one.names.length, { locale })})` : word('touches')) }}<template v-if="datasets(group).length > 1">, {{ one.dataset }}</template></dt><dd>{{ one.says }}</dd></div>
        </dl>
      </template>
    </FoldedPart>
  </div>
</template>

<style scoped>
.changes { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.what { display: grid; gap: var(--space-1); min-width: 0; line-height: var(--leading-body); }
.what > :not(:first-child) { font-size: var(--type-1); color: var(--text-2); font-weight: var(--weight-text); }
.what__why { overflow-wrap: anywhere; }
/* The space of the table and of the figures under it, once. */
.changes__once { margin-block-start: var(--space-3); }
.rest { display: grid; gap: var(--space-3); margin: var(--space-4) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.rest dt { font-weight: var(--weight-name); }
.rest dd { margin: 0; max-inline-size: 90ch; color: var(--text-2); }
</style>
