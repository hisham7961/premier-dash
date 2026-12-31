<script setup>
/*
 * What an incident waits for, and the one act that moves it on. Nobody has it: somebody takes it. Somebody has it and no way was chosen: the ways
 * by name, each chosen at a press. A way was chosen: its next step, or whose yes it waits for. It is over, or put off: that, and until when.
 */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { chosenOf, isLive, nextWay, withDaysGone } from '../../../lib/strategy/incidents.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { stepOf } from '../../../lib/strategy/guard.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';
import { workActs } from '../../../lib/strategy/remedyActs.js';

const props = defineProps({
    incident: { type: Object, required: true },
    /** What `useIncidentActs` gives. */
    can: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);

const STEPS = ['detect', 'diagnose', 'approve', 'work', 'measure', 'learn'];
const at = computed(() => STEPS.indexOf(stepOf(props.incident)));
/** The way it goes, with `hasGone` where its day went by before anybody said yes or began. */
const way = computed(() => withDaysGone([nextWay(props.incident)].filter(Boolean), today())[0] ?? null);
const main = computed(() => props.can.acts.value.filter((one) => one.main));
/** One that was turned down or dropped leaves the choice open again. */
const ways = computed(() => (chosenOf(props.incident).some(({ state }) => !['dropped', 'refused'].includes(state)) ? [] : props.incident.remedies.filter(({ state }) => state === 'offered')));

/** What it waits for: `take`, `choose`, `way`, or `rest` where nothing is to be done by hand. */
const waits = computed(() => {
    if (!isLive(props.incident)) return 'rest';
    if (props.incident.state === 'open') return 'take';

    return way.value ? 'way' : ways.value.length > 0 ? 'choose' : 'rest';
});
const steps = computed(() => (way.value ? workActs(way.value, t, props.can.mayPrepare.value).filter((one) => one.main) : []));
const step = (key, body) => props.can.center.post(`/guard/remedies/${way.value.id}/${key}`, body);
const isLit = computed(() => props.can.mayPrepare.value && (waits.value === 'take' || (waits.value === 'choose' && ways.value.some((one) => props.can.choosing(one).length > 0)) || (waits.value === 'way' && steps.value.length > 0)));
const look = computed(() => (isLit.value ? onSignal(true) : props.incident.state === 'settled' ? { hue: 'teal' } : onSignal(false)));
const title = computed(() => ({
    take: word('nobody'), choose: word('chooseNow'), way: way.value ? said(way.value.state_said) : '', rest: isLive(props.incident) ? word('nothingNow') : said(props.incident.state_said),
})[waits.value]);
/** What ended it: the newest of its steps. */
const last = computed(() => [...props.incident.history].sort((one, other) => other.at.localeCompare(one.at))[0] ?? null);
const about = computed(() => (way.value ? [
    way.value.holder ? asWritten(way.value.holder.name) : t('strategy.guard.incident.nobody'),
    way.value.done_on || way.value.hasGone ? null : way.value.due_on ? t('strategy.guard.remedies.due', { day: day(way.value.due_on) }) : null,
    way.value.done_on && way.value.measure_on ? word('measuredOn', { day: day(way.value.measure_on) }) : null,
].filter(Boolean) : []));
</script>

<template>
  <Tile v-bind="look" class="next" :title="title" :period="word('stepAt', { n: formatNumber(at + 1, { locale }), of: formatNumber(STEPS.length, { locale }) })" :wide="12" :grips="grips">
    <ol class="next__steps" :aria-label="word('stepsTitle')">
      <li v-for="(key, index) in STEPS" :key="key" :class="{ 'is-past': index < at, 'is-at': index === at }" :aria-current="index === at ? 'step' : undefined"><span class="sr-only">{{ word(`steps.${key}`) }}</span></li>
    </ol>
    <p v-if="STEPS[at]" class="next__at" :class="{ 'is-late-on': at > 2 }" :style="{ '--at': at }" aria-hidden="true"><span>{{ word(`steps.${STEPS[at]}`) }}</span></p>

    <template v-if="waits === 'take'">
      <p class="next__says">{{ said(incident.urgency_said) }}<small>{{ word('urgency') }}</small></p>
      <p v-if="incident.escalated_at">{{ isolateFigures(word('escalated', { day: day(incident.escalated_at) })) }}</p>
    </template>
    <template v-else-if="waits === 'choose'">
      <ul class="next__ways">
        <li v-for="one in ways" :key="one.id">
          <span><strong>{{ said(one.name) }}</strong><small v-if="one.weight !== 'nothing'">{{ inOneLine([t(`strategy.guard.ways.riskIs.${one.risk ?? 'low'}`), t(one.needs_approval ? 'strategy.guard.ways.asksApproval' : 'strategy.guard.ways.asksNobody')], locale) }}</small></span>
          <DecisionBar :acts="can.choosing(one)" :act="can.choose(one)" @done="emit('done')" />
        </li>
      </ul>
    </template>
    <p v-else-if="waits === 'rest' && isLive(incident) && !way" class="next__says">{{ said(incident.closes) }}</p>
    <template v-else-if="waits === 'rest'">
      <p v-if="incident.quiet_until && incident.state === 'snoozed'" class="next__says">{{ isolateFigures(word('quietUntil', { day: day(incident.quiet_until) })) }}</p>
      <p v-if="incident.verdict" class="next__says">{{ t(`strategy.guard.verdicts.${incident.verdict}`) }}<small>{{ word('verdict') }}</small></p>
      <template v-else>
        <p v-if="last" class="next__says">{{ isolateFigures(said(last.said)) }}<small>{{ day(last.at) }}</small></p>
        <p class="next__asks">{{ word('verdictHint') }}</p>
      </template>
    </template>

    <div v-if="waits === 'take' || waits === 'rest'" class="next__acts"><DecisionBar :acts="main" :act="can.act" @done="emit('done')" /></div>

    <div v-if="way && isLive(incident)" class="next__way" :class="{ 'is-second': waits === 'take' }">
      <small v-if="waits === 'take'">{{ said(way.state_said) }}</small>
      <p class="next__says">{{ said(way.name) }}</p>
      <p v-if="way.hasGone" class="next__gone">{{ isolateFigures(t('strategy.guard.remedies.dayGone', { day: day(way.due_on) })) }}</p>
      <p>{{ isolateFigures(inOneLine(about, locale)) }}</p>
      <AlertBanner v-if="way.is_late" :body="t('strategy.guard.remedies.lateSince', { day: day(way.due_on) })" />
      <DecisionBar v-if="waits === 'take'" class="next__begin" :acts="steps.map((one) => ({ ...one, main: false }))" :act="step" :about="said(way.name)" @done="emit('done')" />
      <OpenableLink v-if="way.state === 'waiting' && way.approval_id" class="next__to" :to="`/strategy/decisions/requests/${way.approval_id}`">{{ t('strategy.parts.decision.toRequest') }}</OpenableLink>
    </div>
    <div v-if="waits === 'take' && ways.length > 0" class="next__way is-second">
      <p>{{ word('thenChoose') }}</p>
      <ul class="next__then"><li v-for="one in ways" :key="one.id">{{ isolateFigures(said(one.name)) }}</li></ul>
    </div>
    <div class="next__acts">
      <DecisionBar v-if="waits === 'way'" :acts="steps" :act="step" :about="said(way.name)" @done="emit('done')" />
    </div>
    <p v-if="!can.mayPrepare.value" class="next__note">{{ t('strategy.guard.acts.none') }}</p>
    <p v-else-if="isLive(incident) && (waits !== 'rest' || way)" class="next__note">{{ said(incident.closes) }}</p>
  </Tile>
</template>

<style scoped>
.next p { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.next .next__says { margin-block-end: var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.next__says small { display: block; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-body); }
/* The way of the matter: what is over is full, where it stands is named, what comes is open. */
.next__steps { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.next__steps li { height: 8px; border: 1.5px solid currentcolor; border-radius: var(--corner-pill); }
.next__steps .is-past, .next__steps .is-at { background: currentcolor; }
.next .next__at { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: var(--space-1); margin: var(--space-1) 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
.next__at span { grid-column: calc(var(--at) + 1) / -1; }
.next__at.is-late-on span { grid-column: 1 / calc(var(--at) + 2); text-align: end; }
.next .next__gone { margin-block-end: 0; font-weight: var(--weight-name); }
.next__ways { margin: 0; padding: 0; list-style: none; }
.next__ways li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); padding-block: var(--space-3); border-block-start: 1px solid color-mix(in srgb, currentcolor 28%, transparent); }
.next__ways li > span { min-width: 0; }
.next__ways strong { display: block; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.next__ways small, .next__way small { display: block; font-size: var(--type-1); line-height: var(--leading-body); }
.next__way.is-second { margin-block-start: auto; padding-block-start: var(--space-3); border-block-start: 1px solid color-mix(in srgb, currentcolor 28%, transparent); }
.next__way.is-second .next__says { font-size: var(--type-3); }
.next__then { display: grid; gap: var(--space-2); margin: 0 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.next__begin { margin-block-end: var(--space-2); }
.next__to { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-2); font-weight: var(--weight-name); }
.next .next__asks { margin-block: auto 0; }
.next__acts { padding-block: var(--space-2); }
.next__acts:not(:has(.decide)) { display: none; }
.next .next__note { margin: auto 0 0; padding-block-start: var(--space-3); font-size: var(--type-1); }
.next .next__way.is-second ~ .next__note { margin-block-start: 0; }
</style>
