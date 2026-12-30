<script setup>
/* One finding: what is so, how sure that is, the page it stands on, and what somebody decided about it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceList from '../EvidenceList.vue';
import FormerAnswers from '../FormerAnswers.vue';
import LawLink from '../LawLink.vue';
import OpenedRecord from '../know/OpenedRecord.vue';
import SaidRecord from '../SaidRecord.vue';
import WebLink from './WebLink.vue';
import { countryName } from '../../../lib/countries.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { SEVERITY_HUES, dayOf, labelOf } from '../../../lib/strategy/presence.js';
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

const seen = computed(() => {
    const { first_seen_on: first, last_seen_on: last, cleared_on: cleared } = one.value;
    const days = first === last ? t('strategy.presence.seenOnce', { day: day(first) }) : t('strategy.presence.seen', { first: day(first), last: day(last) });

    return cleared ? `${days}. ${word('cleared_on')}: ${day(cleared)}` : days;
});
const acts = computed(() => (!may.value ? [] : {
    open: [{ key: 'set_aside', label: word('setAside'), title: word('setAsideTitle'), body: word('setAsideBody'), reason: true, said: word('wasSetAside') }],
    set_aside: [{ key: 'open', label: word('openAgain'), said: word('isOpen') }],
}[one.value.state.value] ?? []));
const act = (decision, { reason }) => center.post(`/presence/findings/${props.id}/decision`, { decision, ...(reason ? { because: reason } : {}) });
</script>

<template>
  <OpenedRecord :resource="finding" :back="word('back')" @back="emit('back')">
    <SaidRecord :kind="t(`strategy.presence.severities.${one.severity}`)" :hue="SEVERITY_HUES[one.severity]" :open="one.state.value !== 'open'" :said="sentenceOf(one.said, locale)" :line="[labelOf(one.nature, locale), one.state.value === 'open' ? null : labelOf(one.state, locale), countryName(one.country, locale), seen]">
      <WebLink :address="one.address" />
      <p v-if="one.decided_by && one.state.value === 'set_aside'" class="said">{{ t('strategy.presence.decidedBy', { state: labelOf(one.state, locale), name: one.decided_by, day: day(one.decided_at) }) }}</p>
      <p v-if="one.because" class="said"><bdi>{{ one.because }}</bdi></p>
      <FormerAnswers :answers="one.answered_before" />
      <ConfidenceNote :confidence="one.confidence" />
      <template v-if="acts.length > 0" #acts><DecisionBar :acts="acts" :act="act" :about="sentenceOf(one.said, locale)" @done="finding.load()" /></template>
      <template #beside><CenterRegion framed :title="word('evidence')" :resource="evidence"><template #default="{ answer }"><EvidenceList class="inside" :evidence="answer.data" :most="2" /></template></CenterRegion></template>
      <template v-if="one.asks_the_law || one.law_link" #under>
        <LawLink v-if="one.asks_the_law || one.law_link" :link="one.law_link" :may="may" :keep="(link) => center.put(`/presence/findings/${id}/law-link`, { link })" @done="finding.load()" />
      </template>
    </SaidRecord>
  </OpenedRecord>
</template>

<style scoped>
.said { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.inside { padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .inside { padding: var(--space-1) var(--space-4) var(--space-2); } }
</style>
