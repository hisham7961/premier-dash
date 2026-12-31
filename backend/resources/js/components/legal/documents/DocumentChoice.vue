<script setup>
/*
 * One paper chosen from the register: a word to look for it by, and the papers that have it.
 *
 * The first few stand there to be pressed, each with its kind and its day, and the rest of the first page a press away. The register
 * can hold more than that page, and the reader is told when there is more.
 */
import { computed, ref, useId } from 'vue';
import SearchField from '../SearchField.vue';
import ChoiceCards from '../../ui/ChoiceCards.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import { legal as api } from '../../../api/endpoints.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { titleOf } from '../../../lib/legalWords.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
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
const isWhole = ref(false);
const FEW = 3;

const found = useResource((signal) => api.documents(props.entity, { state: 'active', per_page: 50, ...(q.value ? { q: q.value } : {}) }, signal));
found.load();

function look(text) {
    q.value = text;
    isWhole.value = false;
    found.load();
}

/** The kind of paper and its day: they tell apart two that are called the same. */
const told = (row) => inOneLine([row.classification ? words.label('documents', 'category_labels', row.classification) : '', row.issued_on ? formatDate(row.issued_on, locale.value) : null], locale.value);

const options = computed(() => {
    const rows = [...(q.value ? [] : props.first), ...(found.data.value?.data ?? [])].filter((row) => !row.withheld);

    return [...new Map(rows.map((row) => [row.id, { value: row.id, label: titleOf(row, locale.value) ?? t('legal.document.nameWithheld'), body: told(row) }])).values()];
});
/** The few that stand open; the one that was chosen is always among them. */
const offered = computed(() => (isWhole.value ? options.value : options.value.filter((row, n) => n < FEW || row.value === props.modelValue)));
const more = computed(() => (found.data.value?.meta?.last_page ?? 1) > 1);
</script>

<template>
  <div class="choice">
    <SearchField :id="`${id}-q`" :label="t('legal.document.search')" :placeholder="t('legal.document.searchHint')" :model-value="q" @update:model-value="look" />
    <ChoiceCards v-if="options.length > 0" class="choice__papers" :legend="t('legal.document.choice.label')" required :options="offered" :model-value="modelValue" @update:model-value="emit('update:modelValue', $event)" />
    <p v-else-if="found.isReady.value" class="choice__said" role="status">{{ t('legal.document.choice.none') }}</p>
    <StateBlock v-else :state="found.state.value" :rows="2" @retry="found.load" />
    <UiButton v-if="offered.length < options.length" class="choice__rest" variant="secondary" @click="isWhole = true">{{ t('legal.document.choice.all', { n: formatNumber(options.length, { locale }) }) }}</UiButton>
    <p v-if="more && (isWhole || options.length <= FEW)" class="choice__said">{{ t('legal.document.choice.more') }}</p>
  </div>
</template>

<style scoped>
.choice { display: grid; gap: var(--space-3); }
.choice__papers { --card: 100%; gap: var(--space-2); }
.choice__said { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.choice__rest { justify-self: start; }
</style>
