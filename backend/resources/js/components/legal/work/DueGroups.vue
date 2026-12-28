<script setup>
/*
 * Work under the time it is due in, the late first. What is overdue is never put behind a press; of the rest the first
 * few are in view. How far along most of it is stands once under them all.
 */
import FirstFew from '../../FirstFew.vue';
import ListNotes from '../ListNotes.vue';
import { said } from '../../../lib/legalDuty.js';
import { WORK_TONES } from '../../../lib/legalWork.js';
import { useI18n } from '../../../i18n/index.js';
import { useUsualState } from '../../../composables/useUsualState.js';

const props = defineProps({
    /** From `byDue()`: `[{ code, words, items }]`. A group with no words has no name of its own. */
    groups: { type: Array, required: true },
    label: { type: String, required: true },
    /** The key of the one an address asked for. */
    named: { type: String, default: null },
    notes: { type: Array, default: () => [] },
});

const { locale } = useI18n();
const stateOf = (item) => (WORK_TONES[item.state.code] ? { state: said(item.state, locale.value), tone: WORK_TONES[item.state.code] } : { state: null });
const { isSaid, usual } = useUsualState(() => props.groups.flatMap(({ items }) => items.map(stateOf)).filter(({ state }) => state));
</script>

<template>
  <div class="groups">
    <section v-for="group in groups" :key="group.code" class="group" :aria-label="group.words ? said(group.words, locale) : label">
      <h2 v-if="group.words" class="group__name" :class="{ 'group__name--late': group.code === 'overdue' }">{{ said(group.words, locale) }}</h2>
      <FirstFew v-slot="{ rows: shown }" :rows="group.items" :most="group.code === 'overdue' ? group.items.length : 6" :named="group.items.findIndex(({ key }) => key === named)" inset>
        <ul>
          <li v-for="item in shown" :id="item.key" :key="item.key"><slot :item="item" :state="isSaid(stateOf(item))" /></li>
        </ul>
      </FirstFew>
    </section>
    <ListNotes :notes="[...usual, ...notes]" class="groups__notes" />
  </div>
</template>

<style scoped>
.groups ul { margin: 0; padding: 0; list-style: none; }
.group + .group { margin-block-start: var(--space-4); }
.group__name { margin: 0; padding: var(--space-3) var(--table-inset, var(--space-5)) var(--space-1); font-size: var(--type-1); font-weight: 500; line-height: var(--leading-body); color: var(--text-2); }
.group__name--late { color: var(--critical); }
.groups__notes { padding-block-end: var(--space-4); }
</style>
