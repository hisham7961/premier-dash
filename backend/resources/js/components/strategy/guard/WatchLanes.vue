<script setup>
/*
 * Who watches: a lane for each guardian that is on, from its last look over now to its next, and at its end what it found that is open, a dot
 * each, by how grave it is. A guardian that is behind its day has its lane in the colour of what is to be watched. The count of all of them leads.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import OpenCounts from './OpenCounts.vue';
import Tile from '../../layout/Tile.vue';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { guardianAt, openOf, totalOf, watchesOf } from '../../../lib/strategy/guard.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ guard: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.guardians.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const at = (value) => (value ? formatDateTime(value, locale.value) : null);
/** What somebody put off or muted is still there, and the gravest of it says how much that matters. */
const putOffOf = (some) => tn('strategy.guard.guardians.putOff', totalOf(some), { worst: t(`strategy.parts.severity.${openOf(some)[0].severity}`) });

const late = computed(() => props.guard.guardians.filter((one) => one.is_late).length);
const lanes = computed(() => watchesOf(props.guard.guardians, new Date().toISOString()));
/** What makes a guardian look before its day is a sentence of its own. */
const soonOf = (one) => (one.is_waiting_to_look ? word('waiting') : one.heard_since ? word('heard') : null);
const rows = computed(() => lanes.value.rows.map(({ one, last, next }) => ({
    one, last, next, key: one.key, name: said(one.name), objective: said(one.objective), count: totalOf(one.open),
    told: inOneLine([
        one.looked_at ? word('looked', { at: at(one.looked_at) }) : word('never'),
        one.last_run && one.last_run.state !== 'done' ? said(one.last_run.state_said) : null,
        !soonOf(one) && one.next_look_at ? word('looksAgain', { at: at(one.next_look_at) }) : null,
    ].filter(Boolean), locale.value),
    soon: soonOf(one),
    putOff: totalOf(one.put_off) > 0 ? putOffOf(one.put_off) : null,
})));
const about = computed(() => [
    props.guard.last_look_at ? word('looked', { at: at(props.guard.last_look_at) }) : null, props.guard.data_as_of ? word('dataUpTo', { at: at(props.guard.data_as_of) }) : null,
].filter(Boolean));
</script>

<template>
  <Tile rank="lead" class="watch" :title="word('open')" :period="inOneLine(about, locale)" :wide="12" :grips="grips">
    <div class="watch__head">
      <p v-if="totalOf(guard.open) > 0" class="watch__count">{{ formatNumber(totalOf(guard.open), { locale }) }}</p>
      <p v-else class="watch__none">{{ word(guard.last_look_at ? 'nothingOpen' : 'neverLooked') }}</p>
      <div>
        <OpenCounts :open="guard.open" />
        <p v-if="totalOf(guard.put_off) > 0">{{ isolateFigures(putOffOf(guard.put_off)) }}</p>
        <p v-if="guard.withheld > 0">{{ tn('strategy.guard.guardians.withheld', guard.withheld) }}</p>
      </div>
    </div>
    <p v-if="late > 0" class="watch__late"><strong>{{ tn('strategy.guard.guardians.late', late) }}</strong> {{ word('lateBody') }}</p>
    <div v-if="rows.length > 0" class="lanes">
      <p class="lanes__key"><span class="lanes__looked">{{ word('lastLook') }}</span><span class="lanes__next">{{ word('next') }}</span><span class="lanes__now">{{ word('nowLine') }}</span><span v-if="late > 0" class="lanes__late">{{ word('lateOne') }}</span></p>
      <ul>
        <li v-for="row in rows" :key="row.key" :class="{ 'is-late': row.one.is_late }">
          <span class="lane__who"><OpenableName :to="guardianAt(row.key)"><strong>{{ row.name }}</strong></OpenableName><small>{{ row.objective }}</small></span>
          <span class="lane" aria-hidden="true">
            <i v-if="row.last !== null" class="lane__past" :style="{ '--from': row.last, '--to': lanes.now }" />
            <i v-if="row.next !== null && row.next > lanes.now" class="lane__ahead" :style="{ '--from': lanes.now, '--to': row.next }" />
            <i class="lane__now" :style="{ '--at': lanes.now }" />
            <i v-if="row.last !== null" class="lane__bead" :style="{ '--at': row.last }" />
            <i v-if="row.next !== null" class="lane__bead is-next" :style="{ '--at': row.next }" />
          </span>
          <span class="lane__found">
            <OpenCounts v-if="row.count > 0" :open="row.one.open" :guardian="row.key" dots />
            <small v-else>{{ word(!row.one.looked_at ? 'notKnown' : guard.withheld > 0 ? 'nothingShown' : 'nothing') }}</small>
          </span>
          <small class="lane__told"><span v-if="row.one.is_late" class="sr-only">{{ word('lateOne') }}</span>{{ isolateFigures(row.told) }}<span v-if="row.soon" class="lane__off">{{ row.soon }}</span><span v-if="row.putOff" class="lane__off">{{ isolateFigures(row.putOff) }}</span></small>
        </li>
      </ul>
    </div>
  </Tile>
