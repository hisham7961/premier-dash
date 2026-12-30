<script setup>
/*
 * What is missing for the duties nobody can decide, by the piece and not by the duty: one record can settle several. Each says why it
 * is not known, which duties wait for it, and leads to where it is recorded.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import { isolateFigures } from '../../figureText.js';
import { formatList } from '../../../lib/format.js';
import { inOneLine, pieceName, said, wayOut } from '../../../lib/legalDuty.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The duties of the list whose answer is not known. */
    duties: { type: Array, required: true },
});
const { t, locale } = useI18n();

const pieces = computed(() => {
    const by = new Map();
    for (const duty of props.duties) {
        for (const piece of duty.missing.filter(({ stops }) => stops !== 'date')) {
            const name = pieceName(piece, { t, locale: locale.value }), key = `${name}|${piece.remediation.path}`;
            if (!by.has(key)) by.set(key, { key, name, why: said(piece.why, locale.value), path: piece.remediation.path, waits: [] });
            by.get(key).waits.push(inOneLine([said(duty.title, locale.value), inLocale(duty.place, 'name', locale.value)], locale.value));
        }
    }

    return [...by.values()].sort((a, b) => b.waits.length - a.waits.length);
});
const word = (path) => (path.startsWith('/legal/entities') ? t('legal.applies.recordIt') : wayOut(path, t));
</script>

<template>
  <ul class="pieces">
    <li v-for="piece in pieces" :key="piece.key">
      <b><bdi>{{ piece.name }}</bdi></b>
      <span>{{ isolateFigures(piece.why) }} <OpenableName v-if="piece.path" :to="piece.path" class="pieces__way">{{ word(piece.path) }}</OpenableName></span>
      <small>{{ isolateFigures(formatList(piece.waits, locale)) }}</small>
    </li>
  </ul>
</template>

<style scoped>
.pieces { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.pieces b { display: block; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-head); }
.pieces small { display: block; margin-block-start: var(--space-1); font-size: var(--type-1); }
.pieces__way { font-weight: var(--weight-name); color: inherit; text-underline-offset: 4px; }
</style>
