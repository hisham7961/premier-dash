<script setup>
/*
 * What shows that something happened to a letter, or that work was done: a paper, one already on file,
 * or a receipt number with who issued it and when.
 */
import { computed, ref, useId } from 'vue';
import DocumentChoice from '../documents/DocumentChoice.vue';
import FilePicker from '../documents/FilePicker.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import { isTooLarge } from '../../../lib/documentUpload.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `noProof()` to begin with. */
    modelValue: { type: Object, required: true },
    entity: { type: Number, required: true },
    /** The ways that make sense here: the paper of a letter that arrived is a new file or none at all. */
    ways: { type: Array, default: () => ['file', 'document', 'reference'] },
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();
const words = useLegalVocabulary();
const id = useId();
const tooLarge = ref(false);

const options = computed(() => props.ways.map((way) => ({ value: way, label: t(`legal.letter.proof.way.${way}`) })));
const set = (changes) => emit('update:modelValue', { ...props.modelValue, ...changes });

function pick(file) {
    tooLarge.value = isTooLarge(file, words.read('documents'));
    set({ file: tooLarge.value ? null : file });
}
</script>

<template>
  <div class="proof">
    <SegmentedTabs v-if="ways.length > 1" class="proof__ways" :model-value="modelValue.from" :options="options" :aria-label="t('legal.letter.proof.title')" @update:model-value="set({ from: $event })" />

    <FilePicker v-if="modelValue.from === 'file'" :file="modelValue.file" :error="tooLarge ? t('legal.document.upload.tooLarge') : null" @update:file="pick" />
    <DocumentChoice v-else-if="modelValue.from === 'document'" :model-value="modelValue.document" :entity="entity" @update:model-value="set({ document: $event })" />
    <div v-else class="proof__receipt">
      <UiField :label="t('legal.letter.proof.reference')" :for-id="`${id}-reference`" required>
        <UiInput :id="`${id}-reference`" dir="auto" :model-value="modelValue.reference" @update:model-value="set({ reference: $event })" />
      </UiField>
      <UiField :label="t('legal.letter.proof.party')" :for-id="`${id}-party`" required>
        <UiInput :id="`${id}-party`" dir="auto" :model-value="modelValue.party" @update:model-value="set({ party: $event })" />
      </UiField>
      <UiField :label="t('legal.letter.proof.on')" :for-id="`${id}-on`" required>
        <UiInput :id="`${id}-on`" type="date" :model-value="modelValue.on" @update:model-value="set({ on: $event })" />
      </UiField>
    </div>
  </div>
</template>

<style scoped>
.proof { display: grid; justify-items: stretch; gap: var(--space-3); }
.proof__ways { justify-self: start; }
.proof__receipt {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 180px), 1fr));
    gap: var(--space-3);
}
</style>
