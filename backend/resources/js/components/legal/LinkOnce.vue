<script setup>
/*
 * A link that is said once, and a button that copies it.
 *
 * This platform sends it to nobody, and it cannot be asked for again: whoever closes this without
 * having copied it has to make another. So the first attempt to do that says so, and the second
 * is taken at its word.
 */
import { ref, watch } from 'vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The link, or null while there is none to show. */
    link: { type: String, default: null },
    title: { type: String, required: true },
    /** What it opens and until when, in a sentence. */
    body: { type: String, default: null },
    /** Who passes it on, in the server's own words. */
    note: { type: String, default: null },
});
const emit = defineEmits(['close']);

const { t } = useI18n();
const field = ref(null);
const copied = ref(false);
const warned = ref(false);

watch(() => props.link, () => {
    copied.value = false;
    warned.value = false;
});

async function copy() {
    try {
        await navigator.clipboard.writeText(props.link);
        copied.value = true;
    } catch {
        // A browser that gives no clipboard to this page still copies what is selected in it.
        field.value?.select();
        document.execCommand('copy');
    }
}

function leave() {
    if (copied.value || warned.value) emit('close');
    else warned.value = true;
}
</script>

<template>
  <UiModal :open="link !== null" :title="title" @close="leave">
    <div class="once">
      <p v-if="body" class="once__body">{{ isolateFigures(body) }}</p>
      <textarea ref="field" class="once__link" dir="ltr" rows="3" readonly :value="link" :aria-label="title" @focus="$event.target.select()" @copy="copied = true" />
      <p v-if="note" class="once__note">{{ note }}</p>
      <!-- What is told once beside it. -->
      <slot />
      <p v-if="warned && !copied" class="once__warning" role="alert">{{ t('legal.link.uncopied') }}</p>
    </div>
    <template #footer>
      <span class="sr-only" role="status">{{ copied ? t('app.copied') : '' }}</span>
      <UiButton variant="secondary" @click="leave">{{ t(warned && !copied ? 'legal.link.closeAnyway' : 'app.close') }}</UiButton>
      <UiButton variant="primary" @click="copy">{{ t(copied ? 'app.copied' : 'legal.link.copy') }}</UiButton>
    </template>
  </UiModal>
</template>

<style scoped>
.once { display: grid; gap: var(--space-3); }
.once p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); }
.once__body { color: var(--text); }
.once__link {
    width: 100%;
    padding: var(--space-3) var(--space-3);
    resize: none;
    border: 1px solid var(--border-control);
    border-radius: var(--radius-md);
    background: var(--surface-sunken);
    color: var(--text);
    font-family: var(--font-mono, monospace);
    font-size: var(--type-1);
    line-height: var(--leading-body);
    overflow-wrap: anywhere;
}
.once .once__note { color: var(--text-muted); }
.once .once__warning { font-weight: 500; color: var(--danger-text); }
</style>
