<script setup>
/*
 * One paper chosen from the register: a word to look for it by, and the papers that have it.
 *
 * The register can hold more than a menu can show, so what is offered is the first page of the
 * search, and the reader is told when there is more.
 */
import { computed, ref, useId } from 'vue';
import SearchField from '../SearchField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { legal as api } from '../../../api/endpoints.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { titleOf } from '../../../lib/legalWords.js';
import { formatDate } from '../../../lib/format.js';
import { useLegalVocabulary } from '../../../stores/legalVocabulary.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    modelValue: { type: [String, Number], default: '' },
    entity: { type: Number, required: true },
    /** Papers offered before any search, such as those already kept with the letter. */
    first: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:modelValue']);

const { t, locale } = useI18n();
const words = useLegalVocabulary();
const id = useId();
const q = ref('');

const found = useResource((signal) => api.documents(props.entity, { state: 'active', per_page: 50, ...(q.value ? { q: q.value } : {}) }, signal));
found.load();

function look(text) {
    q.value = text;
    found.load();
}

/** A title, and the kind of paper and its day where two papers are called the same. */
function named(row) {
    const title = titleOf(row, locale.value) ?? t('legal.document.nameWithheld');
    const kind = row.classification ? words.label('documents', 'category_labels', row.classification) : '';
    const day = row.issued_on ? formatDate(row.issued_on, locale.value) : null;

    return inOneLine([title, kind, day], locale.value);
}

const options = computed(() => {
    const rows = [...(q.value ? [] : props.first), ...(found.data.value?.data ?? [])].filter((row) => !row.withheld);

    return [...new Map(rows.map((row) => [row.id, { value: row.id, label: named(row) }])).values()];
});
const more = computed(() => (found.data.value?.meta?.last_page ?? 1) > 1);
</script>

<template>
  <div class="choice">
    <SearchField :id="`${id}-q`" :label="t('legal.document.search')" :placeholder="t('legal.document.searchHint')" :model-value="q" @update:model-value="look" />
    <UiField :label="t('legal.document.choice.label')" :for-id="`${id}-one`" required :hint="more ? t('legal.document.choice.more') : null">
      <UiSelect
        :id="`${id}-one`"
        :model-value="modelValue"
        :placeholder="t(options.length === 0 && found.isReady.value ? 'legal.document.choice.none' : 'legal.document.choice.choose')"
        :options="options"
        @update:model-value="emit('update:modelValue', $event)"
      />
    </UiField>
  </div>
</template>

<style scoped>
.choice { display: grid; gap: var(--space-3); }
</style>
