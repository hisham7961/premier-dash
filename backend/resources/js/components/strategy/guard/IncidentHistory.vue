<script setup>
/* What happened with an incident so far, the newest first, with who did it and what was noted. */
import { computed } from 'vue';
import RowList from '../../legal/RowList.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incident: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const history = computed(() => props.incident.history.map((one, index) => ({
    key: index, name: isolateFigures(sentenceOf(one.said, locale.value)), quote: one.note,
    about: [isolateFigures(word(one.by ? 'by' : 'byCenter', { name: one.by, at: formatDateTime(one.at, locale.value) }))],
})));
</script>

<template>
  <RowList v-if="history.length > 0" :rows="history" bare />
  <p v-else>{{ word('historyNone') }}</p>
</template>
