<script setup>
/*
 * What a person may write about a paper: its kind, its names, its number, its dates, whose it is.
 *
 * An authority belongs to one place, so choosing it chooses the place with it.
 */
import { computed, useId } from 'vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import { nameOf } from '../../../lib/legalWords.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    modelValue: { type: Object, required: true },
    /** What the kind says while nobody has chosen one. Without it one has to be chosen. */
    anyKind: { type: String, default: null },
});
const emit = defineEmits(['update:modelValue']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
words.ensure('documents', 'authorities', 'places');
const id = useId();

const authorities = computed(() => (words.read('authorities') ?? [])
    .filter((row) => !props.modelValue.jurisdiction_id || row.jurisdiction_id === Number(props.modelValue.jurisdiction_id)));
const named = (rows) => (rows ?? []).map((row) => ({ value: row.id, label: nameOf(row, locale.value) }));

const set = (changes) => emit('update:modelValue', { ...props.modelValue, ...changes });

const ends = computed(() => (words.read('documents')?.may_end_categories ?? []).includes(props.modelValue.classification));
/** Nobody is asked when an audit report ends. A day that is written there stays in sight, to be taken out. */
const asksForItsEnd = computed(() => ends.value || !props.modelValue.classification || Boolean(props.modelValue.expires_on));

function setPlace(place) {
    const authority = (words.read('authorities') ?? []).find((row) => row.id === Number(props.modelValue.authority_id));

    set({ jurisdiction_id: place, authority_id: authority && String(authority.jurisdiction_id) === String(place) ? authority.id : '' });
}

function setAuthority(chosen) {
    const authority = (words.read('authorities') ?? []).find((row) => row.id === Number(chosen));

    set({ authority_id: chosen, ...(authority ? { jurisdiction_id: authority.jurisdiction_id } : {}) });
}
</script>

<template>
  <div class="fields">
    <UiField :label="t('legal.document.kind')" :for-id="`${id}-kind`">
      <UiSelect
        :id="`${id}-kind`"
        :model-value="modelValue.classification"
        :placeholder="anyKind"
        :options="words.options('documents', 'categories', 'category_labels')"
        @update:model-value="set({ classification: $event })"
      />
    </UiField>
    <UiField :label="t('legal.document.field.reference')" :for-id="`${id}-reference`">
      <UiInput :id="`${id}-reference`" :model-value="modelValue.reference" @update:model-value="set({ reference: $event })" />
    </UiField>
    <UiField :label="t('legal.document.field.titleAr')" :for-id="`${id}-ar`" :required="!anyKind">
      <UiInput :id="`${id}-ar`" dir="auto" :model-value="modelValue.title_ar" @update:model-value="set({ title_ar: $event })" />
    </UiField>
    <UiField :label="t('legal.document.field.titleEn')" :for-id="`${id}-en`" :required="!anyKind">
      <UiInput :id="`${id}-en`" dir="auto" :model-value="modelValue.title" @update:model-value="set({ title: $event })" />
    </UiField>
    <UiField :label="t('legal.document.field.issued')" :for-id="`${id}-issued`">
      <UiInput :id="`${id}-issued`" type="date" :model-value="modelValue.issued_on" @update:model-value="set({ issued_on: $event })" />
    </UiField>
    <UiField
      v-if="asksForItsEnd"
      :label="t('legal.document.field.ends')"
      :for-id="`${id}-ends`"
      :hint="modelValue.classification && !ends ? t('legal.document.field.neverEnds') : null"
    >
      <UiInput :id="`${id}-ends`" type="date" :model-value="modelValue.expires_on" @update:model-value="set({ expires_on: $event })" />
    </UiField>
    <UiField :label="t('legal.document.field.country')" :for-id="`${id}-place`">
      <UiSelect
        :id="`${id}-place`"
        :model-value="modelValue.jurisdiction_id"
        :placeholder="t('legal.document.field.notRecorded')"
        :options="named(words.read('places'))"
        @update:model-value="setPlace"
      />
    </UiField>
    <UiField :label="t('legal.document.authority')" :for-id="`${id}-authority`">
      <UiSelect
        :id="`${id}-authority`"
        :model-value="modelValue.authority_id"
        :placeholder="t('legal.document.noAuthority')"
        :options="named(authorities)"
        @update:model-value="setAuthority"
      />
    </UiField>
  </div>
</template>

<style scoped>
.fields {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr));
    gap: var(--space-3);
}
</style>
