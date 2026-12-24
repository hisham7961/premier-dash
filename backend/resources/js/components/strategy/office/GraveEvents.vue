<script setup>
/* What was critical in the last two days, who took it on, and one button to do so. Taken on, nobody else is asked. */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import SeverityChip from '../SeverityChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { briefAt } from '../../../lib/strategy/office.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({ events: { type: Array, required: true } });
const emit = defineEmits(['done']);
const { t, locale } = useI18n();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.office.${key}`, values);
const when = (value) => formatDateTime(value, locale.value);

const rows = computed(() => props.events.map((one) => {
    const { acknowledged_at: at, acknowledged_by: by, is_mine: isMine } = one.marks;

    return {
        key: one.id, one, name: sentenceOf(one.said, locale.value) ?? sentenceOf(one.title, locale.value), to: briefAt(one.id), isTaken: Boolean(at),
        about: [word('brief.written', { at: when(one.made_at) }), at ? word(isMine ? 'acts.takenByYou' : 'acts.takenBy', { name: asWritten(by ?? ''), at: when(at) }) : word('acts.notTaken')],
    };
}));
const taking = ref(null);
async function take({ id }) {
    taking.value = id;
    if (!await run(() => center.post(`/office/briefs/${id}/acknowledge`, {}))) return;
    useUiStore().toast(word('acts.acknowledged'), 'success');
    emit('done');
}
</script>

<template>
  <CenterRegion :title="word('briefing.grave')" :subtitle="word('briefing.graveNote')">
    <RefusalNote :reasons="refusals" />
    <RowList :rows="rows">
      <template #aside="{ row }"><SeverityChip v-if="row.one.severity" :severity="row.one.severity" /></template>
      <template #acts="{ row }"><UiButton v-if="!row.isTaken" size="sm" variant="primary" :loading="busy && taking === row.key" :disabled="busy" :aria-label="`${word('acts.acknowledge')}: ${row.name}`" @click="take(row.one)">{{ word('acts.acknowledge') }}</UiButton></template>
    </RowList>
  </CenterRegion>
</template>
