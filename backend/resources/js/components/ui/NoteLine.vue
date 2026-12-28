<script setup>
/*
 * What changes how something is read, in one line and in sight: as much of it as fits, sentence after sentence, and all of
 * it once somebody asks. What fits is never cut, and whoever hears the page hears every sentence.
 *
 *     <NoteLine :notes="[t('...')]" />            a line under a heading, or under a figure
 *     <NoteLine :notes="reasons" marked>          with the mark of a note before it
 *       <template #default="{ note }">...</template>
 *     </NoteLine>
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UiIcon from '../UiIcon.vue';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** Sentences, each once, or whatever the slot draws. What a payload did not send is skipped. */
    notes: { type: Array, required: true },
    marked: { type: Boolean, default: false },
});
defineSlots();

const { t } = useI18n();
const said = computed(() => [...new Set(props.notes.filter(Boolean))]);
const lines = ref(null);
const isOpen = ref(false);
const isCut = ref(false);

function measure() {
    if (lines.value && !isOpen.value) isCut.value = lines.value.scrollWidth > lines.value.clientWidth + 1;
}
let sized = null;
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined' || !lines.value) return;
    sized = new ResizeObserver(measure);
    sized.observe(lines.value);
});
onBeforeUnmount(() => sized?.disconnect());
watch(said, measure, { flush: 'post' });
</script>

<template>
  <div v-if="said.length > 0" class="note" :class="{ 'note--open': isOpen }">
    <UiIcon v-if="marked" name="info" :size="16" class="note__mark" />
    <div ref="lines" class="note__lines" :title="isCut && !isOpen ? said.join(' ') : null">
      <p v-for="(note, at) in said" :key="at"><slot :note="note">{{ isolateFigures(String(note)) }}</slot></p>
    </div>
    <button v-if="isCut || isOpen" type="button" class="note__more" :aria-expanded="isOpen ? 'true' : 'false'" @click="isOpen = !isOpen">
      {{ t(isOpen ? 'app.less' : 'app.more') }}
    </button>
  </div>
</template>

<style scoped>
.note { display: flex; align-items: baseline; gap: var(--space-2); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.note__mark { flex: none; align-self: flex-start; margin-block-start: var(--space-1); color: var(--text-3); }
.note__lines { flex: 0 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.note__lines p { display: inline; margin: 0; }
.note__lines p + p { margin-inline-start: var(--space-2); }
.note--open .note__lines { max-width: 70ch; white-space: normal; overflow-wrap: anywhere; }
.note--open .note__lines p { display: block; }
.note--open .note__lines p + p { margin: var(--space-2) 0 0; }
.note__more { flex: none; min-height: 24px; padding: 0; border: 0; background: none; font: inherit; color: var(--text-3); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; cursor: pointer; }
.note__more:hover { color: var(--text); text-decoration-color: currentColor; }
/* What a finger meets is larger than what is seen. */
@media (pointer: coarse) { .note__more { position: relative; } .note__more::after { content: ''; position: absolute; inset: calc(-1 * var(--space-3)); } }
</style>
