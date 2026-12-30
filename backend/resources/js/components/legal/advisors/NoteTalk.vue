<script setup>
/*
 * Notes of the two sides, the newest first, each on the side of whoever wrote it: the adviser's at the start on orchid, those of the business
 * at the end on sky. With `leads` the first of them is written large, for it is what is read. Under a room of 560 they stand under each other,
 * and the hue and the name tell them apart.
 */
import StatusChip from '../../StatusChip.vue';
import RefusalNote from '../RefusalNote.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useAct } from '../../../composables/useAct.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    notes: { type: Array, required: true },
    mayMark: { type: Boolean, default: false },
    /** `(note, privileged) => Promise`, or null where a mark is not changed here. */
    mark: { type: Function, default: null },
    leads: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { busy, refusals, run } = useAct();
const said = (note) => isolateFigures(t(note.by_the_adviser ? 'legal.adviser.note.byAdviser' : 'legal.adviser.note.by', { who: asWritten(note.written_by), at: formatDateTime(note.written_at, locale.value) }));

async function change(note) {
    if (await run(() => props.mark(note.id, !note.privileged))) emit('changed');
}
</script>

<template>
  <div class="talk">
    <ol class="talk__all" :class="{ 'talk__all--leads': leads }">
      <li v-for="note in notes" :key="note.id" :class="note.by_the_adviser ? 'is-theirs hue-orchid' : 'hue-sky'">
        <p class="talk__body"><bdi>{{ note.body }}</bdi></p>
        <p class="talk__who">
          <span>{{ said(note) }}</span>
          <StatusChip v-if="note.privileged" tone="info" :label="t('legal.document.privileged.chip')" />
          <button v-if="mark && note.mine && mayMark" type="button" class="talk__change" :disabled="busy" @click="change(note)">{{ t(note.privileged ? 'legal.adviser.note.unmark' : 'legal.adviser.note.mark') }}</button>
        </p>
      </li>
    </ol>
    <RefusalNote :reasons="refusals" />
  </div>
</template>

<style scoped>
.talk { container-type: inline-size; }
.talk__all { display: grid; gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.talk__all li { display: grid; gap: var(--space-2); min-width: 0; padding: var(--space-4); background: color-mix(in srgb, var(--hue) 16%, transparent); border-radius: var(--corner-inner); border-end-end-radius: var(--space-1); }
.talk__all .is-theirs { border-end-end-radius: var(--corner-inner); border-end-start-radius: var(--space-1); }
.talk p { margin: 0; }
.talk .talk__body { max-inline-size: 46rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.talk__all--leads > li:first-child > .talk__body { font-size: var(--type-5); font-weight: var(--weight-name); line-height: var(--leading-head); text-wrap: pretty; }
.talk__all--leads > li:first-child { padding: var(--space-5); }
.talk__who { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.talk__change { padding: var(--space-1) 0; border: 0; background: none; font: inherit; font-weight: var(--weight-name); color: var(--text); cursor: pointer; }
.talk__change:hover { text-decoration: underline; }
@container (min-width: 560px) {
    .talk__all li { inline-size: 82%; justify-self: end; }
    .talk__all .is-theirs { justify-self: start; }
}
@container (max-width: 440px) { .talk__all--leads > li:first-child > .talk__body { font-size: var(--type-4); } }
</style>
