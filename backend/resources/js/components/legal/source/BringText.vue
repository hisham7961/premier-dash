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
import UiField from '../../UiField.vue';
import UiTextArea from '../../UiTextArea.vue';
import { legalSources as api } from '../../../api/endpoints.js';
import { isolateFigures } from '../../figureText.js';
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
    :disabled="!ready"
    :refusals="refusals"
    @close="emit('close')"
    @done="send"
  >
    <SegmentedTabs v-model="as" :options="[{ value: 'file', label: t('legal.source.aFile') }, { value: 'words', label: t('legal.source.theWords') }]" :aria-label="t('legal.source.bringAs')" />
    <div v-if="as === 'file'" class="file">
      <input :id="id" type="file" class="file__input" :accept="kinds.map((kind) => `.${kind}`).join(',')" :aria-describedby="`${id}-kinds`" @change="file = $event.target.files?.[0] ?? file" />
      <label :for="id" class="file__choose">{{ t(file ? 'legal.source.otherFile' : 'legal.source.chooseFile') }}</label>
      <p v-if="file" class="file__name"><bdi>{{ file.name }}</bdi></p>
      <p v-if="kinds.length > 0" :id="`${id}-kinds`" class="file__kinds">{{ isolateFigures(t('legal.source.fileKinds', { kinds: asWritten(formatList(kinds, 'en')) })) }}</p>
    </div>
    <UiField v-else :label="t('legal.source.words')" :for-id="`${id}-words`" required>
      <UiTextArea :id="`${id}-words`" v-model="text" :rows="10" dir="auto" />
    </UiField>
  </ActDialog>
</template>

<style scoped>
.file {
    position: relative;
    display: grid;
    justify-items: start;
    gap: var(--space-2);
    padding: var(--space-4);
    background: var(--surface-sunken);
    border: 1px dashed var(--border-control);
    border-radius: var(--radius-md);
}
.file__input { position: absolute; width: 1px; height: 1px; opacity: 0; }
.file__choose {
    display: inline-flex;
    align-items: center;
    min-height: 36px;
    padding: 0 var(--space-4);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text);
    background: var(--surface);
    border: 1px solid var(--border-strong);
    border-radius: var(--radius-md);
    cursor: pointer;
}
.file__choose:hover { background: var(--surface-raised); }
.file__input:focus-visible + .file__choose { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.file p { margin: 0; line-height: var(--leading-body); }
.file__name { font-size: var(--type-1); font-weight: 500; overflow-wrap: anywhere; }
.file__kinds { font-size: var(--type-1); color: var(--text-muted); }
</style>
