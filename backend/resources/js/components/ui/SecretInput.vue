<script setup>
/*
 * A box for a password. What is typed cannot be seen, so the box says what would make it wrong without anybody's fault: capitals
 * that are held, and a keyboard that writes Arabic letters. It can be looked at with the eye at its end; two boxes that hold the
 * same share one eye by `v-model:shown`, and the second goes without with `:eye="false"`.
 *
 *     <SecretInput id="password" v-model="password" autocomplete="current-password" :words="{ show, hide, caps, arabic }" />
 */
import { computed, ref } from 'vue';
import UiIcon from '../UiIcon.vue';
import UiInput from '../UiInput.vue';

defineOptions({ inheritAttrs: false });

defineProps({
    id: { type: String, required: true },
    autocomplete: { type: String, default: 'current-password' },
    invalid: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    eye: { type: Boolean, default: true },
    /** Its few words, because the pages for people from outside have a dictionary of their own. */
    words: { type: Object, required: true },
});
const typed = defineModel({ type: String, required: true });
const shown = defineModel('shown', { type: Boolean, default: false });

const held = ref(false);
const isArabic = computed(() => /\p{Script=Arabic}/u.test(typed.value));

function look(event) {
    held.value = event.getModifierState?.('CapsLock') ?? false;
}
</script>

<template>
  <div class="secret">
    <UiInput
      v-bind="$attrs" :id="id" v-model="typed" :type="shown ? 'text' : 'password'" :autocomplete="autocomplete" :invalid="invalid" :disabled="disabled"
      :class="{ 'secret__box': eye }" @keydown="look" @keyup="look" @blur="held = false"
    />
    <button v-if="eye" type="button" class="secret__eye" :aria-label="shown ? words.hide : words.show" :title="shown ? words.hide : words.show" :aria-controls="id" @click="shown = !shown">
      <UiIcon :name="shown ? 'unseen' : 'watch'" :size="18" />
    </button>
  </div>
  <p v-if="held || isArabic" class="secret__said" role="status">{{ held ? words.caps : words.arabic }}</p>
</template>

<style scoped>
.secret { position: relative; }
.secret :deep(.secret__box) { padding-inline-end: var(--space-7); }
.secret__eye {
    position: absolute;
    inset-block: 0;
    inset-inline-end: 0;
    display: grid;
    place-items: center;
    width: 48px;
    border: 0;
    border-radius: var(--corner-inner);
    background: none;
    color: var(--text-3);
    cursor: pointer;
}
.secret__eye:hover { color: var(--text); }
.secret__said { margin: 0; color: var(--watch); font-size: var(--type-1); line-height: var(--leading-body); }
</style>
