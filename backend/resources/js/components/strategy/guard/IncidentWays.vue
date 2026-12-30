<script setup>
/*
 * The ways to go on beside one another, with leaving it as it is among them. What decides comes first: what each brings, what the figures would
 * be, what it costs and risks, whether somebody has to say yes, and the act that chooses it. What is assumed, who does it and how it is measured
 * lie behind a press. Once a way was chosen all of it is folded: the chosen one is read above.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import CompareTable from '../CompareTable.vue';
import DecisionBar from '../DecisionBar.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, percentOf, REMEDY_TONES } from '../../../lib/strategy/guard.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    incident: { type: Object, required: true },
    /** What `useIncidentActs` gives. */
    can: { type: Object, required: true },
    /** Another part of the page holds it and has its name. */
    bare: { type: Boolean, default: false },
});
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const { center } = props.can;
const mayPrepare = computed(() => props.can.mayPrepare.value);
const word = (key, values) => t(`strategy.guard.ways.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);

const FIGURES = ['revenue', 'operating_expenses', 'net_profit'];
const ways = computed(() => props.incident.remedies);
const things = computed(() => ways.value.map((one) => ({ key: one.way, name: said(one.name), note: said(one.what) })));
const wayOf = (thing) => ways.value.find(({ way }) => way === thing.key);
const lineOf = (way, figure) => way.simulated?.lines.find((line) => line.figure === figure) ?? null;
const isNothing = (way) => way.weight === 'nothing';

const TEXTS = {
    expected: (way) => said(way.expected),
    assumed: (way) => way.assumptions.map((one) => word('assumedOne', { name: said(one.name), percent: percentOf(one.percent, locale.value, true) })).join(locale.value === 'ar' ? '، ' : ', ') || word('assumedNone'),
    effort: (way) => (isNothing(way) ? null : word(`levels.${way.effort}`)),
    risk: (way) => (way.risk ? word(`levels.${way.risk}`) : null),
    role: (way) => (isNothing(way) ? null : said(way.role_said)),
    weight: (way) => word(way.needs_approval ? 'needsApproval' : 'noApproval'),
    measure: (way) => (way.measure ? tn('strategy.guard.ways.measureIn', way.measure.days, { name: nameOf(way.measure, locale.value) }) : word('measureNone')),
};
const moves = (metric) => isAvailable(metric) && Number(metric.value) !== 0;
/** A figure no way has, or expenses no way moves, are no line of their own. Why there is none stands once under the table. */
const figures = computed(() => FIGURES.filter((figure) => ways.value.some((way) => (figure === 'operating_expenses' ? moves(lineOf(way, figure)?.change) : isAvailable(lineOf(way, figure)?.then)))));
const lines = computed(() => [
    { key: 'expected', label: word('expected') },
    ...figures.value.map((key) => ({ key, label: word(`figures.${key}`), figure: true })),
    { key: 'cost', label: word('cost.title') },
    ...['effort', 'risk', 'weight'].map((key) => ({ key, label: word(key) })),
    { key: 'state', label: word('state'), keep: true },
]);
const behind = computed(() => ['assumed', 'role', 'measure'].map((key) => ({ key, label: word(key) })));
const about = computed(() => {
    const worked = ways.value.find(({ simulated }) => simulated)?.simulated;
    const missing = FIGURES.map((figure) => ways.value.map((way) => lineOf(way, figure)?.then).find((one) => one && !isAvailable(one))).find(Boolean);

    return [
        worked ? word('days', { from: formatDate(worked.days[0], locale.value), to: formatDate(worked.days[1], locale.value) }) : null,
        missing ? (locale.value === 'ar' ? missing.detail_ar : missing.detail) ?? null : null,
        props.incident.remedies_order ? said(props.incident.remedies_order) : null,
        word('costNote'),
    ].filter(Boolean);
});

/** Nobody here knows what a way costs. It is there where somebody wrote it down, and said as their word. */
const mayCost = (way) => mayPrepare.value && props.incident.state !== 'closed' && way.may_say_cost;
const costWord = (key, values) => word(`cost.${key}`, values);
function costActs(way) {
    const held = way.cost && { amount: way.cost.metric.value, currency: way.cost.metric.currency, every: way.cost.every, basis: way.cost.basis, from: way.cost.from, on: way.cost.on, holds_until: way.cost.holds_until };
    const fields = [
        { key: 'amount', type: 'money', currency: 'currency', label: costWord('amount'), required: true },
        { key: 'every', type: 'choice', label: costWord('every'), required: true, options: ['once', 'month'].map((value) => ({ value, label: costWord(`everyOf.${value}`) })) },
        { key: 'basis', type: 'choice', label: costWord('basis'), required: true, options: ['quoted', 'assumed'].map((value) => ({ value, label: costWord(`basisOf.${value}`) })) },
        { key: 'from', type: 'text', label: costWord('from'), hint: costWord('fromHint'), required: true },
        { key: 'on', type: 'date', label: costWord('on'), required: true },
        { key: 'holds_until', type: 'date', label: costWord('until'), hint: costWord('untilHint') },
    ];

    return [
        { key: 'cost', label: costWord(way.cost ? 'change' : 'write'), title: costWord('formTitle', { name: said(way.name) }), body: costWord('body'), action: costWord('keep'), said: costWord('kept'), held: held ?? {}, fields },
        ...(way.cost ? [{ key: 'back', label: costWord('back'), body: costWord('backBody'), said: costWord('takenBack') }] : []),
    ];
}
const sendCost = (way) => (key, body) => (key === 'back' ? center.delete(`/guard/remedies/${way.id}/cost`) : center.put(`/guard/remedies/${way.id}/cost`, body));

</script>

<template>
  <component :is="bare ? 'div' : CenterRegion" v-bind="bare ? {} : { title: word('title'), subtitle: word('note'), isEmpty: () => ways.length === 0, empty: word('none') }">
    <p v-if="bare" class="note">{{ word('note') }}</p>
    <CompareTable class="ways" :things="things" :lines="lines" :caption="word('caption')">
      <template v-for="(text, key) in TEXTS" :key="key" #[`cell-${key}`]="{ thing }">
        <span v-if="text(wayOf(thing))">{{ isolateFigures(text(wayOf(thing))) }}</span><span v-else aria-hidden="true">—</span>
      </template>
      <template v-for="key in figures" :key="key" #[`cell-${key}`]="{ thing }">
        <span v-if="wayOf(thing).simulated_withheld" class="quiet">{{ word('withheld') }}</span>
        <span v-else-if="!lineOf(wayOf(thing), key)" class="quiet">{{ word('notSimulated') }}</span>
        <span v-else class="figure"><FigureValue :metric="lineOf(wayOf(thing), key).then" /><span v-if="moves(lineOf(wayOf(thing), key).change)" class="quiet">{{ word('figures.change') }} <FigureValue :metric="{ ...lineOf(wayOf(thing), key).change, state: 'ok' }" signed /></span></span>
      </template>
      <template #cell-cost="{ thing }">
        <span v-if="wayOf(thing).cost" class="figure">
          <span><FigureValue :metric="wayOf(thing).cost.metric" /> {{ said(wayOf(thing).cost.every_said) }}</span>
          <StatusChip v-if="wayOf(thing).cost.is_old" tone="warning" :label="costWord('old')" />
          <span class="quiet">{{ isolateFigures(said(wayOf(thing).cost.said)) }}</span>
          <span class="quiet">{{ costWord('left') }} <FigureValue :metric="wayOf(thing).cost.left" signed /></span>
        </span>
        <span v-else-if="isNothing(wayOf(thing))" aria-hidden="true">—</span>
        <span v-else class="quiet">{{ costWord('unknown') }}</span>
        <DecisionBar v-if="mayCost(wayOf(thing))" class="choose" :acts="costActs(wayOf(thing))" :act="sendCost(wayOf(thing))" @done="emit('done')" />
      </template>
      <template #cell-state="{ thing }">
        <StatusChip v-if="wayOf(thing).state !== 'offered'" :tone="REMEDY_TONES[wayOf(thing).state]" :label="said(wayOf(thing).state_said)" />
        <DecisionBar v-if="can.choosing(wayOf(thing)).length > 0" :acts="can.choosing(wayOf(thing))" :act="can.choose(wayOf(thing))" @done="emit('done')" />
        <span v-else-if="wayOf(thing).state === 'offered'" class="quiet">{{ said(wayOf(thing).state_said) }}</span>
      </template>
    </CompareTable>
    <FoldedPart :label="word('behind')">
      <CompareTable class="ways" :things="things.map(({ key, name }) => ({ key, name }))" :lines="behind" :caption="word('behind')">
        <template v-for="{ key } in behind" :key="key" #[`cell-${key}`]="{ thing }">
          <span v-if="TEXTS[key](wayOf(thing))">{{ isolateFigures(TEXTS[key](wayOf(thing))) }}</span><span v-else aria-hidden="true">—</span>
        </template>
      </CompareTable>
    </FoldedPart>
    <ul class="about"><li v-for="line in about" :key="line">{{ isolateFigures(line) }}</li></ul>
  </component>
</template>

<style scoped>
.note { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ways { --box-inset: 0px; --box-ground: transparent; }
.choose { margin-block-start: var(--space-2); }
.figure { display: flex; flex-direction: column; gap: var(--space-1); font-weight: 500; }
.quiet { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.about { margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
