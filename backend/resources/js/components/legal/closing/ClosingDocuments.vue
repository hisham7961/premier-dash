<script setup>
/* The documents one closing rests on, and which step each is for. */
import { computed, ref } from 'vue';
import ActDialog from '../ActDialog.vue';
import FileChoice from '../FileChoice.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { closing as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { useCompanyResource } from '../../../composables/useLegalScope.js';
import { useDownload } from '../../../composables/useDownload.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { fileSize } from '../../../lib/closing.js';
import { formatDate } from '../../../lib/format.js';
import { useUiStore } from '../../../stores/ui.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const { fetching, download } = useDownload();

const list = useCompanyResource((signal) => api.documents(props.one.id, signal), () => props.one.id);
const steps = computed(() => props.one.readiness.checklist.items);
const step = (key) => (key ? inLocale(steps.value.find((item) => item.key === key), 'label', locale.value) ?? key : t('legal.closing.documents.anyStep'));

const rows = computed(() => (list.data.value?.data ?? []).map((row) => ({
    key: row.id,
    row,
    name: row.withheld ? t('legal.closing.documents.withheld') : row.name,
    about: [
        step(row.item_key),
        row.set_aside && t('legal.closing.documents.setAside'),
        row.awaits_a_scan && t('legal.closing.documents.waits'),
        !row.withheld && t('legal.closing.documents.about', { size: fileSize(row.bytes, locale.value), name: asWritten(row.attached_by), date: formatDate(row.attached_at, locale.value) }),
    ],
})));

/* ── Attaching one ─────────────────────────────────────────────────────────────────────── */

const { busy, refusals, run, forget } = useAct();
const attaching = ref(false);
const file = ref(null);
const chosen = ref('');
const options = computed(() => [{ value: '', label: t('legal.closing.documents.anyStep') }, ...steps.value.map((item) => ({ value: item.key, label: inLocale(item, 'label', locale.value) }))]);

function start() {
    forget();
    [file.value, chosen.value, attaching.value] = [null, '', true];
}

async function attach() {
    if (!await run(() => api.attach(props.one.id, file.value, chosen.value))) return;
    attaching.value = false;
    useUiStore().toast(t('legal.closing.documents.said'), 'success');
    list.load();
}

const remove = (row) => ({
    title: t('legal.closing.documents.removeTitle'),
    action: t('legal.closing.documents.remove'),
    body: t('legal.closing.documents.removeBody'),
    danger: true,
    send: () => api.detach(row.id),
    after: () => list.load(),
});
</script>

<template>
  <PageSection :title="t('legal.closing.documents.title')">
    <template v-if="one.may.work && rows.length > 0" #actions><UiButton variant="secondary" size="sm" @click="start">{{ t('legal.closing.documents.attach') }}</UiButton></template>
    <ResourceState :resource="list" :rows="3">
      <NothingYet v-if="rows.length === 0" :text="t('legal.closing.documents.none')">
        <UiButton v-if="one.may.work" variant="secondary" size="sm" @click="start">{{ t('legal.closing.documents.attach') }}</UiButton>
      </NothingYet>
      <RowList v-else :rows="rows">
        <template #acts="{ row: { row } }">
          <template v-if="!row.withheld">
            <UiButton v-if="!row.set_aside && !row.awaits_a_scan" variant="secondary" size="sm" :loading="fetching === `document:${row.id}`" @click="download(() => api.document(row.id), row.name, `document:${row.id}`)">{{ t('legal.closing.documents.download') }}</UiButton>
            <UiButton v-if="one.may.work" variant="ghost" size="sm" @click="dialog.ask(remove(row))">{{ t('legal.closing.documents.remove') }}</UiButton>
          </template>
        </template>
      </RowList>
    </ResourceState>

    <ActDialog :open="attaching" :title="t('legal.closing.documents.attach')" :action="t('legal.closing.documents.attach')" :disabled="file === null" :busy="busy" :refusals="refusals" @close="attaching = false" @done="attach">
      <FileChoice v-model:file="file" />
      <UiField :label="t('legal.closing.documents.step')" for-id="closing-step"><UiSelect id="closing-step" v-model="chosen" :options="options" /></UiField>
    </ActDialog>
  </PageSection>
</template>
