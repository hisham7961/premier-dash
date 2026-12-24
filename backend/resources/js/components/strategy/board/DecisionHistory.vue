<script setup>
/* What happened to a question, the latest first, with who did it and what they said. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FirstFew from '../../FirstFew.vue';
import RowList from '../../legal/RowList.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ steps: { type: Array, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.history.${key}`, values);
const rows = computed(() => props.steps.map((one, index) => ({
    key: index, name: sentenceOf(one.said, locale.value), quote: one.note,
    about: [word('by', { who: one.by ? asWritten(one.by.name) : word('itself'), when: formatDateTime(one.at, locale.value) }), one.version ? t('strategy.board.versions.of', { n: one.version }) : null],
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('subtitle')"><FirstFew :rows="rows" :most="15"><template #default="{ rows: some }"><RowList :rows="some" /></template></FirstFew></CenterRegion>
</template>
