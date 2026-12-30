<script setup>
/* The files an authority published with this version, kept as they were: of its taxonomy, or the schema a layout is held against. */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import FileChoice from '../FileChoice.vue';
import NothingYet from '../NothingYet.vue';
import Sheet from '../../layout/Sheet.vue';
import SheetPart from '../../layout/SheetPart.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { filingLayouts, taxonomies } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `taxonomies` or `layouts`. */
    kind: { type: String, required: true },
    one: { type: Object, required: true },
    mayChange: { type: Boolean, required: true },
    dialog: { type: Object, required: true },
});
const emit = defineEmits(['changed']);

const { t } = useI18n();
const api = { taxonomies, layouts: filingLayouts }[props.kind];
/** What such a file is to a taxonomy. A schema is made of files that are all alike. */
const roleOf = (file) => (file.role ? t(`legal.filing.taxonomies.role.${file.role}`) : null);
const rows = computed(() => props.one.files.map((file) => ({ key: file.id, name: file.path, file, about: [roleOf(file)] })));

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
    title: t('legal.filing.published.removeFile'),
    action: t('legal.filing.published.removeFile'),
    body: t('legal.filing.published.removeFileBody', { file: row.name }),
    danger: true,
    send: () => api.removePart(props.one.id, row.file.id),
});
</script>

<template>
  <Sheet :title="t(`legal.filing.${kind}.files`)" :notes="[t(`legal.filing.${kind}.filesNote`)]">
    <template v-if="mayChange && rows.length > 0" #acts><UiButton size="sm" @click="begin">{{ t('legal.filing.published.addFiles') }}</UiButton></template>
    <SheetPart>
    <RowList bare v-if="rows.length > 0" :rows="rows">
      <template v-if="mayChange" #acts="{ row }"><UiButton size="sm" variant="ghost" @click="drop(row)">{{ t('legal.filing.forms.remove') }}</UiButton></template>
    </RowList>
    <NothingYet v-else :text="t(`legal.filing.${kind}.noFiles`)">
      <UiButton v-if="mayChange" size="sm" @click="begin">{{ t('legal.filing.published.addFiles') }}</UiButton>
    </NothingYet>

    <ActDialog :open="adding" :title="t('legal.filing.published.addFiles')" :action="t('legal.filing.published.addFiles')" :missing="files.length === 0" :busy="busy" :refusals="refusals" @close="adding = false" @done="send">
      <FileChoice :files="files" required accept=".xsd,.xml" :hint="t(`legal.filing.${kind}.addFilesHint`)" @update:files="choose" />
      <UiField v-if="files.length === 1" :label="t('legal.filing.published.path')" :hint="t('legal.filing.published.pathHint')" for-id="published-path">
        <UiInput id="published-path" v-model="path" dir="ltr" />
      </UiField>
    </ActDialog>
    </SheetPart>
  </Sheet>
</template>
