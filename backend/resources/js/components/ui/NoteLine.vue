<script setup>
/*
 * What changes how something is read, in sight: whole sentences, one after another, as many as have room in four lines (two in a
 * small window), and the rest once somebody asks. A sentence is never cut, and whoever hears the page hears every one of them.
 * A note that is longer than its place by itself is taken sentence by sentence (`lib/sentences.js`), so that it ends at a stop too;
 * a note that is an object and goes on from the one before it says so with `goesOn`. After one that ends at no stop, a count or a
 * name, the next begins at some distance, so that the two are never read as one sentence. One that somebody wrote in the other language
 * runs its own way within the line.
 *
 *     <NoteLine :notes="[t('...')]" />            under a heading, or under a figure
 *     <NoteLine :notes="reasons" marked>          with the mark of a note before it
 *       <template #default="{ note }">...</template>
 *     </NoteLine>
 */
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UiIcon from '../UiIcon.vue';
import { isolateFigures } from '../figureText.js';
import { runs } from '../../lib/bilingual.js';
import { sentencesIn } from '../../lib/sentences.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** Sentences, each once, or whatever the slot draws. What a payload did not send is skipped. */
    notes: { type: Array, required: true },
    marked: { type: Boolean, default: false },
    /** How many lines it may take where there is room. */
    most: { type: Number, default: 4 },
});
defineSlots();

const { t, locale } = useI18n();
const said = computed(() => [...new Set(props.notes.filter(Boolean))].flatMap((note) => (typeof note === 'string'
    ? sentencesIn(note).map((sentence, at) => ({ note: sentence, goesOn: at > 0 }))
    : [{ note, goesOn: note.goesOn === true }])));
const isBare = (before) => typeof before?.note === 'string' && !/[.!?؟…:]["'»”)]*\s*$/.test(before.note);
const lines = ref(null);
const isOpen = ref(false);
/** How many of them have room. The first always has. */
const room = ref(Infinity);

function measure() {
    const box = lines.value;
    if (!box?.getBoundingClientRect || isOpen.value) return;
    // All of them are laid out for the measuring, and nothing of it is painted.
    box.classList.add('note__lines--all');
    const top = box.getBoundingClientRect().top;
    const most = (box.clientWidth >= 560 ? props.most : 2) * Number.parseFloat(getComputedStyle(box).lineHeight) + 4;
    const fit = [...box.children].filter((one) => one.tagName === 'P').findIndex((one) => one.getBoundingClientRect().bottom - top > most);
    box.classList.remove('note__lines--all');
    room.value = fit === -1 ? Infinity : Math.max(1, fit);
}
const isCut = computed(() => said.value.length > room.value);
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
  <div v-if="said.length > 0" class="note-line" :class="{ 'note-line--open': isOpen }">
    <UiIcon v-if="marked" name="info" :size="16" class="note__mark" />
    <div ref="lines" class="note__lines">
      <p v-for="({ note, goesOn }, at) in said" :key="at" :dir="typeof note === 'string' ? runs(note, locale) : null" :class="{ 'note__later': !isOpen && at >= room, 'note__goesOn': goesOn, 'note__apart': !goesOn && isBare(said[at - 1]) }"><template v-if="goesOn">{{ ' ' }}</template><slot :note="note">{{ isolateFigures(String(note)) }}</slot></p>
      <button v-if="isCut || isOpen" type="button" class="note__more" :aria-expanded="isOpen ? 'true' : 'false'" @click="isOpen = !isOpen">
        {{ t(isOpen ? 'app.less' : 'app.more') }}
      </button>
    </div>
  </div>
</template>

<style scoped>
.note-line { display: flex; align-items: baseline; gap: var(--space-2); min-width: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.note__mark { flex: none; align-self: flex-start; margin-block-start: var(--space-1); color: var(--text-3); }
.note__lines { position: relative; flex: 0 1 auto; min-width: 0; max-inline-size: 110ch; overflow-wrap: anywhere; }
.note__lines p { display: inline; margin: 0; }
.note__lines p + p { margin-inline-start: var(--space-1); }
/* A sentence that goes on in the same note follows at the width of a word. */
.note__lines p + p.note__goesOn { margin-inline-start: 0; }
.note__lines p + p.note__apart { margin-inline-start: var(--space-4); }
.note__lines:not(.note__lines--all) > .note__later { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
.note-line--open .note__lines { max-inline-size: 70ch; }
/* Opened, each note begins a line of its own, and the sentences of one note stay together. */
.note-line--open .note__lines p + p:not(.note__goesOn)::before { content: ''; display: block; block-size: var(--space-2); }
.note__more { margin-inline-start: var(--space-2); padding: var(--space-1) 0; border: 0; background: none; font: inherit; line-height: var(--leading-tight); color: var(--text-3); text-decoration: underline; text-decoration-color: var(--edge); text-underline-offset: 0.3em; cursor: pointer; }
.note-line--open .note__more { margin-inline-start: 0; }
.note__more:hover { color: var(--text); text-decoration-color: currentColor; }
/* What a finger meets is larger than what is seen. */
@media (pointer: coarse) { .note__more { position: relative; display: inline-block; min-block-size: 24px; } .note__more::after { content: ''; position: absolute; inset: calc(-1 * var(--space-3)); } }
</style>
