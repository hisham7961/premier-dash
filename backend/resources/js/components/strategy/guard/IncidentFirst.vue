<script setup>
/*
 * The gravest incident nobody has yet, with what was found and since when, and the act that takes it. Lit for whoever may take it. Where somebody
 * has every one of them it is not there.
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import OpenableName from '../../OpenableName.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import Tile from '../../layout/Tile.vue';
import { formatDate } from '../../../lib/format.js';
import { incidentAt } from '../../../lib/strategy/guard.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { onSignal } from '../../../lib/signal.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useGuardAct } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    incident: { type: Object, required: true },
    /** What nobody has after it, by name. */
    others: { type: Array, default: () => [] },
    grips: { type: Object, default: () => ({}) },
});
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const { center, mayPrepare } = useGuardAct();
const word = (key, values) => t(`strategy.guard.incidents.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const day = (value) => formatDate(value, locale.value);
const acts = computed(() => (mayPrepare.value ? [{ key: 'take', label: t('strategy.guard.incident.take'), main: true, said: t('strategy.guard.incident.taken') }] : []));
const take = (key) => center.post(`/guard/incidents/${props.incident.id}/${key}`, {});
</script>

<template>
  <Tile v-bind="onSignal(mayPrepare)" class="first" :title="word('nobody')" :period="inOneLine([t(`strategy.parts.severity.${incident.severity}`), word('sinceDay', { day: day(incident.opened_at) })], locale)" :wide="12" :grips="grips">
    <p class="first__name">{{ isolateFigures(said(incident.title)) }}</p>
    <p>{{ isolateFigures(said(incident.said)) }}</p>
    <p v-if="incident.escalated_at">{{ isolateFigures(t('strategy.guard.incident.escalated', { day: day(incident.escalated_at) })) }}</p>
    <div v-if="others.length > 0" class="first__next"><p>{{ word('nextNobody') }}</p><ul><li v-for="one in others" :key="one.id"><OpenableName :to="incidentAt(one.id)">{{ isolateFigures(said(one.title)) }}</OpenableName><small>{{ isolateFigures(word('sinceDay', { day: day(one.opened_at) })) }}</small></li></ul></div>
    <div class="first__acts" :class="{ 'is-alone': others.length === 0 }"><DecisionBar v-if="acts.length > 0" :acts="acts" :act="take" @done="emit('done')" /><OpenableLink class="first__way" :to="incidentAt(incident.id)">{{ word('read') }}</OpenableLink></div>
  </Tile>
</template>

<style scoped>
.first p { margin: 0 0 var(--space-3); font-size: var(--type-2); line-height: var(--leading-body); }
.first .first__name { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); overflow-wrap: anywhere; }
.first__next { margin-block-start: auto; padding-block-start: var(--space-3); border-block-start: 1px solid currentcolor; }
.first .first__next p { margin: 0 0 var(--space-1); font-size: var(--type-1); }
.first__next ul { margin: 0; padding: 0; list-style: none; }
.first__next li { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); padding-block: var(--space-1); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); }
.first__next small { flex: none; font-size: var(--type-1); font-weight: var(--weight-text); }
.first__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-5); padding-block-start: var(--space-3); }
.first__acts.is-alone { margin-block-start: auto; }
.first__way { display: inline-flex; align-items: center; min-height: 44px; font-size: var(--type-2); font-weight: var(--weight-name); }
</style>
