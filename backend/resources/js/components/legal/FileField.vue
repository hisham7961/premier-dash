<script setup>
/* Choosing one file, as a box of a form. */
import FileDrop from '../ui/FileDrop.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    id: { type: String, required: true },
    /** The kinds of file offered, as `accept` writes them. */
    accept: { type: String, default: null },
});
const file = defineModel({ default: null });
const { t } = useI18n();
</script>

<template>
  <FileDrop :id="id" :files="file ? [file] : []" :accept="accept" :choose="t('legal.form.chooseFile')" :again="t('legal.form.changeFile')" @chosen="([one]) => { file = one; }" />
</template>
