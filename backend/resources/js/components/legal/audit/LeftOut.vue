<script setup>
/*
 * What a check met and did not judge. Each line begins with what it counts, documents or days or
 * accounts, so its number stands before it. A line about the check itself has none.
 */
import { computed } from 'vue';
import { isolateFigures } from '../../figureText.js';
import { formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalAudit.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    title: { type: String, required: true },
    /** `{ count, en, ar }` */
    notes: { type: Array, required: true },
});

const { locale } = useI18n();
const counted = computed(() => props.notes.some(({ count }) => count !== null));
</script>

<template>
  <div class="left">
    <p class="left__title">{{ title }}</p>
    <ul class="left__notes" :class="{ 'left__notes--counted': counted }">
      <li v-for="note in notes" :key="note.en">
        <span v-if="counted" class="left__count figures">{{ note.count === null ? '' : formatNumber(note.count, { locale }) }}</span>
        <span>{{ isolateFigures(inLanguage(locale, note.en, note.ar)) }}</span>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.left__title { margin: 0; font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.left__notes { display: grid; gap: var(--space-1); margin: var(--space-1) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.left__notes--counted { grid-template-columns: max-content minmax(0, 1fr); column-gap: var(--space-3); }
.left__notes--counted li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; }
.left__notes span { max-width: 76ch; }
.left__count { font-weight: 500; text-align: end; color: var(--text); }
</style>
