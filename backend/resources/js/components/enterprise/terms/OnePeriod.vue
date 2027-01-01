<script setup>
/*
 * What a term came to in some days. What follows from it and what was credited stand face to face, and what one of them lacks is hatched; under
 * them what was counted and what is missing to the next step; and folded every order it rests on or leaves out.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import Facing from '../../marks/Facing.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableName from '../../OpenableName.vue';
import ViewFigure from '../ViewFigure.vue';
import { figure } from '../../../lib/enterprise/agreed.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ period: { type: Object, required: true }, say: { type: Function, required: true }, /** Its days stand over it already. */ bare: Boolean });
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.terms.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const number = (value) => figure(value, locale.value);
/** The two that ought to be one. Where nothing is worked out of it there is nothing to hold against each other. */
const pair = computed(() => (props.period.worked_out && props.period.credited ? [props.period.worked_out, props.period.credited] : null));
/** The one of them that is known where the other is not stands with the figures. */
const alone = computed(() => (pair.value ? [] : [['workedOut', props.period.worked_out], ['credited', props.period.credited]].filter(([, metric]) => metric)));
const isBeyond = computed(() => Number(props.period.beyond?.value ?? 0) > 0);
const apart = computed(() => (isBeyond.value ? ['beyond', props.period.beyond] : ['open', props.period.open]));
const isEven = computed(() => pair.value?.every((one) => Number(one.value ?? 0) === 0) ?? true);
const counted = computed(() => (props.period.measure === 'amount' ? props.period.amount : null));
const columns = computed(() => [{ key: 'number', label: word('order'), primary: true }, { key: 'on', label: word('day') }, { key: 'name', label: word('article'), sentence: true }, { key: 'pieces', label: word('piecesTitle'), numeric: true }, { key: 'amount', label: word('amount'), numeric: true }]);
const missing = computed(() => props.period.missing ?? props.period.short);
const missingPieces = computed(() => props.period.missing_pieces ?? props.period.short_pieces);
</script>

<template>
  <section class="period">
    <h3 v-if="!bare">{{ word('days', { from: day(period.from), to: day(period.to) }) }}</h3>
    <template v-if="pair">
      <dl class="period__pair"><div><dt>{{ word('workedOut') }}</dt><dd><ViewFigure :metric="pair[0]" /></dd></div><div><dt>{{ word('credited') }}</dt><dd><ViewFigure :metric="pair[1]" /></dd></div></dl>
      <Facing v-if="!isEven" class="period__facing" :one="pair[0].value ?? null" :other="pair[1].value ?? null" hue="violet" :gap="isBeyond ? 'amber' : 'coral'" />
    </template>
    <dl class="period__figures">
      <div v-for="[key, metric] in alone" :key="key"><dt>{{ word(key) }}</dt><dd><ViewFigure :metric="metric" /></dd></div>
      <div v-if="apart[1]"><dt>{{ word(apart[0]) }}</dt><dd><ViewFigure :metric="apart[1]" /></dd></div>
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
.period p { margin: 0; }
h3 { margin: 0 0 var(--space-3); font-size: var(--type-2); font-weight: var(--weight-name); }
dl { margin: 0; }
dt { font-size: var(--type-1); color: var(--text-2); }
dd { margin: var(--space-1) 0 0; font-size: var(--type-3); font-weight: var(--weight-name); }
.period__pair { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-1); }
.period__pair > :last-child { text-align: end; }
.period__pair dd { font-size: var(--type-5); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.period__facing { margin-block: var(--space-3) var(--space-4); }
.period__figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 150px), 1fr)); gap: var(--space-3) var(--space-5); margin-block: var(--space-4) var(--space-3); }
.period__because { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.quiet { color: var(--text-2); }
.period .more { margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-2); }
.out { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); }
@media (max-width: 640px) { .period__pair dd { font-size: var(--type-4); } }
</style>
