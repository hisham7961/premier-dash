<script setup>
/* What is not known enough yet becomes a task for somebody, and no prediction. */
import { computed } from 'vue';
import DecisionBar from '../DecisionBar.vue';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ outlook: { type: Object, required: true } });
defineEmits(['done']);
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const word = (key) => t(`strategy.rivals.ahead.watch.${key}`);
const acts = computed(() => (auth.can('strategy.prepare') ? [{ key: 'watch', label: word('act'), title: sentenceOf(props.outlook.said, locale.value), body: word('note'), said: word('done'), fields: [{ key: 'until', type: 'date', label: word('until'), hint: word('untilHint') }] }] : []));
</script>

<template>
  <DecisionBar :acts="acts" :act="(key, body) => center.post(`/rival-outlooks/${outlook.id}/watch`, body)" @done="$emit('done')" />
</template>
