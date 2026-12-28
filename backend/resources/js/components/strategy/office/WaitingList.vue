<script setup>
/* What waits for this reader over all of the center, what presses most first, with the full number of it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import SeverityChip from '../SeverityChip.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ first, count, has_more, parts_that_could_not_say }` */
    waiting: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.waiting.${key}`, values);
const day = (value) => formatDate(value, locale.value);
const rows = computed(() => props.waiting.first.map((one) => ({
    key: `${one.kind}-${one.record_id}`, name: sentenceOf(one.title, locale.value), to: one.link, severity: one.severity,
    about: [one.due_on ? word('due', { day: day(one.due_on) }) : word('since', { day: day(one.since) }), one.is_theirs === false ? word('others') : null].filter(Boolean),
})));
const couldNot = computed(() => props.waiting.parts_that_could_not_say);
const isCut = computed(() => props.waiting.count > 0 && (props.waiting.has_more || props.waiting.count > rows.value.length));
const none = computed(() => (props.waiting.has_more ? 'onlyMore' : couldNot.value > 0 ? 'noneKnown' : 'none'));
</script>

<template>
  <CenterRegion :title="word('title')">
    <RowList v-if="rows.length > 0" :rows="rows"><template #aside="{ row }"><SeverityChip :severity="row.severity" /></template></RowList>
    <NothingYet v-else :text="word(none)" />
    <p v-if="isCut" class="note">{{ isolateFigures(tn(`strategy.office.waiting.${waiting.has_more ? 'allAndMore' : 'all'}`, waiting.count, { shown: formatNumber(rows.length, { locale }) })) }}</p>
    <p v-if="couldNot > 0" class="note" role="status">{{ isolateFigures(tn('strategy.office.waiting.couldNot', couldNot)) }}</p>
  </CenterRegion>
</template>

<style scoped>
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
