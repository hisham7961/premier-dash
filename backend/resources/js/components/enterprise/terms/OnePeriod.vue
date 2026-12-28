<script setup>
/* What a term came to in some days: what counted, what follows, what was credited, and every order it rests on or leaves out. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import { figure } from '../../../lib/enterprise/agreed.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ period: { type: Object, required: true }, say: { type: Function, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.terms.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const number = (value) => figure(value, locale.value);
const figures = computed(() => [
    ['worked_out', word('workedOut'), props.period.worked_out], ['credited', word('credited'), props.period.credited], ['open', word('open'), props.period.open], ['beyond', word('beyond'), Number(props.period.beyond?.value ?? 0) > 0 ? props.period.beyond : null],
].filter(([, , metric]) => metric));
const counted = computed(() => (props.period.measure === 'amount' ? props.period.amount : null));
const columns = computed(() => [{ key: 'number', label: word('order'), primary: true }, { key: 'on', label: word('day') }, { key: 'name', label: word('article'), sentence: true }, { key: 'pieces', label: word('piecesTitle'), numeric: true }, { key: 'amount', label: word('amount'), numeric: true }]);
const missing = computed(() => props.period.missing ?? props.period.short);
const missingPieces = computed(() => props.period.missing_pieces ?? props.period.short_pieces);
</script>

<template>
  <section class="period">
    <h3>{{ word('days', { from: day(period.from), to: day(period.to) }) }}</h3>
    <dl class="period__figures">
      <div v-for="[key, title, metric] in figures" :key="key" :class="{ 'is-first': key === 'worked_out' }"><dt>{{ title }}</dt><dd><ViewFigure :metric="metric" /></dd></div>
      <div><dt>{{ word('counted') }}</dt><dd><ViewFigure v-if="counted" :metric="counted" /><span v-else class="num">{{ word('pieces', { n: number(period.pieces) }) }}</span></dd></div>
      <div v-if="missing || missingPieces"><dt>{{ word(period.least ? 'missingToLeast' : 'missingToStep') }}</dt><dd><ViewFigure v-if="missing" :metric="missing" /><span v-else class="num">{{ word('pieces', { n: number(missingPieces) }) }}</span></dd></div>
      <div v-if="period.then"><dt>{{ word('then') }}</dt><dd><ViewFigure :metric="period.then" /></dd></div>
    </dl>
    <ul v-if="period.because.length > 0" class="period__because"><li v-for="one in period.because" :key="one.key">{{ say(one) }}</li></ul>

    <FoldedPart :label="word('restsOn', { n: number(period.rests_number) })">
      <DataTable :columns="columns" :rows="period.rests.map((line, at) => ({ ...line, at }))" row-key="at" :most="12">
        <template #cell-number="{ row }"><OpenableName :to="row.link"><bdi>{{ row.number }}</bdi></OpenableName></template>
        <template #cell-on="{ row }">{{ day(row.on) }}</template>
        <template #cell-name="{ row }">{{ row.name }}<span v-if="row.is_back" class="quiet">{{ ' ' }}{{ word('wentBack') }}</span></template>
        <template #cell-pieces="{ row }">{{ row.pieces === null ? '-' : number(row.pieces) }}</template>
        <template #cell-amount="{ row }"><ViewFigure v-if="row.amount" :metric="row.amount" /><template v-else>-</template></template>
      </DataTable>
      <p v-if="period.rests_number > period.rests.length" class="more">{{ word('firstOf', { n: number(period.rests.length) }) }}</p>
    </FoldedPart>
    <FoldedPart v-for="group in period.out" :key="group.why.value" :label="word('leftOut', { why: say(group.why.title), n: number(group.number) })">
      <ul class="out"><li v-for="(line, at) in group.lines" :key="at"><OpenableName :to="line.link"><bdi>{{ line.number }}</bdi></OpenableName> <span class="num">{{ day(line.on) }}</span> {{ line.name }}</li></ul>
    </FoldedPart>
  </section>
</template>

<style scoped>
.period { padding-block: var(--space-4); border-block-start: 1px solid var(--border); }
.period:first-child { border: 0; padding-block-start: 0; }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; }
.period__figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-3) var(--space-5); margin: 0 0 var(--space-3); }
dt { font-size: var(--type-1); color: var(--text-muted); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-2); }
.is-first dd { font-size: var(--type-4); font-weight: 500; }
.period__because { margin: 0 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.quiet { color: var(--text-muted); }
.more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-muted); }
.out { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); }
</style>
