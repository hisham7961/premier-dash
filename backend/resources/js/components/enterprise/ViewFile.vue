<script setup>
/* A file of the answer in view: the same question, the same figures, and what is missing named in it. A long one is written by a worker. */
import { computed, ref } from 'vue';
import PlanAView from './PlanAView.vue';
import UiButton from '../UiButton.vue';
import UiSelect from '../UiSelect.vue';
import WaitedFile from '../WaitedFile.vue';
import { enterpriseViews } from '../../api/enterpriseViews.js';
import { exportsApi } from '../../api/endpoints.js';
import { tokenOf } from '../../lib/download.js';
import { refusalsOf } from '../../lib/refusals.js';
import { useAuthStore } from '../../stores/auth.js';
import { useDownload } from '../../composables/useDownload.js';
import { useI18n } from '../../i18n/index.js';
import { useUiStore } from '../../stores/ui.js';
import { useWaitedFile } from '../../composables/useWaitedFile.js';

const props = defineProps({
    told: { type: Object, required: true },
    asked: { type: Object, required: true },
});
const { t, locale } = useI18n();
const { waited, ready } = useWaitedFile();
const { download } = useDownload();
const isBusy = ref(false);
const format = ref('pdf');
/** Planned files stand among those of the reports, where they are paused and taken away. */
const mayPlan = computed(() => !useAuthStore().closedPartOf('reports', 'schedules'));
const FORMATS = ['pdf', 'xlsx', 'csv'];

async function make() {
    isBusy.value = true;
    try {
        const { page: _page, size: _size, ...question } = props.asked;
        const file = await ready(await enterpriseViews.file(props.told.view.key, { ...question, format: format.value, locale: locale.value }));
        if (file) await download(() => exportsApi.download(tokenOf(file.download_url)), `${props.told.view.key.replace('.', '-')}-${props.told.asked.days.start}-${props.told.asked.days.end}.${file.format}`);
    } catch (error) {
        useUiStore().toast(refusalsOf(error, t, locale.value)[0], 'danger');
    } finally {
        isBusy.value = false;
    }
}
</script>

<template>
  <div class="file">
    <div class="file__choice">
      <UiSelect v-model="format" :aria-label="t('enterprise.ground.fileKind')" :options="FORMATS.map((value) => ({ value, label: t(`enterprise.ground.format.${value}`) }))" />
      <UiButton :loading="isBusy" @click="make">{{ t('enterprise.ground.file') }}</UiButton>
      <PlanAView v-if="mayPlan" :told="told" :asked="asked" :formats="FORMATS" />
    </div>
    <WaitedFile v-if="waited" :file="waited" />
  </div>
</template>

<style scoped>
.file { display: grid; gap: var(--space-2); }
.file__choice { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.file__choice > :first-child { flex: none; width: 96px; }
</style>
