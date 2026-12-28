<script setup>
/* Whether the draft is kept, in words, and what to do where it is not: nothing here claims more than the server said. */
import { computed } from 'vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import UiButton from '../../UiButton.vue';
import { formatTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** Of `useOfficeDraft`. */
    state: { type: String, required: true },
    refusals: { type: Array, default: () => [] },
    at: { type: String, default: null },
    /** The version of somebody else that was published since this draft was begun. */
    since: { type: Object, default: null },
    sinceSays: { type: String, default: null },
});
defineEmits(['again', 'load', 'undo']);

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.arrange.draft.${key}`, values);
const says = computed(() => isolateFigures(word(props.state === 'none' ? 'kept' : props.state, { when: props.at ? formatTime(props.at, locale.value) : '' })));
const isWrong = computed(() => ['offline', 'refused', 'elsewhere', 'gone', 'closed'].includes(props.state));
</script>

<template>
  <div class="stands">
    <div class="stands__line">
      <p :class="{ 'stands--wrong': isWrong }" :role="isWrong ? 'alert' : 'status'">{{ says }}</p>
      <span class="stands__acts">
        <UiButton v-if="state === 'offline'" size="sm" @click="$emit('again')">{{ word('again') }}</UiButton>
        <UiButton v-if="state === 'refused'" size="sm" @click="$emit('undo')">{{ word('takeBack') }}</UiButton>
        <UiButton v-if="['elsewhere', 'gone', 'closed'].includes(state)" size="sm" @click="$emit('load')">{{ word('load') }}</UiButton>
        <slot />
      </span>
    </div>
    <RefusalNote v-if="state === 'refused'" :reasons="refusals" />
    <p v-if="since" class="stands__since" role="note">{{ isolateFigures(sinceSays) }} {{ word('since') }}</p>
  </div>
</template>

<style scoped>
.stands { display: grid; gap: var(--space-2); }
.stands__line { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.stands--wrong { font-weight: var(--weight-name); color: var(--danger-text); }
.stands__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.stands__since { padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: linear-gradient(165deg, var(--amber-from), var(--amber-to)); color: var(--amber-on); }
</style>
