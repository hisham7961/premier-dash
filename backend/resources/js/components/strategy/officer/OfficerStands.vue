<script setup>
/*
 * How the adviser stands now, since when and by whom, with its last days drawn beside it, and the acts that hold at once: pause, stop,
 * let it go on. What stands in `course` is the drawing, and the rest of what is given stands at its foot.
 */
import { computed } from 'vue';
import AlertBanner from '../../AlertBanner.vue';
import DecisionBar from '../DecisionBar.vue';
import FactList from '../../legal/FactList.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ officer: { type: Object, required: true }, grips: { type: Object, default: () => ({}) } });
defineEmits(['changed']);

const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key) => t(`strategy.cso.officer.${key}`);

const rests = computed(() => {
    const { pause, state } = props.officer;
    if (!pause) return [];

    return [
        { key: 'since', label: word('rests.since'), value: formatDateTime(pause.since, locale.value) },
        { key: 'until', label: word('rests.until'), value: state === 'stopped' ? null : pause.until ? formatDate(pause.until, locale.value) : word('rests.open'), sentence: true },
        { key: 'by', label: word('rests.by'), value: pause.by },
        { key: 'because', label: word('rests.because'), value: asWritten(pause.because ?? '') },
    ];
});

const because = { key: 'because', type: 'long', label: word('acts.because'), wide: true };
const acts = computed(() => {
    const { may, state } = props.officer;

    return [
        may.resume && state === 'paused' && { key: 'resume', main: true, label: word('acts.resume'), body: word('acts.resumeBody'), said: word('acts.resumed') },
        may.pause && state !== 'paused' && {
            key: 'pause', label: word('acts.pause'), title: word('acts.pauseTitle'), body: word('acts.pauseBody'), said: word('acts.paused'),
            fields: [{ key: 'until', type: 'date', label: word('acts.until'), hint: word('acts.untilHint') }, because],
        },
        may.stop && { key: 'stop', danger: true, label: word('acts.stop'), title: word('acts.stopTitle'), body: word('acts.stopBody'), said: word('acts.stopped'), fields: [because] },
    ].filter(Boolean);
});
</script>

<template>
  <Tile rank="lead" :title="word('stands.label')" :wide="7" :grips="grips">
    <template #acts><DecisionBar :acts="acts" :about="t('strategy.cso.pages.officer')" :act="(key, body) => center.post(`/officer/${key}`, body)" @done="$emit('changed')" /></template>
    <div class="stands">
      <div class="stands__says">
        <p class="stands__now">{{ word(`stands.${officer.state}`) }}</p>
        <p class="stands__means">{{ word(`means.${officer.state}`) }}</p>
        <FactList v-if="rests.length > 0" :facts="rests" />
        <AlertBanner v-if="officer.limit_reached" tone="warning" :title="word('limit')" :body="sentenceOf(officer.limit_reached, locale)" />
      </div>
      <div class="stands__course"><slot name="course" /></div>
      <div class="stands__foot"><slot /></div>
    </div>
  </Tile>
</template>

<style scoped>
.stands { flex: 1 1 auto; display: grid; grid-template-columns: minmax(0, 1fr); grid-template-rows: auto minmax(0, 1fr); gap: var(--space-4); }
.stands__course { display: grid; }
.stands__says { display: grid; align-content: start; gap: var(--space-3); }
.stands__now { margin: 0; font-size: var(--type-5); line-height: var(--leading-head); font-weight: var(--weight-lead); text-wrap: balance; }
.stands__means { margin: 0; max-width: 30rem; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-2); }
.stands__foot:empty { display: none; }
@media (max-width: 640px) { .stands__now { font-size: var(--type-4); } }
</style>
