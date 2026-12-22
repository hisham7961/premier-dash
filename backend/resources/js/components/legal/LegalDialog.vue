<script setup>
/* The form a page has open (`composables/useDialog.js`), or nothing. */
import ActForm from './ActForm.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ dialog: { type: Object, required: true } });
const { spec, close, done } = props.dialog;
const { t } = useI18n();
</script>

<template>
  <ActForm
    :open="spec !== null"
    :title="spec?.title ?? ''"
    :action="spec?.action ?? t('app.save')"
    :body="spec?.body"
    :size="spec?.size"
    :danger="spec?.danger"
    :fields="spec?.fields"
    :held="spec?.held"
    :send="spec?.send ?? (() => null)"
    :said="spec?.said ?? t('app.saved')"
    @close="close"
    @done="done"
  />
</template>
