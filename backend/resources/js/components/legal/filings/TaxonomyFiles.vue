<script setup>
/* The files the authority published this version of its taxonomy in, kept as they were. */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import FileChoice from '../FileChoice.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { taxonomies as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    mayChange: { type: Boolean, required: true },
    dialog: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t } = useI18n();
const rows = computed(() => props.one.files.map((file) => ({ key: file.id, name: file.path, file, about: [t(`legal.filing.taxonomies.role.${file.role}`)] })));

/* ── Adding some ───────────────────────────────────────────────────────────────────────── */

const adding = ref(false);
const files = ref([]);
const path = ref('');
const { busy, refusals, run, forget } = useAct();

function begin() {
    forget();
    [adding.value, files.value, path.value] = [true, [], ''];
}
function choose(chosen) {
    files.value = chosen;
    path.value = chosen.length === 1 ? chosen[0].name : '';
}

/** One at a time and in the order they were chosen. What was taken in before one is refused stays. */
async function send() {
    const done = await run(async () => {
        while (files.value.length > 0) {
            const [file, ...left] = files.value;
            await api.addPart(props.one.id, file, path.value.trim() || file.name);
            [files.value, path.value] = [left, ''];
        }
    });
    emit('changed');
    if (done) adding.value = false;
}

const drop = (row) => props.dialog.ask({
    title: t('legal.filing.taxonomies.removeFile'),
    action: t('legal.filing.taxonomies.removeFile'),
    body: t('legal.filing.taxonomies.removeFileBody', { file: row.name }),
    danger: true,
    send: () => api.removePart(props.one.id, row.file.id),
});
</script>

<template>
  <PageSection :title="t('legal.filing.taxonomies.files')" :subtitle="t('legal.filing.taxonomies.filesNote')">
    <template v-if="mayChange && rows.length > 0" #actions><UiButton size="sm" @click="begin">{{ t('legal.filing.taxonomies.addFiles') }}</UiButton></template>
    <RowList v-if="rows.length > 0" :rows="rows">
      <template v-if="mayChange" #acts="{ row }"><UiButton size="sm" variant="ghost" @click="drop(row)">{{ t('legal.filing.forms.remove') }}</UiButton></template>
    </RowList>
    <NothingYet v-else :text="t('legal.filing.taxonomies.noFiles')">
      <UiButton v-if="mayChange" size="sm" @click="begin">{{ t('legal.filing.taxonomies.addFiles') }}</UiButton>
    </NothingYet>

    <ActDialog :open="adding" :title="t('legal.filing.taxonomies.addFiles')" :action="t('legal.filing.taxonomies.addFiles')" :disabled="files.length === 0" :busy="busy" :refusals="refusals" @close="adding = false" @done="send">
      <FileChoice :files="files" accept=".xsd,.xml" :hint="t('legal.filing.taxonomies.addFilesHint')" @update:files="choose" />
      <UiField v-if="files.length === 1" :label="t('legal.filing.taxonomies.path')" :hint="t('legal.filing.taxonomies.pathHint')" for-id="taxonomy-path">
        <UiInput id="taxonomy-path" v-model="path" dir="ltr" />
      </UiField>
    </ActDialog>
  </PageSection>
</template>
