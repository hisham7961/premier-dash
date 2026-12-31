<script setup>
/* The version of a paper that is in view, to take along as a file. In a hand both files stand behind one mark, on the row of the way back. */
import { useI18n } from '../../../i18n/index.js';
import { computed } from 'vue';
import DropMenu from '../../ui/DropMenu.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { exportsApi } from '../../../api/endpoints.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDownload } from '../../../composables/useDownload.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({ paper: { type: Object, required: true } });
const { t } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { fetching, download } = useDownload();
const narrow = useNarrow('row');
const word = (key) => t(`strategy.chances.paper.versions.${key}`);
const mayTake = computed(() => auth.can('strategy.export') && auth.can('reports.export'));
const take = (format) => download(async () => {
    const { data } = await center.post(`/opportunities/papers/${props.paper.id}/versions/${props.paper.shown.version}/export`, { format });

    return exportsApi.download(data.download_url.split('/').at(-1));
}, `${props.paper.name}.${format}`, format);
</script>

<template>
  <DropMenu v-if="mayTake && narrow" look="round" :label="t('strategy.office.brief.acts.takeAlong')">
    <template #opener><UiIcon name="exports" :size="20" /></template>
    <template #default="{ close }"><button v-for="format in ['pdf', 'xlsx']" :key="format" type="button" :disabled="fetching !== null" @click="close(); take(format)">{{ word(`as.${format}`) }}</button></template>
  </DropMenu>
  <template v-else-if="mayTake"><UiButton v-for="format in ['pdf', 'xlsx']" :key="format" :loading="fetching === format" @click="take(format)">{{ word(`as.${format}`) }}</UiButton></template>
</template>
