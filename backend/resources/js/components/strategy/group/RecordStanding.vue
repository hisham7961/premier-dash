<script setup>
/*
 * How far a record of several companies came, who it holds and who wrote it, with what may be done about it now. On a phone only the one step on
 * from here stays with it, and the quiet ones stand under what the record says (`foot`).
 */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    record: { type: Object, required: true },
    acts: { type: Array, default: () => [] },
    act: { type: Function, required: true },
    /** The lead names the companies already. */
    named: { type: Boolean, default: false },
});
defineEmits(['done']);
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.record.${key}`, values);
const lines = computed(() => [
    { key: 'kind', value: t(`strategy.group.kinds.${props.record.kind}`) },
    props.named ? null : { key: 'companies', value: formatList(props.record.companies.map((of) => asWritten(inLocale(of, 'name', locale.value))), locale.value) },
    props.record.content.note ? { key: 'note', value: asWritten(props.record.content.note) } : null,
    { key: 'written', value: word('by', { by: asWritten(props.record.written_by ?? ''), day: formatDate(props.record.written_at, locale.value) }) },
].filter(Boolean));
</script>

<template>
  <div class="standing">
    <p class="standing__state">{{ sentenceOf(record.state_said, locale) }}</p>
    <dl><div v-for="one in lines" :key="one.key"><dt>{{ word(one.key) }}</dt><dd>{{ isolateFigures(one.value) }}</dd></div></dl>
    <div class="standing__acts"><slot /><DecisionBar v-if="acts.length > 0" :acts="acts" :act="act" @done="$emit('done')" /></div>
  </div>
</template>

<style scoped>
.standing { display: flex; flex-direction: column; gap: var(--space-5); block-size: 100%; }
.standing p { margin: 0; }
.standing__state { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); overflow-wrap: anywhere; }
.standing dl { display: grid; gap: var(--space-3); margin: 0; }
.standing dt { font-size: var(--type-1); line-height: var(--leading-body); }
.standing dd { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.standing__acts { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); margin-block-start: auto; }
</style>
