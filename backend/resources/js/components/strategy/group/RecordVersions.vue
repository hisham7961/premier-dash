<script setup>
/* Every state a record was in, newest first, with who changed it and why. Asked for when somebody opens it. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { toneOf } from '../../../lib/strategy/group.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyResource } from '../../../composables/useStrategyView.js';

const props = defineProps({ record: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.group.versions.${key}`, values);
const versions = useStrategyResource((ask) => ask(`/records/${props.record.id}/versions`), { also: () => [props.record.id, props.record.version] });
const rows = computed(() => (versions.data.value?.data ?? []).map((one) => ({
    key: one.version, name: word('is', { n: formatNumber(one.version, { locale: locale.value }) }), quote: one.because,
    about: [one.name === props.record.name ? null : word('called', { name: asWritten(one.name) }), one.by ? word('by', { by: asWritten(one.by), when: formatDateTime(one.at, locale.value) }) : formatDateTime(one.at, locale.value)],
    state: sentenceOf(one.state_said, locale.value), tone: toneOf(one.state),
})));
</script>

<template><CenterRegion :title="word('title')" :resource="versions"><RowList :rows="rows" /></CenterRegion></template>
