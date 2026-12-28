<script setup>
/* The words themselves, whole, and above them whatever a reader has to know before relying on them. */
import { computed } from 'vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import StateMark from '../shared/StateMark.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { wordOf } from '../../../lib/workforce/memory.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ item: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.item.${key}`, values);
const when = (at) => formatDateTime(at, locale.value);
const notes = computed(() => {
    const its = props.item;
    const { forgotten, hold, ended } = its;

    return [
        its.state === 'proposed' && { key: 'waits', text: word('waitsFor') },
        its.out_of_date && { key: 'late', warns: true, text: wordOf(t, 'outOfDate', its.out_of_date) },
        its.flags.length > 0 && !its.withheld && { key: 'flags', warns: true, text: t('workforce.memory.flagged') },
        ended && { key: 'ended', text: [`${word('ended', { when: when(ended.at) })}.`, ended.why && asWritten(ended.why)].filter(Boolean).join(' ') },
        its.replaced_by_id !== null && { key: 'replaced', text: word('replacedBy'), to: `/workforce/memory/${its.replaced_by_id}` },
        forgotten && { key: 'forgotten', text: word('forgotten', { when: when(forgotten.at), why: word(`forgottenWhy.${forgotten.why}`) }) },
        hold && { key: 'hold', text: [word('holdOn', { when: when(hold.at) }), hold.why && asWritten(hold.why)].filter(Boolean).join(' ') },
    ].filter(Boolean);
});
</script>

<template>
  <div class="stand">
    <StateMark of="knowledge" :state="item.state" />
    <p v-if="item.withheld" class="stand__none">{{ t(`workforce.memory.withheld.${item.withheld}`) }}</p>
    <blockquote v-else class="stand__words"><bdi>{{ item.text }}</bdi></blockquote>
    <ul v-if="notes.length > 0" class="stand__notes">
      <li v-for="note in notes" :key="note.key" :class="{ warns: note.warns }">{{ isolateFigures(note.text) }} <OpenableLink v-if="note.to" :to="note.to">{{ word('readNow') }}</OpenableLink></li>
    </ul>
  </div>
</template>

<style scoped>
.stand { padding: var(--space-4) var(--space-5); background: var(--surface); border-radius: var(--radius-md); }
.stand__words { margin: var(--space-3) 0 0; padding: 0; max-width: 72ch; font-size: var(--type-3); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.stand__none { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); color: var(--text-muted); }
.stand__notes { list-style: none; margin: var(--space-3) 0 0; padding: var(--space-3) 0 0; border-block-start: 1px solid var(--border); display: grid; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.stand__notes .warns { color: var(--warning-text); font-weight: 500; }
.stand__notes a { color: var(--brand-ink); text-decoration-line: underline; font-weight: 500; }
</style>
