<script setup>
/*
 * The record of a company as a board: a cell a part, and in it a mark for each thing that part asks for. Full is on record and
 * checked, hatched is on record and nobody checked it, open is not on record, and what is there and falls short is in coral.
 * A cell opens on what it lacks; one where something is wrong stands open.
 */
import { computed } from 'vue';
import LackList from './LackList.vue';
import OpenableLink from '../OpenableLink.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { formatList } from '../../../lib/format.js';
import { nameOf, PART_TONES } from '../../../lib/entityWords.js';
import { partOf, partPath } from '../../../lib/entityParts.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `sections` of the company's overview. */
    sections: { type: Array, required: true },
    entity: { type: Number, required: true },
});

const { t, tn, locale } = useI18n();

const COUNTS = [
    ['falls_short', 'fallsShort', { look: 'full', hue: 'coral' }], ['not_recorded', 'notRecorded', { look: 'empty', hue: 'chalk' }],
    ['withheld', 'withheld', { look: 'unknown', hue: 'graphite' }], ['to_check', 'toCheck', { look: 'open', hue: 'sky' }], ['on_record', 'onRecord', { look: 'full', hue: 'sky' }],
];
const cells = computed(() => props.sections.map((section) => ({
    key: section.key,
    name: nameOf(section, locale.value),
    marks: [...COUNTS].reverse().flatMap(([count, , look]) => Array.from({ length: section[count] }, (_, n) => ({ key: `${count}-${n}`, ...look }))),
    about: formatList(COUNTS.filter(([count]) => section[count] > 0).map(([count, word]) => tn(`legal.twin.${word}`, section[count])), locale.value) || t('legal.twin.partEmpty'),
    section,
})));
</script>

<template>
  <ul class="board">
    <li v-for="cell in cells" :key="cell.key" class="board__cell">
      <details :open="cell.section.state === 'confirmed' || undefined">
        <summary>
          <span class="board__name">{{ cell.name }}</span>
          <StatusChip v-if="['confirmed', 'unknown'].includes(cell.section.state)" :tone="PART_TONES[cell.section.state]" :label="t(`legal.twin.state.${cell.section.state}`)" />
          <span v-else class="sr-only">{{ t(`legal.twin.state.${cell.section.state}`) }}</span>
          <span class="board__marks" aria-hidden="true"><Stretch v-for="mark in cell.marks" :key="mark.key" class="board__mark" :look="mark.look" :hue="mark.hue" :round="6" /></span>
          <span class="board__about">{{ cell.about }}</span>
        </summary>
        <div class="board__within">
          <LackList v-if="cell.section.findings.some(({ state }) => state !== 'healthy')" :findings="cell.section.findings" />
          <p v-else-if="cell.section.state === 'healthy'">{{ t('legal.twin.partWhole') }}</p>
          <OpenableLink :to="partPath(entity, partOf(cell.key))">{{ t('legal.twin.open', { part: cell.name }) }}</OpenableLink>
        </div>
      </details>
    </li>
  </ul>
</template>

<style scoped>
.board { columns: 19rem; column-gap: var(--space-6); margin: 0; padding: 0; list-style: none; }
.board__cell { min-width: 0; padding-block-end: var(--space-4); break-inside: avoid; }
.board summary { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: var(--space-2); padding-block: var(--space-2); cursor: pointer; list-style: none; }
.board summary::before { content: none; }
.board summary:focus-visible { outline: 2px solid var(--signal-ink); outline-offset: -2px; border-radius: var(--corner-inner); }
.board__name { font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.board__marks { grid-column: 1 / -1; display: flex; gap: var(--space-1); }
.board__mark { flex: 0 1 40px; block-size: 14px; }
.board__about { grid-column: 1 / -1; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.board__within { padding-block-end: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.board__within p { margin: 0; color: var(--text-2); }
.board__within a { display: inline-block; margin-block-start: var(--space-2); font-weight: var(--weight-name); color: var(--text); }
</style>
