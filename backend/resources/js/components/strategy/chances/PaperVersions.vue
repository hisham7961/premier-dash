<script setup>
/* The versions of a paper, none of them changed after it was written, and the one in view to take along as a file. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import RowList from '../../legal/RowList.vue';
import UiButton from '../../UiButton.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { exportsApi } from '../../../api/endpoints.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { labelOf, REVIEW_TONES } from '../../../lib/strategy/chances.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDownload } from '../../../composables/useDownload.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ paper: { type: Object, required: true } });
const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { fetching, download } = useDownload();
const word = (key, values) => t(`strategy.chances.paper.versions.${key}`, values);
const number = (value) => formatNumber(value, { locale: locale.value });
const rows = computed(() => props.paper.versions.map((one) => ({
    key: one.version, name: word('one', { n: number(one.version) }), state: labelOf(one.review, locale.value), tone: REVIEW_TONES[one.review?.value],
    to: one.version === props.paper.shown.version ? null : `/strategy/papers/${props.paper.id}?version=${one.version}`,
    about: [word(one.by ? 'by' : 'on', { name: one.by ? asWritten(one.by) : null, when: formatDateTime(one.written_on, locale.value) }), one.version === props.paper.shown.version ? word('shown') : null],
})));
const mayTake = computed(() => auth.can('strategy.export') && auth.can('reports.export'));
const take = (format) => download(async () => {
    const { data } = await center.post(`/opportunities/papers/${props.paper.id}/versions/${props.paper.shown.version}/export`, { format });

    return exportsApi.download(data.download_url.split('/').at(-1));
}, `${props.paper.name}.${format}`, format);
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <template v-if="mayTake" #actions><UiButton v-for="format in ['pdf', 'xlsx']" :key="format" size="sm" :loading="fetching === format" @click="take(format)">{{ word(`as.${format}`) }}</UiButton></template>
    <RowList :rows="rows" />
  </CenterRegion>
</template>
