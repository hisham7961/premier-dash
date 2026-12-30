<script setup>
/* Whose books a page reads, where the entity answers for several companies. */
import { computed, useId } from 'vue';
import BarField from '../../frame/BarField.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { bookKey } from '../../../lib/legalEntities.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** What `useEntityBooks()` gives. */
    books: { type: Array, required: true },
    book: { type: Object, default: null },
    /** It narrows one part of a page, and stands in it. */
    inPlace: { type: Boolean, default: false },
});
const emit = defineEmits(['choose']);

const { t } = useI18n();
const id = useId();
const options = computed(() => props.books.map((one) => ({ value: bookKey(one.id), label: one.name })));
</script>

<template>
  <component :is="inPlace ? UiField : BarField" v-if="books.length > 1" :class="{ picker: inPlace }" :label="t('legal.filing.books')" :for-id="id">
    <UiSelect :id="id" :model-value="book && bookKey(book.id)" :options="options" @update:model-value="emit('choose', $event)" />
  </component>
</template>

<style scoped>
.picker { flex: 0 1 240px; }
</style>
