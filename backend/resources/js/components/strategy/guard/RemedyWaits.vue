<script setup>
/*
 * What was chosen against an incident and waits for a yes: the one whose day comes first, with that day, since it can begin only once it is approved. A day
 * that has gone by while it waited is said so. The next of them stand under it by name and day. Lime for whoever may answer, graphite for everybody else.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { formatDate } from '../../../lib/format.js';
import { incidentAt } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Those that wait, the first to be answered at the front (`remediesThatWait`), each with `hasGone`. */
    remedies: { type: Array, required: true },
    mayApprove: { type: Boolean, default: false },
    grips: { type: Object, default: () => ({}) },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.remedies.${key}`, values);
const NEAR = 3;
const first = computed(() => props.remedies[0]);
const name = computed(() => sentenceOf(first.value.name, locale.value));
const isYours = computed(() => props.mayApprove && first.value.approval_id !== null);
const dayOf = (one) => (one.due_on ? word(one.hasGone ? 'dayGone' : 'due', { day: formatDate(one.due_on, locale.value) }) : word('noDay'));
</script>

<template>
  <Tile v-bind="onSignal(isYours)" class="yes" :title="word('waitsForYes')" :wide="12" :grips="grips">
    <p class="yes__name"><OpenableName :to="incidentAt(first.incident_id)">{{ isolateFigures(name) }}</OpenableName></p>
    <p>{{ isolateFigures(sentenceOf(first.incident.title, locale)) }}</p>
    <p class="yes__day">{{ isolateFigures(dayOf(first)) }}</p>
    <p v-if="first.asked_by">{{ isolateFigures(word('askedBy', { name: first.asked_by })) }}</p>
    <ul v-if="remedies.length > 1" :aria-label="word('alsoWait')"><li v-for="one in remedies.slice(1, 1 + NEAR)" :key="one.id"><OpenableName :to="incidentAt(one.incident_id)">{{ isolateFigures(sentenceOf(one.name, locale)) }}</OpenableName><span>{{ isolateFigures(dayOf(one)) }}</span></li></ul>
    <div class="yes__act"><UiButton variant="primary" :to="isYours ? `/strategy/decisions/requests/${first.approval_id}` : incidentAt(first.incident_id)" :aria-label="`${word(isYours ? 'answer' : 'read')}: ${name}`">{{ word(isYours ? 'answer' : 'read') }}</UiButton></div>
  </Tile>
</template>

<style scoped>
.yes p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.yes .yes__name { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; text-wrap: pretty; }
.yes .yes__name + p { margin-block-start: var(--space-2); }
.yes .yes__day { margin-block-start: var(--space-4); font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.yes ul { display: grid; gap: var(--space-3); margin: var(--space-5) 0 0; padding: var(--space-4) 0 0; border-block-start: 1px solid var(--line); list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.yes li span, .yes li a { display: block; }
.yes li a { font-weight: var(--weight-name); }
.yes__act { margin-block-start: auto; padding-block-start: var(--space-5); }
</style>
