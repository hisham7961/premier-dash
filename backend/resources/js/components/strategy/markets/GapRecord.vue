<script setup>
/*
 * One gap: what is asked for, what is offered already, what we could offer, and what speaks against it.
 * All four stand at the same size, so that nobody reads the first and misses the last.
 */
import { computed } from 'vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceList from '../EvidenceList.vue';
import FormerAnswers from '../FormerAnswers.vue';
import FactList from '../../legal/FactList.vue';
import PageSection from '../../PageSection.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { labelOf, STATE_TONES } from '../../../lib/strategy/markets.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    gap: { type: Object, required: true },
    offerName: { type: Function, default: () => null },
    mayJudge: { type: Boolean, default: false },
});
defineEmits(['done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.markets.gap.${key}`, values);
const SIDES = ['asked', 'offered', 'could', 'against'];

const acts = computed(() => (!props.mayJudge ? [] : [
    ...(props.gap.state.value !== 'confirmed' ? [{ key: 'confirmed', label: word('confirm'), main: true, said: word('isConfirmed') }] : []),
    ...(props.gap.state.value !== 'set_aside' ? [{ key: 'set_aside', label: t('strategy.markets.market.setAside'), title: word('setAsideTitle'), reason: true, said: word('isSetAside') }] : []),
]));
const act = (key, { reason }) => center.post(`/market-gaps/${props.gap.id}/decision`, { decision: key, ...(reason ? { because: reason } : {}) });
const facts = computed(() => [
    { key: 'market', label: t('strategy.markets.form.market'), value: props.gap.market ? inLocale(props.gap.market, 'name', locale.value) : null, to: props.gap.market ? `/strategy/markets/${props.gap.market.id}` : null },
    { key: 'offer', label: t('strategy.markets.form.offer'), value: props.gap.offer ? props.offerName(props.gap.offer.key) ?? props.gap.offer.name : null },
    { key: 'found', label: word('foundBy'), value: labelOf(props.gap.found_by, locale.value), sentence: true },
    { key: 'seen', label: word('seen'), value: word('seenFrom', { from: formatDate(props.gap.first_seen_on, locale.value), to: formatDate(props.gap.last_seen_on, locale.value) }), sentence: true },
    { key: 'decided', label: word('decided'), value: props.gap.decided_by ? formatFacts([asWritten(props.gap.decided_by), formatDateTime(props.gap.decided_at, locale.value)], locale.value) : null, note: props.gap.decided_because, sentence: true },
    { key: 'note', label: t('strategy.markets.form.note'), value: props.gap.note },
]);
</script>

<template>
  <article class="gap">
    <header>
      <p>{{ labelOf(gap.kind, locale) }}</p>
      <h2><bdi>{{ inLocale(gap, 'subject', locale) }}</bdi></h2>
      <div class="gap__stands">
        <StatusChip :tone="STATE_TONES[gap.state.value]" :label="labelOf(gap.state, locale)" />
        <ConfidenceNote v-if="gap.confidence" :confidence="gap.confidence" />
        <DecisionBar :acts="acts" :act="act" @done="$emit('done')" />
      </div>
    </header>
    <div class="gap__sides">
      <section v-for="side in SIDES" :key="side">
        <h3>{{ word(side) }}</h3>
        <SaidLines v-if="gap[side].length > 0" :said="gap[side]" />
        <p v-else>{{ word(`${side}Unknown`) }}</p>
      </section>
    </div>
    <FactList :facts="facts" />
    <FormerAnswers :answers="gap.answered_before" />
    <PageSection :title="t('strategy.parts.evidence.open')"><EvidenceList :evidence="gap.evidence" /></PageSection>
  </article>
</template>

<style scoped>
.gap { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.gap header { display: grid; gap: var(--space-2); }
.gap header p, .gap__sides p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.gap h2 { margin: 0; font-size: var(--type-4); font-weight: 500; overflow-wrap: anywhere; }
.gap__stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.gap__sides { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1px; background: var(--border); border: 1px solid var(--border); border-radius: var(--radius-md); overflow: hidden; }
.gap__sides section { display: grid; align-content: start; gap: var(--space-2); padding: var(--space-4) var(--space-4); background: var(--surface); }
.gap__sides h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
@media (min-width: 720px) { .gap__sides { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>
