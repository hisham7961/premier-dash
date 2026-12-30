<script setup>
/* What people made of a recommendation. One mark a person; many of them saying "wrong" suggest that this kind is told as less sure, and somebody decides that. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const MARKS = ['useful', 'incomplete', 'irrelevant', 'wrong'];
const TONES = { useful: 'positive', incomplete: 'neutral', irrelevant: 'neutral', wrong: 'warning' };
const props = defineProps({ session: { type: Object, required: true }, wide: { type: Number, default: 6 } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const word = (key, values) => t(`strategy.board.marks.${key}`, values);
const mine = computed(() => props.session.marks.find(({ is_yours: isYours }) => isYours) ?? null);
const rows = computed(() => props.session.marks.map((one, index) => ({
    key: index, name: one.is_yours ? word('you') : asWritten(one.by?.name ?? word('somebody')), state: word(`of.${one.mark}`), tone: TONES[one.mark], quote: one.because, about: [formatDate(one.at, locale.value)],
})));
const acts = computed(() => [
    { key: 'mark', label: word(mine.value ? 'change' : 'mark'), title: word('mark'), said: word('marked'), fields: [{ key: 'mark', type: 'choice', label: word('what'), options: MARKS.map((value) => ({ value, label: word(`of.${value}`) })), required: true }, { key: 'because', type: 'long', label: word('because') }] },
    ...(mine.value ? [{ key: 'unmark', label: word('takeBack'), said: word('takenBack') }] : []),
]);
const act = (key, body) => (key === 'mark' ? center.put(`/board-sessions/${props.session.id}/mark`, body) : center.delete(`/board-sessions/${props.session.id}/mark`));
</script>

<template>
  <Tile :title="word('title')" :wide="wide"><p class="aside">{{ word('subtitle') }}</p>
    <RowList v-if="rows.length > 0" :rows="rows" />
    <NothingYet v-else :text="word('none')" />
    <div class="acts"><DecisionBar :acts="acts" :act="act" @done="emit('done')" /></div>
  </Tile>
</template>

<style scoped>
.aside { margin: calc(-1 * var(--space-2)) 0 var(--space-3); max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.acts { margin-block-start: var(--space-3); }
</style>
