<script setup>
/* One finding: what is so, how sure that is, the page it stands on, and what somebody decided about it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceList from '../EvidenceList.vue';
import FormerAnswers from '../FormerAnswers.vue';
import FactList from '../../legal/FactList.vue';
import LawLink from '../LawLink.vue';
import OpenedRecord from '../know/OpenedRecord.vue';
import SeverityChip from '../SeverityChip.vue';
import StatusChip from '../../StatusChip.vue';
import WebLink from './WebLink.vue';
import { NATURE_TONES, RECORD_TONES, dayOf, labelOf } from '../../../lib/strategy/presence.js';
import { countryName } from '../../../lib/countries.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key) => t(`strategy.presence.findings.${key}`);
const day = (value) => dayOf(value, locale.value);
const finding = useStrategyResource((ask) => ask(`/presence/findings/${props.id}`), { also: () => props.id });
const evidence = useStrategyResource((ask) => ask('/presence/evidence', { of: 'finding', id: props.id }), { also: () => props.id });
const one = computed(() => finding.data.value?.data ?? null);
const may = computed(() => useAuthStore().can('strategy.evaluate_sources'));

const facts = computed(() => [
    { key: 'country', label: word('country'), value: countryName(one.value.country, locale.value), sentence: true },
    { key: 'first', label: t('strategy.presence.first'), value: day(one.value.first_seen_on), sentence: true },
    { key: 'last', label: t('strategy.presence.last'), value: day(one.value.last_seen_on), sentence: true },
    { key: 'cleared', label: word('cleared_on'), value: day(one.value.cleared_on), sentence: true },
]);
const acts = computed(() => (!may.value ? [] : {
    open: [{ key: 'set_aside', label: word('setAside'), title: word('setAsideTitle'), body: word('setAsideBody'), reason: true, said: word('wasSetAside') }],
    set_aside: [{ key: 'open', label: word('openAgain'), said: word('isOpen') }],
}[one.value.state.value] ?? []));
const act = (decision, { reason }) => center.post(`/presence/findings/${props.id}/decision`, { decision, ...(reason ? { because: reason } : {}) });
</script>

<template>
  <OpenedRecord :resource="finding" :back="word('back')" @back="emit('back')">
    <section class="finding">
      <h2>{{ isolateFigures(sentenceOf(one.said, locale)) }}</h2>
      <div class="chips">
        <SeverityChip :severity="one.severity" />
        <StatusChip :tone="NATURE_TONES[one.nature.value]" :label="labelOf(one.nature, locale)" />
        <StatusChip v-if="one.state.value !== 'open'" :tone="RECORD_TONES[one.state.value]" :label="labelOf(one.state, locale)" />
        <WebLink :address="one.address" />
      </div>
      <p v-if="one.decided_by && one.state.value === 'set_aside'" class="said">{{ t('strategy.presence.decidedBy', { state: labelOf(one.state, locale), name: one.decided_by, day: day(one.decided_at) }) }}</p>
      <p v-if="one.because" class="said"><bdi>{{ one.because }}</bdi></p>
      <FormerAnswers :answers="one.answered_before" />
      <ConfidenceNote :confidence="one.confidence" />
      <DecisionBar :acts="acts" :act="act" @done="finding.load()" />
      <FactList :facts="facts" />
    </section>
    <LawLink v-if="one.asks_the_law || one.law_link" :link="one.law_link" :may="may" :keep="(link) => center.put(`/presence/findings/${id}/law-link`, { link })" @done="finding.load()" />
    <CenterRegion framed :title="word('evidence')" :resource="evidence"><template #default="{ answer }"><EvidenceList class="inside" :evidence="answer.data" /></template></CenterRegion>
  </OpenedRecord>
</template>

<style scoped>
.finding { display: grid; gap: var(--space-3); min-width: 0; }
.finding h2 { margin: 0; max-width: 46rem; font-size: var(--type-4); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.chips { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.said { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.inside { padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .inside { padding: 0; } }
</style>
