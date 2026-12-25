<script setup>
/* One budget in full: for which work, how much, whom it pays, what is left of it, who asked for it and who decided. */
import { computed } from 'vue';
import LimitRows from './LimitRows.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale, saidIn } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { limitSays, limitsOf, written } from '../../../lib/workforce/cost.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    budget: { type: Object, required: true },
    /** Drawn inside the question about it, where nothing is pressed. */
    plain: { type: Boolean, default: false },
    /** Whether a new one may be put in its place. */
    mayChange: { type: Boolean, default: false },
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
    .map((window) => say('amount', { amount: written(props.budget.money[window], props.budget.currency, locale.value), window: t(`workforce.cost.windows.${window}`) })));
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
const acts = computed(() => (props.plain ? [] : [...props.budget.may, ...(props.mayChange && props.budget.state === 'in_force' ? ['change'] : [])]));
</script>

<template>
  <component :is="plain ? 'div' : 'li'" class="budget">
    <div class="budget__head">
      <strong><bdi>{{ inLocale(budget, 'name', locale) }}</bdi></strong>
      <StatusChip :tone="tones[budget.state] ?? 'neutral'" :label="say(`states.${budget.state}`)" />
    </div>
    <p class="budget__amount"><span v-for="line in amounts" :key="line">{{ line }}</span></p>
    <ul class="budget__lines"><li v-for="line in lines" :key="line">{{ isolateFigures(line) }}</li></ul>
    <LimitRows v-if="!plain && budget.standing.length > 0" class="budget__standing" :limits="budget.standing" named />
    <p class="budget__why"><bdi>{{ budget.because }}</bdi></p>
    <p v-for="line in history" :key="line" class="budget__who">{{ isolateFigures(line) }}</p>
    <p v-if="budget.cannot_begin" class="budget__why">{{ saidIn(budget.cannot_begin, locale) }}</p>
    <div v-if="acts.length > 0" class="budget__acts">
      <UiButton v-for="what in acts" :key="what" size="sm" :variant="what === 'approve' ? 'primary' : 'secondary'" :loading="opening === `${what} ${budget.id}`" @click="emit('act', what)">{{ say(what) }}</UiButton>
    </div>
  </component>
</template>

<style scoped>
.budget { padding: 16px 0; border-block-end: 1px solid var(--border); }
.budget:last-child { border-block-end: 0; }
.budget p { margin: 0; }
.budget__head { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; font-size: 15px; line-height: 1.6; overflow-wrap: anywhere; }
.budget .budget__amount { display: flex; flex-wrap: wrap; gap: 0 18px; margin-block-start: 4px; font-size: 15px; line-height: 1.7; font-variant-numeric: tabular-nums; }
.budget__lines { display: flex; flex-wrap: wrap; gap: 2px 20px; margin: 4px 0 0; padding: 0; list-style: none; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.budget__standing { margin-block: 14px; }
.budget .budget__why { margin-block-start: 8px; font-size: 14px; line-height: 1.7; overflow-wrap: anywhere; }
.budget__who { font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.budget__acts { display: flex; flex-wrap: wrap; gap: 8px; margin-block-start: 12px; }
</style>
