<script setup>
/* Every step an opportunity took, the newest first, with who took it, why, and what was answered. Nothing in it is changed afterwards. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FirstFew from '../../FirstFew.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { labelOf, MOVE_TONES, sumOf } from '../../../lib/strategy/chances.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.history.${key}`, values);
const rows = computed(() => props.one.moves.map((move) => ({
    key: move.id, tone: MOVE_TONES[move.state.value], state: move.state.value === 'made' ? null : labelOf(move.state, locale.value), quote: move.because,
    name: move.kind.value === 'mandate' || !move.from || move.from.value === move.to.value ? labelOf(move.kind.value === 'step' ? move.to : move.kind, locale.value) : word('fromTo', { from: labelOf(move.from, locale.value), to: labelOf(move.to, locale.value) }),
    about: [
        word(move.by ? 'by' : 'byCenter', { name: move.by ? asWritten(move.by) : null, when: formatDateTime(move.at, locale.value) }), sentenceOf(move.said, locale.value),
        move.budget ? word('budget', { sum: sumOf(move.budget, locale.value) }) : null, move.is_outside ? word('outside') : null,
        move.person ? word('person', { name: asWritten(move.person.name) }) : null, move.due_on ? word('due', { day: formatDate(move.due_on, locale.value) }) : null,
        move.evidence_id ? word('withEvidence') : null,
        move.answered_by ? word('answered', { name: asWritten(move.answered_by), when: formatDateTime(move.answered_at, locale.value) }) : null,
        move.round > 1 ? word('round', { n: formatNumber(move.round, { locale: locale.value }) }) : null,
    ],
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <FirstFew v-if="rows.length > 0" v-slot="{ rows: shown }" :rows="rows" :most="12"><RowList :rows="shown" /></FirstFew>
    <NothingYet v-else :text="word('none')" />
  </CenterRegion>
</template>
