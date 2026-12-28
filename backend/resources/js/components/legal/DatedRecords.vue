<script setup>
/*
 * Dated records about one thing, a line each: what it says, for how long, who stands behind it, and
 * what a person can do to it.
 */
import StatusChip from '../StatusChip.vue';
import UiButton from '../UiButton.vue';
import { useI18n } from '../../i18n/index.js';
import { isolateFigures } from '../figureText.js';
import { periodText, provenanceOf, provenanceTone } from '../../lib/records.js';

defineProps({
    /** `{ id, says, note?, provenance, is_confirmed, effective_from, effective_to }` */
    records: { type: Array, required: true },
    mayWrite: { type: Boolean, default: false },
    /** Suggestions, which a person accepts or leaves out. */
    proposed: { type: Boolean, default: false },
    /** Whether the page has a form for another record to take the place of one of these. */
    correctable: { type: Boolean, default: false },
});
defineEmits(['confirm', 'correct', 'end']);

const { t, locale } = useI18n();
</script>

<template>
  <ul class="dated" :class="{ 'dated--written': mayWrite }">
    <li v-for="record in records" :key="record.id">
      <div class="dated__what">
        <span class="dated__says">{{ isolateFigures(record.says) }}</span>
        <span class="dated__when">{{ isolateFigures(periodText(record, { t, locale })) }}</span>
        <span v-if="record.note" class="dated__note"><bdi>{{ record.note }}</bdi></span>
      </div>
      <StatusChip :tone="provenanceTone(record)" :label="t(`legal.shared.${provenanceOf(record)}`)" />
      <div v-if="mayWrite" class="dated__acts">
        <UiButton v-if="!record.is_confirmed" size="sm" @click="$emit('confirm', record)">{{ t(proposed ? 'legal.shared.accept' : 'legal.shared.confirm') }}</UiButton>
        <UiButton v-if="correctable" size="sm" variant="ghost" @click="$emit('correct', record)">{{ t('legal.shared.correct') }}</UiButton>
        <UiButton v-if="record.effective_to === null" size="sm" variant="ghost" @click="$emit('end', record)">{{ t(proposed ? 'legal.shared.refuse' : 'legal.shared.end') }}</UiButton>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.dated { container-type: inline-size; display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.dated > li {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: baseline;
    gap: var(--space-1) var(--space-4);
}
.dated__says { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.dated__when { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.dated__note { display: block; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.dated__acts { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: var(--space-1); margin-inline-start: calc(-1 * var(--space-1)); }
.dated__acts:empty { display: none; }
@container (min-width: 36rem) {
    /* One width for the buttons of every line, so that the words before them stand in a column. */
    .dated--written > li { grid-template-columns: minmax(0, 1fr) auto minmax(10rem, auto); }
    .dated__acts { grid-column: 3; justify-content: flex-end; }
}
</style>
