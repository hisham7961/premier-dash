<script setup>
/*
 * The form a page has open (`composables/useDialog.js`), what it has to tell, or nothing. Once it is sent it says that it was
 * saved, or what the form gives for `said`: `null` where nothing was kept, because the page only read, tried or compared.
 */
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
    :said="spec?.said === undefined ? t('app.saved') : spec.said"
    @close="close"
    @done="done"
  >
    <!-- What the boxes come to while they are filled: parts that have to make a hundred, months that make a year. Before they come to anything it takes no room. -->
    <template v-if="spec?.tally" #after="{ values }"><p class="tally" aria-live="polite">{{ spec.tally(values) }}</p></template>
  </ActForm>
  <UiModal :open="Boolean(spec?.tells)" :title="spec?.title ?? ''" @close="close">
    <!-- What it is told of, by name, as a window that asks says it (`ActDialog`). -->
    <p v-if="spec?.about" class="about"><bdi>{{ [spec.about].flat().filter(Boolean).join(' ') }}</bdi></p>
    <p v-for="line in spec?.tells" :key="line" class="told">{{ line }}</p>
    <template #footer>
      <UiButton variant="primary" @click="close">{{ t('app.close') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.told { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); }
.about { margin: 0 0 var(--space-2); font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.told + .told { margin-block-start: var(--space-2); }
.tally { margin: var(--space-4) 0 0; font-size: var(--type-2); font-weight: var(--weight-name); }
.tally:empty { display: none; }
</style>
