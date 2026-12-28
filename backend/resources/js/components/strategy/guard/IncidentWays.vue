<script setup>
/*
 * The ways to go on beside one another, with leaving it as it is among them: what each brings, takes and
 * risks, who does it, and what the figures would be under the assumptions named with it.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import CompareTable from '../CompareTable.vue';
import DecisionBar from '../DecisionBar.vue';
import FigureValue from '../../FigureValue.vue';
import StatusChip from '../../StatusChip.vue';
import { formatDate } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { isolateFigures } from '../../figureText.js';
import { nameOf, percentOf, REMEDY_TONES } from '../../../lib/strategy/guard.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useGuardAct, usePeople } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incident: { type: Object, required: true } });
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const { center, mayPrepare } = useGuardAct();
const word = (key, values) => t(`strategy.guard.ways.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const people = usePeople(() => `/guard/incidents/${props.incident.id}/people`, () => mayPrepare.value);

const FIGURES = ['revenue', 'operating_expenses', 'net_profit'];
const ways = computed(() => props.incident.remedies);
const things = computed(() => ways.value.map((one) => ({ key: one.way, name: said(one.name) })));
const wayOf = (thing) => ways.value.find(({ way }) => way === thing.key);
const lineOf = (way, figure) => way.simulated?.lines.find((line) => line.figure === figure) ?? null;
const isNothing = (way) => way.weight === 'nothing';

const TEXTS = {
    what: (way) => said(way.what),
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
    ...['what', 'expected', 'assumed'].map((key) => ({ key, label: word(key) })),
    ...figures.value.map((key) => ({ key, label: word(`figures.${key}`), figure: true })),
    { key: 'cost', label: word('cost.title') },
    ...['effort', 'risk', 'role', 'weight', 'measure', 'state'].map((key) => ({ key, label: word(key) })),
]);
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

const mayChoose = computed(() => mayPrepare.value && props.incident.state !== 'closed');
function actsOf(way) {
    const because = { key: 'because', type: 'long', label: word('because'), required: true };
    if (isNothing(way)) return [{ key: 'choose', label: word('leave'), body: word('leaveBody'), said: word('left'), fields: [because] }];

    return [{
        key: 'choose', label: word('choose'), title: word('chooseTitle', { name: said(way.name) }), body: word(way.needs_approval ? 'chooseMaterial' : 'chooseLight'), action: word('choose'), said: word('chosen'),
        fields: [because, { key: 'holder_id', type: 'choice', label: word('holder'), hint: word('holderHint'), options: people.value }, { key: 'due_on', type: 'date', label: word('due'), hint: word('dueHint') }],
    }];
}
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')" :is-empty="() => ways.length === 0" :empty="word('none')">
    <CompareTable :things="things" :lines="lines" :caption="word('caption')">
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
        <StatusChip :tone="REMEDY_TONES[wayOf(thing).state]" :label="said(wayOf(thing).state_said)" />
        <DecisionBar v-if="mayChoose && wayOf(thing).state === 'offered'" class="choose" :acts="actsOf(wayOf(thing))" :act="(key, body) => center.post(`/guard/remedies/${wayOf(thing).id}/choose`, body)" @done="emit('done')" />
      </template>
    </CompareTable>
    <ul class="about"><li v-for="line in about" :key="line">{{ isolateFigures(line) }}</li></ul>
  </CenterRegion>
</template>

<style scoped>
.choose { margin-block-start: var(--space-2); }
.figure { display: flex; flex-direction: column; gap: var(--space-1); font-weight: 500; }
.quiet { font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-muted); }
.about { margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
