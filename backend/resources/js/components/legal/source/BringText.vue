<script setup>
/*
 * A text somebody brings to a source, as a file or as its words.
 *
 * It is kept as a copy and compared with the text on record. If it differs, the change it opened is
 * where the reader goes next.
 */
import { computed, ref, useId, watch } from 'vue';
import { useRouter } from 'vue-router';
import ActDialog from '../ActDialog.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import FileDrop from '../../ui/FileDrop.vue';
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatList } from '../../../lib/format.js';
import { said } from '../../../lib/legalDuty.js';
import { useAct } from '../../../composables/useAct.js';
import { useResource } from '../../../composables/useResource.js';
import { useUiStore } from '../../../stores/ui.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, name, name_ar }`, or null while the dialog is closed. */
    source: { type: Object, default: null },
});
const emit = defineEmits(['close', 'brought']);

const { t, locale } = useI18n();
const router = useRouter();
const { busy, refusals, run, forget } = useAct();
const id = useId();

const as = ref('file');
const file = ref(null);
const text = ref('');

/** Which kinds of file the server reads is the server's to say. */
const copies = useResource((signal) => api.copies(props.source.id, signal));
const kinds = computed(() => copies.data.value?.meta.accepted_types ?? []);

watch(() => props.source?.id, (open) => {
    as.value = 'file';
    file.value = null;
    text.value = '';
    forget();
    copies.clear();
    if (open) copies.load();
}, { immediate: true });

const ready = computed(() => (as.value === 'file' ? file.value !== null : text.value.trim() !== ''));

async function send() {
    let answer = null;
    const done = await run(async () => { answer = await api.bring(props.source.id, as.value === 'file' ? { file: file.value } : { text: text.value.trim() }); });
    if (!done) return;

    const { change_id: change, state } = answer.data;
    useUiStore().toast(change ? t('legal.source.differs') : said(state, locale.value), 'success');
    emit('brought');
    emit('close');
    if (change) router.push({ name: 'legal.change', params: { change } });
}
</script>

<template>
  <ActDialog
    :open="source !== null"
    :title="t('legal.source.bringOf', { name: asWritten(inLocale(source, 'name', locale)) })"
    :action="t('legal.source.bring')"
    :body="t('legal.source.bringBody')"
    :busy="busy"
    :missing="!ready"
    :refusals="refusals"
    @close="emit('close')"
    @done="send"
  >
    <SegmentedTabs v-model="as" :options="[{ value: 'file', label: t('legal.source.aFile') }, { value: 'words', label: t('legal.source.theWords') }]" :aria-label="t('legal.source.bringAs')" />
    <FileDrop v-if="as === 'file'" :id="id" :files="file ? [file] : []" required :accept="kinds.map((kind) => `.${kind}`).join(',')" :choose="t('legal.source.chooseFile')" :again="t('legal.source.otherFile')" :hint="kinds.length > 0 ? t('legal.source.fileKinds', { kinds: asWritten(formatList(kinds, 'en')) }) : null" @chosen="([one]) => { file = one; }" />
    <UiField v-else :label="t('legal.source.words')" :for-id="`${id}-words`" required>
      <UiTextArea :id="`${id}-words`" v-model="text" :rows="10" dir="auto" />
    </UiField>
  </ActDialog>
</template>
