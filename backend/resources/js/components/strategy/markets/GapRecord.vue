<script setup>
/*
 * One gap: what is missing and since when, as an empty place over the days, with what is asked for in it. Our word stands beside it. What
 * speaks against it stands right under the answer, so that nobody gives one and misses it; what is offered already and what we could offer
 * follow. Where nobody knows, the block has no colour.
 */
import { computed } from 'vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceList from '../EvidenceList.vue';
import FactGrid from '../../legal/FactGrid.vue';
import FormerAnswers from '../FormerAnswers.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenPlace from './OpenPlace.vue';
import PageSection from '../../PageSection.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { labelOf } from '../../../lib/strategy/markets.js';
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
const SIDES = [['offered', 'sky'], ['could', 'violet']];
const isWaiting = computed(() => props.gap.state.value === 'suggested');
const ends = computed(() => [formatDate(props.gap.first_seen_on, locale.value), formatDate(props.gap.last_seen_on, locale.value), t('strategy.markets.gap.today')]);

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
    <Gripping form="step" :rows="[150, 130]" :wide="8">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="labelOf(gap.kind, locale)" :wide="12" :grips="grips">
          <h2 class="gap__name"><bdi>{{ inLocale(gap, 'subject', locale) }}</bdi></h2>
          <div class="gap__asked"><h3>{{ word('asked') }}</h3><SaidLines v-if="gap.asked.length > 0" :said="gap.asked" /><p v-else>{{ word('askedUnknown') }}</p></div>
          <OpenPlace :from="gap.first_seen_on" :to="gap.last_seen_on" :label="word('seenFrom', { from: ends[0], to: ends[1] })" :ends="ends" />
        </Tile>
      </template>
      <template #beside="{ grips }">
        <Tile :rank="isWaiting ? 'signal' : null" :title="isWaiting ? t('strategy.markets.gaps.waits') : labelOf(gap.state, locale)" :hue="gap.state.value === 'confirmed' ? 'teal' : null" :wide="12" :grips="grips">
          <div class="gap__word">
            <p v-if="gap.decided_because"><bdi>{{ gap.decided_because }}</bdi></p>
            <ConfidenceNote v-if="gap.confidence" :confidence="gap.confidence" />
            <DecisionBar :acts="acts" :act="act" @done="$emit('done')" />
          </div>
        </Tile>
      </template>
      <Tile :title="word('against')" :hue="gap.against.length > 0 ? 'amber' : null" :level="3" :wide="12">
        <SaidLines v-if="gap.against.length > 0" :said="gap.against" />
        <p v-else>{{ word('againstUnknown') }}</p>
      </Tile>
    </Gripping>
    <div class="gap__sides">
      <Tile v-for="[side, hue] in SIDES" :key="side" :title="word(side)" :hue="gap[side].length > 0 ? hue : null" :level="3" :wide="12">
        <SaidLines v-if="gap[side].length > 0" :said="gap[side]" />
        <p v-else>{{ word(`${side}Unknown`) }}</p>
      </Tile>
    </div>
    <div class="gap__rest">
      <PageSection :title="t('strategy.parts.evidence.open')"><EvidenceList :evidence="gap.evidence" /></PageSection>
      <FactGrid :facts="facts" />
      <FormerAnswers :answers="gap.answered_before" />
    </div>
  </article>
</template>

<style scoped>
.gap { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.gap p { margin: 0; line-height: var(--leading-body); }
.gap__name { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.gap__asked { display: grid; gap: var(--space-1); margin-block-start: var(--space-3); max-inline-size: 38rem; font-size: var(--type-2); }
.gap__asked h3 { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-3); }
.gap__word { display: grid; justify-items: start; gap: var(--space-3); margin-block-start: auto; }
.gap__sides { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.gap__rest { display: grid; gap: var(--space-5); margin-block-start: var(--space-4); }
@media (min-width: 720px) { .gap__sides { grid-template-columns: repeat(2, minmax(0, 1fr)); } .gap__sides > * { grid-column: auto; } }
</style>
