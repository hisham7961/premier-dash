<script setup>
/*
 * What a record of the center asks the compliance center, and where it was taken up there. The question is
 * answered there: here stands the way to it and the address somebody noted, and no word about the law.
 */
import CenterRegion from './CenterRegion.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import OpenableLink from '../legal/OpenableLink.vue';
import UiButton from '../UiButton.vue';
import { lawPath } from '../../lib/strategy/words.js';
import { useDialog } from '../../composables/useDialog.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** The address in the compliance center somebody noted, or null. */
    link: { type: String, default: null },
    /** Whether this reader may note it. */
    may: { type: Boolean, default: false },
    /** `(link or null) => Promise`: keeps it. */
    keep: { type: Function, required: true },
});
const emit = defineEmits(['done']);

const { t } = useI18n();
const dialog = useDialog((answer) => emit('done', answer));
const word = (key) => t(`strategy.parts.lawLink.${key}`);
const note = () => dialog.ask({
    title: word('noteTitle'), said: word('noted'), held: { link: props.link ?? '' },
    fields: [{ key: 'link', type: 'text', label: word('link'), hint: word('linkHint'), required: true, wide: true }],
    send: ({ link }) => props.keep(lawPath(link)),
});
const away = () => dialog.ask({ title: word('away'), about: props.link, action: word('away'), body: word('asks'), said: word('isAway'), send: () => props.keep(null) });
</script>

<template>
  <CenterRegion :title="word('title')">
    <p class="asks">{{ word('asks') }}</p>
    <div class="ways">
      <OpenableLink class="way" :to="link ?? '/legal'">{{ word(link ? 'taken' : 'open') }}</OpenableLink>
      <template v-if="may">
        <UiButton size="sm" @click="note">{{ word(link ? 'change' : 'note') }}</UiButton>
        <UiButton v-if="link" size="sm" variant="ghost" @click="away">{{ word('away') }}</UiButton>
      </template>
    </div>
    <LegalDialog :dialog="dialog" />
  </CenterRegion>
</template>

<style scoped>
.asks { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin-block-start: var(--space-2); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: var(--type-1); font-weight: 500; color: var(--text); }
</style>
