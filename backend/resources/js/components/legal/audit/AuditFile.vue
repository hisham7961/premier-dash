<script setup>
/* One company's findings as a file, made by the server and kept in the reader's export history. */
import { computed, reactive, useId, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { audit as api, exportsApi } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useLegalEntity } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { saveResponse, tokenOf } from '../../../lib/download.js';
import { useUiStore } from '../../../stores/ui.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    companyId: { type: Number, required: true },
});
const emit = defineEmits(['close']);

const { t } = useI18n();
const { entityId } = useLegalEntity();
const ui = useUiStore();
const { busy, refusals, error, run, forget } = useAct();
const id = useId();

const file = reactive({ state: 'open', format: 'xlsx' });
const choices = (key, values) => values.map((value) => ({ value, label: t(`${key}.${value}`) }));
const states = computed(() => choices('legal.audit.state', ['open', 'explained', 'gone']));
const formats = computed(() => choices('legal.audit.file', ['xlsx', 'csv', 'pdf']));

watch(() => props.open, forget);

const reasons = computed(() => (error.value?.payload?.error === 'pdf_unavailable' ? [t('legal.audit.file.noPdf')] : refusals.value));

async function save() {
    const saved = await run(async () => {
        const made = await api.makeFile(entityId.value, { company_id: props.companyId, ...file });
        const token = tokenOf(made.data.download_url);

        if (token === null) throw Object.assign(new Error(), { payload: { message: t('legal.audit.file.failed'), message_ar: t('legal.audit.file.failed') } });

        await saveResponse(await exportsApi.download(token), `audit-findings.${file.format}`);
    });

    if (saved) {
        ui.toast(t('legal.audit.file.done'), 'success');
        emit('close');
    }
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t('legal.audit.file.title')"
    :body="t('legal.audit.file.body')"
    :action="t('legal.audit.file.action')"
    :busy="busy"
    :refusals="reasons"
    @close="emit('close')"
    @done="save"
  >
    <UiField :label="t('legal.audit.file.which')" :for-id="`${id}-state`">
      <UiSelect :id="`${id}-state`" v-model="file.state" :options="states" />
    </UiField>
    <UiField :label="t('legal.audit.file.format')" :for-id="`${id}-format`">
      <UiSelect :id="`${id}-format`" v-model="file.format" :options="formats" />
    </UiField>
  </ActDialog>
</template>
