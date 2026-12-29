<script setup>
/*
 * Adding a paper, or a newer version of one. The file is enough: what it is and what it says are
 * read from it and wait for a person.
 */
import { computed, ref, watch } from 'vue';
import ActDialog from '../ActDialog.vue';
import DocumentFields from './DocumentFields.vue';
import FilePicker from './FilePicker.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { legal as api } from '../../../api/endpoints.js';
import { useAct } from '../../../composables/useAct.js';
import { documentForm, isTooLarge } from '../../../lib/documentUpload.js';
import { titleOf } from '../../../lib/legalWords.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    entity: { type: Number, default: null },
    /** The paper this one takes the place of. */
    replaces: { type: Object, default: null },
});
const emit = defineEmits(['close', 'added']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const { busy, refusals, error, run, forget } = useAct();

const file = ref(null);
const unusable = ref(null);
const fields = ref({});

/** A newer version is the same paper: what is already known about it does not have to be said again. */
const known = () => Object.fromEntries(['classification', 'title', 'title_ar', 'jurisdiction_id', 'authority_id']
    .map((name) => [name, props.replaces?.[name] ?? '']));

watch(() => props.open, (open) => {
    if (!open) return;
    words.ensure('documents');
    file.value = null;
    unusable.value = null;
    fields.value = known();
    forget();
}, { immediate: true });

const already = computed(() => (error.value?.status === 409 ? error.value.payload?.same_file_as ?? [] : []));

function pick(chosen) {
    file.value = chosen;
    forget();
    unusable.value = isTooLarge(chosen, words.read('documents')) ? t('legal.document.upload.tooLarge') : null;
}

async function add(again = false) {
    if (!file.value) {
        unusable.value = t('legal.document.upload.none');

        return;
    }

    await run(async () => {
        const { data } = await api.addDocument(props.entity, documentForm(file.value, {
            ...fields.value,
            // A day somebody types is their word for it, and is recorded as that.
            expiry_provenance: fields.value.expires_on ? 'asserted' : null,
            supersedes_id: props.replaces?.id,
            allow_duplicate: again,
        }));

        emit('added', data);
    });
}
</script>

<template>
  <ActDialog
    :open="open"
    :title="t(replaces ? 'legal.document.upload.newer' : 'legal.document.add')"
    :action="t('legal.document.upload.save')"
    :busy="busy"
    :refusals="already.length > 0 ? [] : refusals"
    :disabled="unusable !== null && file !== null"
    @close="emit('close')"
    @done="add()"
  >
    <FilePicker :file="file" :error="unusable" @update:file="pick" />
    <p v-if="busy" class="note" role="status">{{ t('legal.document.upload.saving') }}</p>
    <p v-else class="note">{{ t('legal.document.upload.enough') }}</p>

    <div v-if="already.length > 0" class="already" role="alert">
      <p class="already__title">{{ t('legal.document.upload.duplicate') }}</p>
      <ul>
        <li v-for="other in already" :key="other.id">
          <bdi>{{ titleOf(other, locale) ?? t('legal.document.nameWithheld') }}</bdi>
          <OpenableLink :to="{ name: 'legal.document', params: { document: other.id }, query: { entity } }" @click="emit('close')">{{ t('legal.document.upload.open') }}</OpenableLink>
        </li>
      </ul>
      <UiButton size="sm" :loading="busy" @click="add(true)">{{ t('legal.document.upload.anyway') }}</UiButton>
    </div>

    <details class="more">
      <summary>{{ t('legal.document.upload.more') }}</summary>
      <DocumentFields v-model="fields" class="more__fields" :any-kind="t('legal.document.upload.kindFromFile')" />
    </details>
  </ActDialog>
</template>

<style scoped>
.note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.already {
    display: grid;
    justify-items: start;
    gap: var(--space-2);
    padding: var(--space-3) var(--space-4);
    font-size: var(--type-1);
    background: var(--warning-tint);
    border: 1px solid color-mix(in srgb, var(--warning) 28%, transparent);
    border-radius: var(--radius-md);
}
.already__title { margin: 0; font-weight: var(--weight-word); }
.already ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.already li { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-3); }
.already a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.more { font-size: var(--type-1); }
.more summary { padding-block: var(--space-1); font-weight: var(--weight-word); color: var(--text-muted); cursor: pointer; }
.more summary:hover { color: var(--text); }
.more__fields { padding-block-start: var(--space-3); }
</style>
