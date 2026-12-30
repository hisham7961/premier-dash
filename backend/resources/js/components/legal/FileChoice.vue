<script setup>
/* Choosing a file, or several, from this computer. */
import { computed, useId } from 'vue';
import FileDrop from '../ui/FileDrop.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    file: { type: Object, default: null },
    /** A list, where any number may be chosen at once. */
    files: { type: Array, default: null },
    /** The kinds offered: ".pdf,.csv". The server decides from the bytes, whatever is chosen. */
    accept: { type: String, default: null },
    hint: { type: String, default: null },
    required: { type: Boolean, default: false },
});
const emit = defineEmits(['update:file', 'update:files']);

const { t } = useI18n();
const id = useId();

const chosen = computed(() => props.files ?? (props.file ? [props.file] : []));

function picked(all) {
    if (props.files) emit('update:files', all);
    else emit('update:file', all[0]);
}
</script>

<template>
  <FileDrop :id="id" :files="chosen" :several="files !== null" :accept="accept" :hint="hint" :required="required" :choose="t('legal.frame.fileChoose')" :again="t('legal.frame.fileAgain')" @chosen="picked" />
</template>
