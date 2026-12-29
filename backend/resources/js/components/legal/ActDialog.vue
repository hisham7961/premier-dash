<script setup>
/*
 * What one act needs to be told, why it was refused if it was, and the two ways out.
 *
 * The button is the form's own, so Enter in a field presses it. What the act does is said beside it, where the hand
 * is, and is read out with it.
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
    /** One sentence on what the act does, where the title does not say it. It stands beside the button. */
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
const does = useId();
</script>

<template>
  <UiModal :open="open" :title="title" :size="size" :holds="holds" @close="emit('close')">
    <form :id="form" class="act" @submit.prevent>
      <slot />
      <RefusalNote :reasons="refusals" />
    </form>
    <template #footer="{ goAway }">
      <p v-if="body" :id="does" class="act__does" :class="{ 'act__does--long': body.length > 120 }">{{ body }}</p>
      <slot name="aside" />
      <!-- The two ways out stay on one line, whatever stands beside them. -->
      <div class="act__ways">
      <UiButton variant="secondary" @click="goAway">{{ t('app.cancel') }}</UiButton>
      <UiButton
        type="submit"
        :form="form"
        :aria-describedby="body ? does : null"
        :variant="danger ? 'danger' : 'primary'"
        :loading="busy"
        :disabled="disabled"
        @click.prevent="emit('done')"
      >{{ action }}</UiButton>
      </div>
    </template>
  </UiModal>
</template>

<style scoped>
.act { display: grid; gap: var(--space-3); }
.act:not(:has(*)) { display: none; }
.act__ways { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); margin-inline-start: auto; }
.act__does { flex: 1 1 18rem; min-width: 0; margin: 0; align-self: center; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* More than two lines stand over the buttons, not squeezed beside them. */
.act__does--long { flex-basis: 100%; }
</style>
