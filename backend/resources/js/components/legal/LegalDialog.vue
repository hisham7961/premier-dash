<script setup>
/* The form a page has open (`composables/useDialog.js`), what it has to tell, or nothing. */
import ActForm from './ActForm.vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({ dialog: { type: Object, required: true } });
const { spec, close, done } = props.dialog;
const { t } = useI18n();
</script>

<template>
  <ActForm
    :open="spec !== null && !spec.tells"
    :title="spec?.title ?? ''"
    :action="spec?.action ?? t('app.save')"
    :body="spec?.body"
    :about="spec?.about"
    :note="spec?.note"
    :size="spec?.size"
    :danger="spec?.danger"
    :fields="spec?.fields"
    :held="spec?.held"
    :send="spec?.send ?? (() => null)"
    :said="spec?.said ?? t('app.saved')"
    @close="close"
    @done="done"
  />
  <UiModal :open="Boolean(spec?.tells)" :title="spec?.title ?? ''" @close="close">
    <p v-for="line in spec?.tells" :key="line" class="told">{{ line }}</p>
    <template #footer>
      <UiButton variant="primary" @click="close">{{ t('app.close') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.told { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.told + .told { margin-block-start: var(--space-2); }
</style>
