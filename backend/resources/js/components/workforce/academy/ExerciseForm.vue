<script setup>
/* The form an exercise is set in, with the books of the invented company under its boxes. */
import ActForm from '../../legal/ActForm.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import PracticeBooks from './PracticeBooks.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ /** What `useExerciseActs` holds open, or null. */ setting: { type: Object, default: null } });
const emit = defineEmits(['close', 'done']);
const { t } = useI18n();
</script>

<template>
  <ActForm v-if="setting" open v-bind="setting.spec" @close="emit('close')" @done="(answer) => emit('done', answer)">
    <template #after><FoldedPart :label="t('workforce.academy.exercises.books')"><PracticeBooks :companies="setting.books" /></FoldedPart></template>
  </ActForm>
</template>
