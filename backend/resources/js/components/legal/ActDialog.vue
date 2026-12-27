<script setup>
/*
 * What one act needs to be told, why it was refused if it was, and the two ways out.
 *
 * The button is the form's own, so Enter in a field presses it.
 */
import { useId } from 'vue';
import RefusalNote from './RefusalNote.vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { useI18n } from '../../i18n/index.js';

defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    /** What the button says: the act, and not "OK". */
    action: { type: String, required: true },
    /** One sentence on what the act does, where the title does not say it. */
    body: { type: String, default: null },
    size: { type: String, default: 'md' },
    danger: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    /** `busy` and `refusals` from `useAct()`. */
    busy: { type: Boolean, default: false },
    refusals: { type: Array, default: () => [] },
    /** It holds what would be lost, where the dialog cannot see it typed. */
    holds: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'done']);

const { t } = useI18n();
const form = useId();
</script>

<template>
  <UiModal :open="open" :title="title" :size="size" :holds="holds" @close="emit('close')">
    <form :id="form" class="act" @submit.prevent>
      <p v-if="body" class="act__body">{{ body }}</p>
      <slot />
      <RefusalNote :reasons="refusals" />
    </form>
    <template #footer="{ goAway }">
      <slot name="aside" />
      <UiButton variant="secondary" @click="goAway">{{ t('app.cancel') }}</UiButton>
      <UiButton
        type="submit"
        :form="form"
        :variant="danger ? 'danger' : 'primary'"
        :loading="busy"
        :disabled="disabled"
        @click.prevent="emit('done')"
      >{{ action }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.act { display: grid; gap: var(--space-3); }
.act__body {
    margin: 0;
    font-size: var(--type-1);
    line-height: var(--leading-body);
    color: var(--text-muted);
}
</style>
