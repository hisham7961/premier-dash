<script setup>
/*
 * What one act needs to be told, why it was refused if it was, and the two ways out.
 *
 * The button is the form's own, so Enter in a field presses it. What the act does is said beside it, where the hand
 * is, and is read out with it.
 */
import { computed, ref, useId, watch } from 'vue';
import RefusalNote from './RefusalNote.vue';
import UiButton from '../UiButton.vue';
import UiModal from '../UiModal.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { useNeeds } from '../../composables/useAskedFor.js';

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, required: true },
    /** What the button says: the act, and not "OK". */
    action: { type: String, required: true },
    /** One sentence on what the act does, where the title does not say it. It stands beside the button. */
    body: { type: String, default: null },
    /** What it is done to, by name, where the page holds several of a kind. More than one where the act is about a pair. */
    about: { type: [String, Array], default: null },
    /** One quiet line under that name: what sets this one apart from the others. */
    note: { type: String, default: null },
    size: { type: String, default: 'md' },
    danger: { type: Boolean, default: false },
    /** Something is not said yet. The button can be pressed: it says so at the box (`UiField required`), or beneath where no box is empty. */
    missing: { type: Boolean, default: false },
    /** It cannot be done now, whatever is said. */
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
const named = useId();
const things = computed(() => [props.about ?? []].flat().filter(Boolean));
const said = computed(() => [things.value.length > 0 ? named : null, props.body ? does : null].filter(Boolean).join(' ') || null);

const { sayNeeded } = useNeeds();
/** Nothing in it is an empty box, and still something is missing. */
const isUnsaid = ref(false);
watch(() => [props.open, props.missing], () => { isUnsaid.value = false; });
function press() {
    isUnsaid.value = props.missing && !sayNeeded();
    if (!props.missing) emit('done');
}
</script>

<template>
  <UiModal :open="open" :title="title" :size="size" :holds="holds" @close="emit('close')">
    <form :id="form" class="act" @submit.prevent>
      <div v-if="things.length > 0" :id="named" class="act__about">
        <p v-for="thing in things" :key="thing"><span>{{ isolateFigures(thing) }}</span></p>
        <p v-if="note" class="act__note"><span>{{ isolateFigures(note) }}</span></p>
      </div>
      <slot />
      <p v-if="isUnsaid" class="act__unsaid" role="alert">{{ t('app.stillNeeded') }}</p>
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
        :aria-describedby="said"
        :variant="danger ? 'danger' : 'primary'"
        :loading="busy"
        :disabled="disabled"
        @click.prevent="press"
      >{{ action }}</UiButton>
      </div>
    </template>
  </UiModal>
</template>

<style scoped>
.act { display: grid; gap: var(--space-3); }
.act:not(:has(*)) { display: none; }
/* It belongs to the name of the dialog, and stands close under it. */
.act__about { margin-block: calc(-1 * var(--space-2)) var(--space-1); }
.act__about p { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
/* A name, or words of ours that begin with one: each runs its own way, and stands where the page begins. */
.act__about span { unicode-bidi: plaintext; }
/* Two that belong together may each take two lines on a phone. */
.act__about p + p:not(.act__note) { margin-block-start: var(--space-2); }
.act__about .act__note { font-size: var(--type-1); font-weight: 400; color: var(--text-2); }
.act__unsaid { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--danger-text); }
.act__ways { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-2); margin-inline-start: auto; }
.act__does { flex: 1 1 18rem; min-width: 0; margin: 0; align-self: center; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
/* More than two lines stand over the buttons, not squeezed beside them. */
.act__does--long { flex-basis: 100%; }
</style>
