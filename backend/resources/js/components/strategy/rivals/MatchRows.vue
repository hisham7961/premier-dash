<script setup>
/* An offer of ours and an item of theirs: whether they are the same, what speaks for and against it, and who looked at it. A person decides, and what they said is not taken back by the reckoning. */
import { computed } from 'vue';
import ConfidenceNote from '../ConfidenceNote.vue';
import DecisionBar from '../DecisionBar.vue';
import RowList from '../../legal/RowList.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { inTheWayOfThePage, labelOf, MATCH_TONES } from '../../../lib/strategy/rivals.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ matches: { type: Array, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.rivals.match.${key}`, values);

const rows = computed(() => props.matches.map((one) => ({
    key: one.id, one, name: inTheWayOfThePage(word('pair', { ours: asWritten(one.offer_name), theirs: asWritten(one.item.name) }), locale.value), to: `/strategy/competitors/${one.item.party_id}?tab=items&item=${one.item.id}`,
    about: [
        one.look_again ? sentenceOf(one.look_again, locale.value) : null,
        word('of', { who: asWritten(one.item.party) }),
        sentencesOf(one.basis, locale.value).join(' '),
        one.against.length > 0 ? word('against', { why: sentencesOf(one.against, locale.value).join(' ') }) : null,
        one.decided_by ? word('decided', { name: asWritten(one.decided_by), day: formatDate(one.decided_at, locale.value) }) : null,
        // What was decided of one who turned out to be the same, where that was another answer or another person's.
        ...(one.also_said ?? []).map((other) => word('alsoSaid', { what: labelOf(other, locale.value), name: asWritten(other.by ?? word('somebody')), day: formatDate(other.at, locale.value), why: other.because ? asWritten(other.because) : '' }).trim()),
    ],
    quote: one.decided_because,
})));
const actsOn = (one) => (!auth.can('strategy.evaluate_sources') ? [] : [
    one.verdict.value === 'exact' && one.state.value === 'confirmed' && !one.look_again ? null : { key: 'exact', label: word('exact'), main: one.state.value === 'suggested' && one.verdict.value === 'exact' },
    one.verdict.value === 'substitute' && one.state.value === 'confirmed' && !one.look_again ? null : { key: 'substitute', label: word('substitute'), main: one.state.value === 'suggested' && one.verdict.value === 'substitute' },
    one.state.value === 'refused' ? null : { key: 'refused', label: word('refuse'), title: word('refuseTitle'), body: word('refuseNote'), reason: true, danger: true },
].filter(Boolean));
const act = (one) => (verdict, { reason }) => center.put('/rival-matches', { offer: one.offer_key, item: one.item.id, verdict, ...(reason ? { because: reason } : {}) });
</script>

<template>
  <RowList :rows="rows">
    <template #within="{ row }">
      <div class="chips"><StatusChip :label="labelOf(row.one.verdict, locale)" /><StatusChip :tone="row.one.look_again ? 'warning' : MATCH_TONES[row.one.state.value]" :label="labelOf(row.one.state, locale)" /></div>
      <ConfidenceNote v-if="row.one.state.value === 'suggested'" :confidence="{ ...row.one.confidence, because: [] }" />
    </template>
    <template #acts="{ row }"><DecisionBar :acts="actsOn(row.one)" :act="act(row.one)" @done="emit('done')" /></template>
  </RowList>
</template>

<style scoped>
.chips { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block: var(--space-2) var(--space-1); }
</style>