</template>

<style scoped>
.watch p { margin: 0; }
.watch__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-5); }
.watch .watch__count { font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); font-variant-numeric: tabular-nums; }
.watch .watch__none { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.watch__head div p, .watch__late { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.watch .watch__late { margin-block-start: var(--space-3); }
.watch__late strong { font-weight: var(--weight-name); color: var(--amber); }
.lanes { margin-block-start: var(--space-4); }
.lanes__key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); font-size: var(--type-1); color: var(--text-2); }
.lanes__key span { display: inline-flex; align-items: center; gap: var(--space-2); }
.lanes__key span::before { content: ''; width: 10px; height: 10px; border-radius: var(--corner-pill); background: var(--teal); }
.lanes__key .lanes__next::before { background: none; border: 2px solid var(--teal); }
.lanes__key .lanes__now::before { width: 2px; height: 14px; background: var(--text); }
.lanes__key .lanes__late::before { background: var(--amber); }
.lane__off { display: block; }
.lanes ul { margin: var(--space-2) 0 0; padding: 0; list-style: none; }
.lanes li { display: grid; grid-template-columns: minmax(0, 15rem) minmax(0, 1fr) minmax(0, 11rem); align-items: center; gap: 0 var(--space-5); padding-block: var(--space-3); }
/* What a guardian is for stands beside its lane and what is told of it, so that a row is no higher than its words. */
.lane__who { grid-row: span 2; align-self: start; min-width: 0; }
.lane__who strong { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.lane__who small, .lane__told, .lane__found small { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.lane__told { grid-column: 2 / -1; }
/* Time runs from left to right in both languages. */
.lane { position: relative; height: 24px; direction: ltr; --mark: var(--teal); }
.is-late .lane { --mark: var(--amber); }
.lane i { position: absolute; inset-block-start: 50%; translate: 0 -50%; }
.lane__past, .lane__ahead { left: calc(var(--from) * 1%); width: calc((var(--to) - var(--from)) * 1%); height: 4px; border-radius: var(--corner-pill); background: var(--mark); }
.lane__ahead { background: repeating-linear-gradient(90deg, var(--mark) 0 4px, transparent 4px 9px); opacity: 0.8; }
.lane__now { left: calc(var(--at) * 1%); width: 2px; height: 24px; background: var(--text); }
.lane__bead { left: clamp(6px, calc(var(--at) * 1%), calc(100% - 6px)); width: 12px; height: 12px; border-radius: var(--corner-pill); background: var(--mark); }
.lane .lane__bead { translate: -50% -50%; }
.lane__bead.is-next { background: var(--tile); box-shadow: inset 0 0 0 2.5px var(--mark); }
@media (max-width: 760px) {
    .lanes li { grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
    .lane__who { grid-row: 1; }
    .lane__found { grid-row: 3; }
    .lane__told { grid-column: 1; grid-row: 4; }
    .lane { grid-row: 2; }
}
</style>
