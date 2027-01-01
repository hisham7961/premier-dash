<script setup>
/*
 * What asks for somebody, on the one block of lime: the first of it large, the others as lines under it, each a way to where it is
 * dealt with. Beyond the first few the rest unfold. Rows of a table say under their names what the table says of them, and how many
 * wait stands over the first. `ways` in its place: what would make the figures known, as acts.
 */
import { computed, inject, ref } from 'vue';
import BigFigure from './BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import NoteLine from '../../ui/NoteLine.vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import ToneMark from '../ToneMark.vue';
import { isolateFigures } from '../../figureText.js';
import { formatDate, formatDateTime, formatList, formatNumber } from '../../../lib/format.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { written } from '../../../lib/enterprise/figures.js';
import { runs } from '../../../lib/bilingual.js';
import { withoutCompany } from '../../../lib/enterprise/named.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import WhyMissing from '../WhyMissing.vue';

const FIRST = 3;
const props = defineProps({ block: { type: Object, required: true }, /** How many are named under the first: more beside a tall picture. */ most: { type: Number, default: FIRST }, /** What waits as a figure, as `useTiles` reads it. */ figure: { type: Object, default: null }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const opens = useOpenable();
const isAll = ref(false);
const whose = inject('enterprise.whose', null);
const words = (one) => isolateFigures(withoutCompany(sentenceOf(one, locale.value), whose?.value));

/** Rows are called by the column that tells them apart. */
const nameKey = computed(() => props.block.name ?? props.block.columns?.[0].key);
const nameOf = ({ cells }) => { const cell = cells[nameKey.value]; return words(cell?.said ?? cell) ?? t('enterprise.ground.unnamed'); };

/** What a cell says in a line under a name: a word by itself, a day and a figure with the name of their column. Nothing where nobody knows it. */
function cellOf(column, value, isNamed = false) {
    if (value === null || value === undefined) return null;
    if (column.type === 'words') return words(value) ?? String(value);
    if (column.type === 'state') return words(value.said);
    const said = column.type === 'day' ? formatDate(value, locale.value) : column.type === 'moment' ? formatDateTime(value, locale.value) : isAvailable(value) || isRange(value) ? written(value, { t, tn, locale: locale.value }) : null;

    return said === null || isNamed ? said : `${words(column.title)}: ${said}`;
}
const columnsBeside = computed(() => (props.block.kind === 'rows' ? props.block.columns.filter(({ key }) => key !== nameKey.value) : []));
/** What every row here says alike is said once at the foot. */
const alike = computed(() => (props.block.rows?.length > 1 ? columnsBeside.value.filter((column) => { const said = props.block.rows.map(({ cells }) => cellOf(column, cells[column.key])); return said[0] !== null && said.every((one) => one === said[0]); }) : []));
/** With the whole table told here all of its words stand under the name; where the table follows, those the view asks for. */
const under = ({ cells }) => {
    const told = columnsBeside.value.filter((column) => (props.block.isWhole ? !alike.value.includes(column) : props.block.beside?.includes(column.key)));

    return told.map((column) => cellOf(column, cells[column.key])).filter(Boolean);
};
/** One matter told whole has the room to be read as what it is: each of its words under the name of its column. */
const facts = computed(() => (props.block.kind === 'rows' && props.block.isWhole && props.block.rows.length === 1
    ? columnsBeside.value.map((column) => ({ key: column.key, name: words(column.title), said: cellOf(column, props.block.rows[0].cells[column.key], true) })).filter(({ said }) => said !== null)
    : []));
const foot = computed(() => [
    ...(props.block.isWhole ? alike.value.map((column) => { const said = cellOf(column, props.block.rows[0].cells[column.key]); return ['words', 'state'].includes(column.type) ? `${words(column.title)}: ${said}` : said; }) : []),
    ...(props.block.isWhole ? [columnsBeside.value.filter(({ key, type }) => type === 'figure' && props.block.rows.every(({ cells }) => cells[key] && !isAvailable(cells[key]) && !isRange(cells[key])))].filter(({ length }) => length > 0).map((none) => t('enterprise.ground.notKnownOf', { names: formatList(none.map(({ title }) => words(title)), locale.value) })) : []),
    ...(props.block.says && (props.block.kind !== 'rows' || props.block.isWhole) ? [words(props.block.says)] : []),
].map((one, at, every) => (at < every.length - 1 && !/[.!?؟]$/.test(one) ? `${one}.` : one)));
/** A table that is told whole here does not follow under it: why a figure of it is missing, and what an estimate rests on, is said here. */
const figures = computed(() => (props.block.kind === 'rows' && props.block.isWhole ? columnsBeside.value.filter(({ type }) => type === 'figure').flatMap(({ key }) => props.block.rows.map((row) => ({ label: nameOf(row), metric: row.cells[key] }))).filter(({ metric }) => metric) : []));
/** A sentence that came to its end needs no comma after it. */
const inOne = (said) => said.reduce((line, one) => (line === '' ? one : `${line}${/[.!?؟]$/.test(line) ? ' ' : t('enterprise.ground.apart')}${one}`), '');
const all = computed(() => (props.block.kind === 'rows' ? props.block.rows.map((row) => ({ said: nameOf(row), more: inOne(under(row)), link: row.link, tone: null })) : props.block.kind === 'leads'
    ? props.block.leads.filter(({ link }) => opens(link)).map(({ title, says, link }) => ({ said: words(title), more: words(says), link }))
    : props.block.sentences.map(({ said, link, tone }) => ({ said: words(said), link, tone }))));
const first = computed(() => all.value[0] ?? null);
const others = computed(() => all.value.slice(1, isAll.value ? undefined : 1 + props.most));
const hidden = computed(() => all.value.length - 1 - props.most);
/** Up to four that are said shortly have the room to be read from afar: they are as large as what is decided on. */
const areFew = computed(() => all.value.length > 1 && all.value.length <= 4 && facts.value.length === 0 && all.value.every(({ said }) => said.length <= 180));
</script>

<template>
  <Tile :class="{ 'needs-of--one': figure && others.length === 0 && facts.length === 0, 'needs-of--whole': block.kind === 'rows' && block.isWhole, 'needs-of--few': areFew }" :title="figure?.label ?? words(block.title)" rank="signal" :wide="12" :to="first?.link" :grips="grips">
    <p v-if="figure" class="needs-of__figure big"><BigFigure :metric="figure.value" /></p>
    <p v-if="figure?.before || figure?.moved" class="needs-of__more"><ChangeBadge v-if="figure.moved" :percent="figure.change" :said="figure.moved" :favourable="figure.welcome" :unjudged="figure.welcome === null" />{{ ' ' }}<span v-if="figure.before" class="figures">{{ figure.before }}</span></p>
    <p v-if="figure?.note" class="needs-of__more">{{ isolateFigures(figure.note) }}</p>
    <template v-if="first">
      <p class="needs-of__first" :class="{ 'needs-of__first--long': first.said.length > 90 }"><ToneMark v-if="first.tone" :tone="first.tone" class="needs-of__tone" /><OpenableName :to="first.link"><bdi :dir="runs(first.said, locale)">{{ first.said }}</bdi></OpenableName></p>
      <dl v-if="facts.length > 0" class="needs-of__facts"><div v-for="one in facts" :key="one.key" :class="{ 'is-long': one.said.length > 24 }"><dt>{{ one.name }}</dt><dd>{{ one.said }}</dd></div></dl>
      <p v-else-if="first.more" class="needs-of__more">{{ first.more }}</p>
      <ul v-if="others.length > 0" class="needs-of__others">
        <li v-for="(one, at) in others" :key="at"><ToneMark v-if="one.tone" :tone="one.tone" class="needs-of__tone" /><OpenableName :to="one.link"><bdi :dir="runs(one.said, locale)">{{ one.said }}</bdi></OpenableName><span v-if="one.more" class="needs-of__under">{{ one.more }}</span></li>
      </ul>
      <button v-if="hidden > 0" type="button" class="needs-of__all" :aria-expanded="isAll ? 'true' : 'false'" @click="isAll = !isAll">{{ isAll ? t('app.less') : tn('enterprise.ground.others', hidden, { n: formatNumber(hidden, { locale }) }) }}</button>
    </template>
    <p v-else class="needs-of__more">{{ t('enterprise.ground.noLeads') }}</p>
    <NoteLine v-if="foot.length > 0" class="needs-of__says" :notes="foot" />
    <WhyMissing :figures="figures" />
  </Tile>
</template>

<style scoped>
/* On a coloured block the mark is told by its shape and its word, in the ink of the block. */
.needs-of__tone { margin-inline-end: var(--space-1); color: inherit; vertical-align: middle; }
.needs-of__figure { margin: 0 0 var(--space-3); font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.needs-of--one .needs-of__first { margin-block-start: auto; }
.needs-of__figure + .needs-of__more { margin-block: calc(-1 * var(--space-1)) var(--space-4); }
.needs-of__under { display: block; font-size: var(--type-0); }
.needs-of__first { margin: 0; font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.needs-of__first--long { font-size: var(--type-2); line-height: var(--leading-body); }
.needs-of__first :deep(a), .needs-of__others :deep(a) { color: inherit; text-decoration: none; }
.needs-of__first :deep(a:hover), .needs-of__others :deep(a:hover) { text-decoration: underline; }
.needs-of__facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-4); margin: var(--space-4) 0 0; }
.needs-of__facts .is-long { grid-column: 1 / -1; }
.needs-of__facts dt { font-size: var(--type-0); }
.needs-of__facts dd { margin: var(--space-1) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
/* A list that is told nowhere else is as large as what is read, and fills its piece. */
.needs-of--whole .needs-of__others { gap: var(--space-4); font-size: var(--type-2); }
@media (max-width: 640px) { .needs-of--whole .needs-of__others { grid-auto-rows: auto; } }
.needs-of__others li { padding-block-start: var(--space-4); font-weight: var(--weight-name); }
.needs-of--whole .needs-of__under { margin-block-start: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-text); }
.needs-of__more { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
/* Few of them beside a tall drawing: larger, and each on a line of its own with its share of the height, down to the foot of the piece. */
@media (min-width: 1080px) {
    .needs-of--few .needs-of__first:not(.needs-of__first--long) { font-size: var(--type-4); }
    .needs-of--few .needs-of__first--long { font-size: var(--type-3); line-height: var(--leading-head); }
    .needs-of--few .needs-of__more, .needs-of--few .needs-of__under { font-size: var(--type-2); }
    .needs-of--few .needs-of__others { grid-auto-rows: minmax(min-content, 1fr); gap: 0; margin-block-start: var(--space-6); font-size: var(--type-3); line-height: var(--leading-head); }
    .needs-of--few .needs-of__others li { align-self: stretch; padding-block: var(--space-4); font-weight: var(--weight-name); border-block-start: 1px solid color-mix(in srgb, currentColor 26%, transparent); }
    .needs-of--few .needs-of__under { font-weight: var(--weight-text); }
}
/* Beside a tall drawing its rows part the height among them, each at the foot of its share: so the first is as far from the second as that from the third. */
.needs-of__others { flex: 1 1 auto; grid-auto-rows: minmax(min-content, 72px); display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.needs-of__others li { align-self: end; padding-block-start: var(--space-2); overflow-wrap: anywhere; }
.needs-of__all { align-self: flex-start; min-block-size: 36px; margin-block-start: var(--space-1); padding: 0; border: 0; background: none; color: inherit; font: inherit; font-size: var(--type-1); font-weight: var(--weight-name); text-decoration: underline; text-underline-offset: 0.3em; cursor: pointer; }
.needs-of__says { margin: auto 0 0; padding-block-start: var(--space-3); color: inherit; font-size: var(--type-0); line-height: var(--leading-body); }
.needs-of__says :deep(button) { color: inherit; text-decoration-color: currentColor; }
</style>
