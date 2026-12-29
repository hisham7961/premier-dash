<script setup>
/* The form an exercise is set in, with the books of the invented company beside its boxes: the right answer is worked out from them by hand. */
import ActForm from '../../legal/ActForm.vue';
import PracticeBooks from './PracticeBooks.vue';
import { useI18n } from '../../../i18n/index.js';

defineProps({ /** What `useExerciseActs` holds open, or null. */ setting: { type: Object, default: null } });
const emit = defineEmits(['close', 'done']);
const { t } = useI18n();
</script>

<template>
  <ActForm v-if="setting" open v-bind="setting.spec" @close="emit('close')" @done="(answer) => emit('done', answer)">
    <template #beside><h3>{{ t('workforce.academy.exercises.books') }}</h3><PracticeBooks :companies="setting.books" /></template>
  </ActForm>
</template>

<style scoped>
h3 { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
</style>
