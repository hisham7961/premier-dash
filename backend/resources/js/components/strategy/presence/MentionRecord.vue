<script setup>
/*
 * One page of somebody else that names us: what was seen, how strong that is, and what a person can do next.
 * Whose right it is stands with the compliance center. Nobody is written to, and nothing is asked to be taken down.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import DecisionBar from '../DecisionBar.vue';
import EvidenceList from '../EvidenceList.vue';
import FormerAnswers from '../FormerAnswers.vue';
import FactList from '../../legal/FactList.vue';
import LawLink from '../LawLink.vue';
import OpenedRecord from '../know/OpenedRecord.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import WebLink from './WebLink.vue';
import { NATURE_TONES, RECORD_TONES, STRENGTH_TONES, calledOf, dayOf, figureOf, labelOf, ratingOf } from '../../../lib/strategy/presence.js';
import { countryName, languageName } from '../../../lib/countries.js';
import { formatList } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ id: { type: Number, required: true } });
const emit = defineEmits(['back']);
const { t, tn, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.presence.mentions.${key}`, values);
const day = (value) => dayOf(value, locale.value);
const mention = useStrategyResource((ask) => ask(`/presence/mentions/${props.id}`), { also: () => props.id });
const evidence = useStrategyResource((ask) => ask('/presence/evidence', { of: 'mention', id: props.id }), { also: () => props.id });
const one = computed(() => mention.data.value?.data ?? null);
const may = computed(() => useAuthStore().can('strategy.evaluate_sources'));
const isShop = computed(() => one.value.kind.value === 'shop');

const foundBy = computed(() => ({ search: word('bySearch'), research: word('byResearch') }[one.value.found_by] ?? (one.value.added_by ? word('byPersonOf', { name: one.value.added_by }) : word('byPerson'))));
const facts = computed(() => [
    { key: 'names', label: word('names'), value: formatList(calledOf(one.value.names, mention.data.value.meta?.called, locale.value), locale.value) || null, sentence: true },
    { key: 'concerns', label: word('concerns'), value: formatList(one.value.concerns.map((theme) => labelOf(theme, locale.value)), locale.value) || null, sentence: true },
    { key: 'rating', label: word('rating'), value: ratingOf(one.value.rating, { t, tn, locale: locale.value }), sentence: true },
    { key: 'price', label: word('asked'), value: one.value.price ? figureOf({ value: one.value.price.amount, currency: one.value.price.currency }, locale.value) : null },
    { key: 'country', label: t('strategy.presence.findings.country'), value: countryName(one.value.country, locale.value), sentence: true },
    { key: 'language', label: t('strategy.presence.advice.language'), value: languageName(one.value.language, locale.value), sentence: true },
    { key: 'published', label: word('published'), value: day(one.value.published_on) ?? t('strategy.presence.notKnown'), sentence: true },
    { key: 'first', label: t('strategy.presence.first'), value: day(one.value.first_seen_on), sentence: true },
    { key: 'last', label: t('strategy.presence.last'), value: day(one.value.last_seen_on), sentence: true },
    { key: 'found', label: word('foundBy'), value: foundBy.value, sentence: true },
    { key: 'party', label: word('party'), value: one.value.party ? inLocale(one.value.party, 'name', locale.value) : null },
]);
const acts = computed(() => {
    if (!may.value) return [];
    const isOpen = one.value.state.value === 'open';

    return [
        isOpen && { key: 'looked_at', label: word('done'), title: word('doneTitle'), main: true, said: word('isDone'), fields: [{ key: 'because', type: 'long', label: word('note') }] },
        isShop.value && one.value.party === null && { key: 'party', label: word('toParty'), body: word('toPartyBody'), said: word('isParty'), fields: [{ key: 'name', type: 'text', label: word('partyName'), required: true }] },
        isOpen && { key: 'set_aside', label: word('setAside'), title: word('setAsideTitle'), body: word('setAsideBody'), reason: true, said: word('wasSetAside') },
        !isOpen && { key: 'open', label: word('openAgain'), said: word('isOpen') },
    ].filter(Boolean);
});
const act = (key, { reason, ...body }) => (key === 'party'
    ? center.post(`/presence/mentions/${props.id}/party`, body)
    : center.post(`/presence/mentions/${props.id}/decision`, { state: key, ...body, ...(reason ? { because: reason } : {}) }));
</script>

<template>
  <OpenedRecord :resource="mention" :back="word('back')" @back="emit('back')">
    <section class="mention">
      <h2><bdi>{{ one.title ?? one.host }}</bdi></h2>
      <div class="chips">
        <StatusChip :tone="NATURE_TONES[one.nature.value]" :label="labelOf(one.nature, locale)" />
        <StatusChip v-if="one.issue" :tone="STRENGTH_TONES[one.strength.value]" :label="labelOf(one.strength, locale)" />
        <StatusChip v-if="one.state.value !== 'open'" :tone="RECORD_TONES[one.state.value]" :label="labelOf(one.state, locale)" />
        <span>{{ labelOf(one.kind, locale) }}</span>
        <WebLink :address="one.address" />
      </div>
      <p v-if="one.decided_by && one.state.value !== 'open'" class="said">{{ t('strategy.presence.decidedBy', { state: labelOf(one.state, locale), name: one.decided_by, day: day(one.decided_at) }) }}</p>
      <p v-if="one.because" class="said"><bdi>{{ one.because }}</bdi></p>
      <FormerAnswers :answers="one.answered_before" />
    </section>
    <CenterRegion :title="one.issue ? labelOf(one.issue, locale) : word('signs')">
      <SaidLines v-if="one.signs.length > 0" :said="one.signs" :title="one.issue ? word('signs') : null" />
      <p v-else class="said">{{ word('noSigns') }}</p>
      <SaidLines class="next" :said="one.next_step" :title="word('next')" />
      <DecisionBar class="next" :acts="acts" :act="act" @done="mention.load()" />
    </CenterRegion>
    <LawLink v-if="one.asks_the_law || one.law_link" :link="one.law_link" :may="may" :keep="(link) => center.put(`/presence/mentions/${id}/law-link`, { link })" @done="mention.load()" />
    <CenterRegion :title="word('about')"><FactList :facts="facts" /></CenterRegion>
    <CenterRegion framed :title="word('evidence')" :resource="evidence"><template #default="{ answer }"><EvidenceList class="inside" :evidence="answer.data" /></template></CenterRegion>
  </OpenedRecord>
</template>

<style scoped>
.mention { display: grid; gap: var(--space-2); min-width: 0; }
.mention h2 { margin: 0; font-size: var(--type-4); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.chips { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); font-size: var(--type-1); color: var(--text-muted); }
.said { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.next { margin-block-start: var(--space-3); }
.inside { padding: var(--space-4) var(--space-5); }
@media (max-width: 640px) { .inside { padding: 0; } }
</style>
