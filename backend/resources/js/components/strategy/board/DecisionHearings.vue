<script setup>
/* The meetings of the board about one question, and what the last of them came to. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import HearingInShort from './HearingInShort.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { sessionAt, SESSION_TONES } from '../../../lib/strategy/board.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.hearings.${key}`, values);
const at = (value) => formatDateTime(value, locale.value);
const heard = computed(() => props.one.sessions.find(({ state }) => state === 'heard') ?? null);
const rows = computed(() => props.one.sessions.map((one) => ({
    key: one.id, name: word('of', { when: at(one.called_at) }), to: sessionAt(one.id), state: sentenceOf(one.state_name, locale.value), tone: SESSION_TONES[one.state],
    about: [sentenceOf(one.because_name, locale.value), one.called_by ? word('by', { name: asWritten(one.called_by.name) }) : null, one.finished_at && one.state === 'heard' ? word('until', { when: at(one.finished_at) }) : null],
})));
</script>

<template>
  <HearingInShort v-if="heard" :key="heard.id" :session="heard.id" />
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')">
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="word('none')" />
  </CenterRegion>
</template>
