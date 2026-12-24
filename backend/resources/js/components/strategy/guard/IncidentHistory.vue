<script setup>
/* The incidents that may belong together with one, and what happened with it so far, the newest first. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import RowList from '../../legal/RowList.vue';
import SeverityChip from '../SeverityChip.vue';
import { formatDateTime } from '../../../lib/format.js';
import { incidentAt } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incident: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const connected = computed(() => props.incident.connected.map((one) => ({ key: one.id, severity: one.severity, name: isolateFigures(sentenceOf(one.title, locale.value)), to: incidentAt(one.id), about: [word(one.how)] })));
const history = computed(() => props.incident.history.map((one, index) => ({
    key: index, name: isolateFigures(sentenceOf(one.said, locale.value)), quote: one.note,
    about: [isolateFigures(word(one.by ? 'by' : 'byCenter', { name: one.by, at: formatDateTime(one.at, locale.value) }))],
})));
</script>

<template>
  <CenterRegion v-if="connected.length > 0" :title="word('connected')">
    <RowList :rows="connected"><template #within="{ row }"><div><SeverityChip :severity="row.severity" /></div></template></RowList>
  </CenterRegion>
  <CenterRegion :title="word('history')" :is-empty="() => history.length === 0" :empty="word('historyNone')"><RowList :rows="history" /></CenterRegion>
</template>
