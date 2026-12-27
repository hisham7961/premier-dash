<script setup>
/* What a guardian learned from the judgements of people and from what came of its remedies, the change the center draws from it, and how good its forecasts were. */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { percentOf } from '../../../lib/strategy/guard.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useGuardAct } from '../../../composables/useGuardAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ guardian: { type: Object, required: true } });
const emit = defineEmits(['done']);
const { t, tn, locale } = useI18n();
const { center, mayAdminister } = useGuardAct();
const word = (key, values) => t(`strategy.guard.guardian.${key}`, values);
const count = (value) => formatNumber(value, { locale: locale.value });

const facts = computed(() => {
    const { judged, right_percent: right, false_alarms: wrong, known, not_worth_it: notWorthIt, remedies } = props.guardian.learned;
    const counted = Object.fromEntries(Object.entries(remedies).map(([key, value]) => [key, count(value)]));

    return [
        { key: 'judged', label: word('judged'), value: judged > 0 ? count(judged) : word('judgedNone'), sentence: true },
        { key: 'right', label: word('rightShare'), value: right === null ? null : percentOf(right, locale.value) },
        { key: 'wrong', label: word('falseAlarms'), value: judged > 0 ? count(wrong) : null },
        { key: 'known', label: word('known'), value: judged > 0 ? count(known) : null },
        { key: 'notWorthIt', label: word('notWorthIt'), value: judged > 0 ? count(notWorthIt) : null },
        { key: 'came', label: word('came'), value: Object.values(remedies).some((value) => value > 0) ? word('cameOf', counted) : word('cameNone'), sentence: true },
        { key: 'forecasts', label: word('forecasts'), value: forecasts.value, sentence: true },
    ];
});
const forecasts = computed(() => {
    const told = props.guardian.forecasts;
    if (told === null) return null;
    if (told.off_on_average === null) return tn('strategy.guard.guardian.forecastsFew', told.checked);

    return word('forecastsSaid', { percent: percentOf(told.off_on_average, locale.value), checked: count(told.checked), within: count(told.within) });
});

const suggestion = computed(() => props.guardian.proposals.find(({ state }) => state === 'suggested') ?? null);
const acts = computed(() => (mayAdminister.value ? [
    { key: 'adopt', label: word('adopt'), main: true, body: word('approvalBody'), said: word('requested'), fields: [{ key: 'because', type: 'long', label: word('because'), hint: word('becauseHint'), required: true }] },
    { key: 'dismiss', label: word('dismiss'), said: word('dismissed') },
] : []));
const act = (key, body) => (key === 'adopt'
    ? center.post(`/guard/guardians/${props.guardian.key}/proposals`, { suggestion_id: suggestion.value.id, ...body })
    : center.post(`/guard/proposals/${suggestion.value.id}/dismiss`));
</script>

<template>
  <CenterRegion :title="word('learned')" :subtitle="word('learnedNote')">
    <AlertBanner v-if="suggestion" tone="info" icon="i" :title="word('suggestion')" :body="suggestion.learned ? isolateFigures(word('suggestionBody', { judged: count(suggestion.learned.judged), falseAlarms: count(suggestion.learned.false_alarms) })) : word('suggestionWithheld')">
      <SaidLines :said="suggestion.changes" />
      <DecisionBar :acts="acts" :act="act" @done="emit('done')" />
    </AlertBanner>
    <FactList :facts="facts" />
    <OpenableLink v-if="guardian.forecasts" class="way" to="/strategy/forecasts">{{ word('forecastsTo') }}</OpenableLink>
  </CenterRegion>
</template>

<style scoped>
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
