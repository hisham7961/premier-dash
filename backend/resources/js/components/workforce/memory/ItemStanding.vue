<script setup>
/* The words themselves, whole and as the largest thing on the page, whatever a reader has to know before relying on them, and under them how long they held (`LifeOfIt`). */
import { computed } from 'vue';
import LifeOfIt from './LifeOfIt.vue';
import StateMark from '../shared/StateMark.vue';
import Tile from '../../layout/Tile.vue';
import { asWritten, inOneLine } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { placeOf, wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    item: { type: Object, required: true },
    grips: { type: Object, default: () => ({}) },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.item.${key}`, values);
const when = (at) => formatDateTime(at, locale.value);
const HUES = { company: 'sky', work: 'teal', employee: 'orchid' };
/** How long the words are says how large they stand. */
const size = computed(() => { const long = props.item.text?.length ?? 0; return long <= 70 ? 'few' : long <= 160 ? 'short' : long <= 420 ? 'middle' : 'long'; });
/** What takes something away from it; the day it was ended stands under its band already, where nothing else is said of it. That it waits, is out of date or was corrected stands on the piece beside, with what can be done. */
const notes = computed(() => {
    const { forgotten, hold, ended } = props.item;

    return [
        forgotten && word('forgotten', { when: when(forgotten.at), why: word(`forgottenWhy.${forgotten.why}`) }),
        ended && (ended.why || props.item.valid_until) && [`${word('ended', { when: when(ended.at) })}.`, ended.why && asWritten(ended.why)].filter(Boolean).join(' '),
        hold && [word('holdOn', { when: when(hold.at) }), hold.why && asWritten(hold.why)].filter(Boolean).join(' '),
    ].filter(Boolean);
});
</script>

<template>
  <Tile rank="lead" :title="inOneLine([wordOf(t, 'kind', item.kind), placeOf(item, t, locale)], locale)" :grips="grips">
    <div class="stand">
      <StateMark v-if="!['approved', 'proposed'].includes(item.state)" of="knowledge" :state="item.state" />
      <p v-if="item.withheld" class="stand__none">{{ t(`workforce.memory.withheld.${item.withheld}`) }}</p>
      <blockquote v-else class="stand__words" :class="`is-${size}`"><bdi>{{ item.text }}</bdi></blockquote>
      <ul v-if="notes.length > 0" class="stand__notes"><li v-for="note in notes" :key="note">{{ isolateFigures(note) }}</li></ul>
      <LifeOfIt class="stand__life" :item="item" :hue="HUES[item.layer] ?? 'sky'" />
    </div>
  </Tile>
</template>

<style scoped>
.stand { display: flex; flex: 1 1 auto; flex-direction: column; align-items: start; gap: var(--space-4); }
.stand__words { margin: 0; padding: 0; max-inline-size: 46ch; line-height: var(--leading-head); font-weight: var(--weight-name); white-space: pre-line; overflow-wrap: anywhere; }
.stand__words.is-few { max-inline-size: 22ch; font-size: var(--type-6); line-height: var(--leading-tight); }
.stand__words.is-short { font-size: var(--type-5); }
.stand__words.is-middle { font-size: var(--type-4); }
.stand__words.is-long { max-inline-size: 72ch; font-size: var(--type-3); line-height: var(--leading-read); font-weight: var(--weight-text); }
.stand__none { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); color: var(--text-2); }
.stand__notes { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.stand__life { inline-size: 100%; margin-block-start: auto; padding-block-start: var(--space-5); }
@media (max-width: 1240px) { .stand__words.is-few { max-inline-size: 46ch; font-size: var(--type-5); line-height: var(--leading-head); } }
@media (max-width: 640px) { .stand__words.is-short { font-size: var(--type-4); } }
</style>
