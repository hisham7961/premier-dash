<script setup>
/*
 * A file from this computer, or several: pressed, or let fall on it. What was chosen stands as a slip with its name and size, and how far
 * it has gone while it is sent.
 *
 *     <FileDrop :id="id" :files="[file]" :accept="'.pdf'" :part="0.4" @chosen="(files) => …" />
 *
 * `part` is what the browser told of the sending, 0 to 1; without it nothing is claimed.
 */
import { computed, ref } from 'vue';
import UiIcon from '../UiIcon.vue';
import { fileSize } from '../../lib/closing.js';
import { isolateFigures } from '../figureText.js';
import { useI18n } from '../../i18n/index.js';
import { useAskedFor } from '../../composables/useAskedFor.js';

const props = defineProps({
    id: { type: String, required: true },
    files: { type: Array, default: () => [] },
    accept: { type: String, default: null },
    several: { type: Boolean, default: false },
    hint: { type: String, default: null },
    part: { type: Number, default: null },
    /** What the button says while nothing is chosen, and after. */
    choose: { type: String, required: true },
    again: { type: String, required: true },
    /** The dialog cannot go on without one, and says so here (`ActDialog missing`). */
    required: { type: Boolean, default: false },
});
const emit = defineEmits(['chosen']);
const { t, locale } = useI18n();
const over = ref(false);
const box = ref(null);
const { isAsked } = useAskedFor(box, () => props.required, () => props.files.length === 0);
const kind = (name) => (/\.([a-z0-9]{1,4})$/i.exec(name)?.[1] ?? '').toLowerCase();
/** The last Latin run of a name is one word: « عقد التوريد 2026.pdf » is not read as « pdf.2026 ». */
const parted = (name) => { const [, before, word] = /^(.*?)([\w().-]*\.\w+)?$/su.exec(name); return { before, word }; };
const said = computed(() => (props.part === null ? null : `${Math.round(props.part * 100)}%`));

function take(list) {
    const all = [...(list ?? [])];
    // Closing the browser's window without choosing leaves the file that was there.
    if (all.length > 0) emit('chosen', props.several ? all : all.slice(0, 1));
}
function fell(event) {
    over.value = false;
    take(event.dataTransfer?.files);
}
</script>

<template>
  <div ref="box" class="fall" :class="{ 'fall--over': over, 'fall--full': files.length > 0, 'fall--asked': isAsked && files.length === 0 }" @dragover.prevent="over = true" @dragleave="over = false" @drop.prevent="fell">
    <input :id="id" type="file" class="fall__input" :accept="accept ?? undefined" :multiple="several" @change="take($event.target.files)" />
    <ul v-if="files.length > 0" class="fall__files">
      <li v-for="one in files" :key="one.name" class="slip">
        <span class="slip__kind" dir="ltr" aria-hidden="true">{{ kind(one.name) }}</span>
        <span class="slip__words"><bdi class="slip__name">{{ parted(one.name).before }}<bdi v-if="parted(one.name).word" dir="ltr">{{ parted(one.name).word }}</bdi></bdi><span class="slip__size">{{ isolateFigures(fileSize(one.size, locale)) }}</span></span>
        <span v-if="said" class="slip__part num">{{ said }}</span>
      </li>
    </ul>
    <span v-if="part !== null" class="fall__way" role="progressbar" :aria-valuenow="Math.round(part * 100)" aria-valuemin="0" aria-valuemax="100"><span :style="{ inlineSize: `${part * 100}%` }" /></span>
    <span class="fall__row">
      <label :for="id" class="fall__choose"><UiIcon name="attach" :size="16" />{{ files.length > 0 ? again : choose }}</label>
      <span v-if="files.length === 0" class="fall__or">{{ t('app.dropFile') }}</span>
    </span>
    <p v-if="isAsked && files.length === 0" class="fall__asked" role="alert">{{ t('app.fileNeeded') }}</p>
    <p v-if="hint" class="fall__hint">{{ isolateFigures(hint) }}</p>
  </div>
</template>

<style scoped>
.fall { position: relative; display: grid; gap: var(--space-3); padding: var(--space-4); border: 1.5px dashed var(--edge); border-radius: var(--corner-inner); background: var(--well); transition: background-color var(--time-quick) var(--spring), border-color var(--time-quick) var(--spring); }
.fall--full { border-style: solid; border-color: color-mix(in srgb, var(--edge) 45%, transparent); }
.fall--over { border-color: var(--reached); background: color-mix(in srgb, var(--reached) 14%, transparent); }
.fall--asked { border-color: var(--danger-text); }
.fall__asked { margin: 0; color: var(--danger-text); font-size: var(--type-1); line-height: var(--leading-body); }
.fall__input { position: absolute; inline-size: 1px; block-size: 1px; opacity: 0; }
.fall__row { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-4); }
.fall__choose { display: inline-flex; align-items: center; gap: var(--space-2); min-height: 40px; padding: 0 var(--space-4); border-radius: var(--corner-pill); background: var(--control-lit); color: var(--text); font-size: var(--type-1); font-weight: var(--weight-word); cursor: pointer; }
.fall__choose:hover { background: var(--bone); color: var(--on-bone); }
.fall__input:focus-visible ~ .fall__row .fall__choose { outline: 2px solid var(--text); outline-offset: 2px; }
.fall__or, .fall__hint { margin: 0; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.fall__files { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.slip { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); min-width: 0; }
.slip__kind { flex: none; display: grid; place-items: end center; inline-size: 38px; block-size: 46px; padding-block-end: var(--space-2); border-radius: var(--corner-mark) var(--corner-inner) var(--corner-mark) var(--corner-mark); background: var(--azure-fill, var(--sky-b)); color: #ffffff; font-size: var(--type-0); font-weight: var(--weight-lead); }
.slip__words { display: grid; min-width: 0; flex: 1 1 7rem; }
/* A name of the other script stands at the same edge as the size under it. */
.slip__name { justify-self: start; font-size: var(--type-1); font-weight: var(--weight-word); overflow-wrap: break-word; }
.slip__size { color: var(--text-3); font-size: var(--type-0); }
.slip__part { font-weight: var(--weight-figure); }
.fall__way { display: block; block-size: 8px; border-radius: var(--corner-pill); background: var(--well-lit); overflow: hidden; }
.fall__way > span { display: block; block-size: 100%; border-radius: var(--corner-pill); background: linear-gradient(90deg, var(--teal-b), var(--aqua-b)); transition: inline-size var(--time-base) var(--spring); }
</style>
