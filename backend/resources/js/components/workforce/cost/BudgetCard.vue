<script setup>
/* One budget in full: for which work, how much, whom it pays, what is left of it, who asked for it and who decided. */
import { computed } from 'vue';
import LimitRows from './LimitRows.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { limitSays, limitsOf, shareOf, written } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    budget: { type: Object, required: true },
    /** Drawn inside the question about it, where nothing is pressed. */
    plain: { type: Boolean, default: false },
    /** Whether a new one may be put in its place. */
    mayChange: { type: Boolean, default: false },
    /** What is left of it is drawn beside those of the others, and it stands under a heading that says how it stands. */
    told: { type: Boolean, default: false },
    /** What the whole office may spend in a month, in dollars: the measure of one that waits. */
    office: { type: [String, Number], default: null },
    /** Its name stands over it already. */
    named: { type: Boolean, default: false },
    /** What it allows was said over it, in the money it was given in. */
    counted: { type: Boolean, default: false },
    /** Limits of it that are not drawn over it. */
    besides: { type: Array, default: () => [] },
    /** The act whose form is being fetched. */
    opening: { type: String, default: null },
});
/** `approve`, `refuse`, `withdraw`, `end` or `change`. */
const emit = defineEmits(['act']);

const { t, tn, locale } = useI18n();
const say = (key, words) => t(`workforce.cost.budgets.${key}`, words);
const day = (value) => formatDate(value, locale.value);
const tones = { waiting: 'warning', in_force: 'positive', refused: 'danger' };

const amounts = computed(() => ['month', 'day', 'run'].filter((window) => props.budget.money[window] !== null)
    .map((window) => ({ amount: written(props.budget.money[window], props.budget.currency, locale.value), window: t(`workforce.cost.windows.${window}`) })));
const lines = computed(() => {
    const one = props.budget;
    const pays = one.paid_sources.map((source) => asWritten(inLocale(source, 'name', locale.value)));

    return [
        pays.length > 0 ? say('pays', { sources: formatList(pays, locale.value) }) : say('paysNothing'),
        one.currency !== 'USD' && one.in_dollars.rate_on ? say('inUsd', { amount: written(one.in_dollars.month, 'USD', locale.value, 2), day: day(one.in_dollars.rate_on) }) : null,
        ...limitsOf(one.limits).map(([unit, window, most]) => limitSays(unit, window, most, t, tn, locale.value)),
        t(`workforce.cost.whenNear.${one.when_near}`),
        one.until ? say('until', { day: day(one.until) }) : say('noEnd'),
    ].filter(Boolean);
});
const history = computed(() => {
    const one = props.budget;

    return [
        one.asked_by ? say('askedBy', { name: asWritten(one.asked_by), day: day(one.asked_at) }) : null,
        one.decided_by ? say('decidedBy', { name: asWritten(one.decided_by), day: day(one.decided_at) }) : null,
        one.ended_at ? say('endedAt', { day: day(one.ended_at) }) : null,
    ].filter(Boolean);
});
/** How much of the month of the whole office it could take. */
const share = computed(() => (Number(props.office) > 0 && props.budget.in_dollars?.month ? Math.min(100, shareOf(props.budget.in_dollars.month, props.office)) : null));
const acts = computed(() => (props.plain ? [] : [...props.budget.may, ...(props.mayChange && props.budget.state === 'in_force' ? ['change'] : [])]));
</script>

<template>
  <component :is="plain ? 'div' : 'li'" class="budget" :class="{ 'budget--told': told, 'budget--named': named }">
    <p v-if="told && !counted" class="budget__amount"><span v-for="{ amount, window } in amounts" :key="window">{{ amount }} <small>{{ window }}</small></span></p>
    <div v-if="!named" class="budget__head">
      <strong><bdi>{{ inLocale(budget, 'name', locale) }}</bdi></strong>
      <StatusChip v-if="!told" :tone="tones[budget.state] ?? 'neutral'" :label="say(`states.${budget.state}`)" />
    </div>
    <p v-if="!told" class="budget__amount"><span v-for="{ amount, window } in amounts" :key="window">{{ amount }} <small>{{ window }}</small></span></p>
    <p v-if="share !== null" class="budget__share">
      <span class="budget__bar" aria-hidden="true"><Stretch look="inked" :round="7" :style="{ inlineSize: `max(6px, ${share}%)` }" /></span>
      {{ isolateFigures(say('ofOffice', { amount: written(budget.in_dollars.month, 'USD', locale, 2), limit: written(office, 'USD', locale, 2) })) }}
    </p>
    <ul class="budget__lines"><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
    <LimitRows v-if="!plain && !told && budget.standing.length > 0" class="budget__standing" :limits="budget.standing" named />
    <LimitRows v-if="besides.length > 0" class="budget__standing" :limits="besides" named />
    <p class="budget__why"><bdi>{{ budget.because }}</bdi></p>
    <p v-for="line in history" :key="line" class="budget__who">{{ isolateFigures(line) }}</p>
    <p v-if="budget.cannot_begin" class="budget__why">{{ saidIn(budget.cannot_begin, locale) }}</p>
    <div v-if="acts.length > 0" class="budget__acts">
      <UiButton v-for="what in acts" :key="what" size="sm" :variant="what === 'approve' ? 'primary' : 'secondary'" :loading="opening === `${what} ${budget.id}`" @click="emit('act', what)">{{ say(what) }}</UiButton>
    </div>
  </component>
</template>

<style scoped>
.budget { padding: var(--space-4) 0; }
.budget--named { padding: 0; }
.budget--told :is(.budget__lines, .budget__who) { color: inherit; }
.budget p { margin: 0; }
.budget__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); overflow-wrap: anywhere; }
.budget__amount small { font-size: inherit; }
.budget .budget__amount { display: flex; flex-wrap: wrap; gap: 0 var(--space-4); margin-block: var(--space-1) var(--space-2); font-size: var(--type-4); line-height: var(--leading-head); font-weight: 400; font-variant-numeric: tabular-nums; }
.budget__lines { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.budget .budget__share { inline-size: 100%; margin-block: var(--space-4) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
.budget__bar { display: block; block-size: 40px; margin-block-end: var(--space-2); border: 2px solid currentColor; border-radius: var(--corner-small); overflow: hidden; }
.budget__bar > * { block-size: 100%; }
.budget__standing { margin-block: var(--space-3); }
.budget .budget__why { margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.budget__who { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.budget--named .budget__who { display: inline-block; margin-inline-end: var(--space-4); }
.budget__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
.budget--told:only-child:not(.budget--named) { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; }
.budget--told:only-child:not(.budget--named) .budget__amount small { font-size: var(--type-3); font-weight: var(--weight-name); white-space: nowrap; }
.budget--told:only-child:not(.budget--named) .budget__amount { margin-block: 0 var(--space-1); font-size: var(--type-6); font-weight: var(--weight-figure); }
.budget--told:only-child:not(.budget--named) .budget__acts { margin-block-start: auto; padding-block-start: var(--space-5); }
/* Opened under its line it stays low: what it allows and who decided on one side, what can be done at the end beside it. */
@container (min-width: 561px) {
    .budget--named:has(.budget__acts) { position: relative; padding-inline-end: calc(25% + var(--space-2)); }
    .budget--named .budget__acts { position: absolute; inset-block-start: 0; inset-inline-start: calc(75% + var(--space-2)); margin: 0; }
}
</style>
