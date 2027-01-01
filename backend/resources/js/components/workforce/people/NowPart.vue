<script setup>
/*
 * What an employee has before it and what it made last, beside its lines and its skills. With neither work nor a result
 * one line says so, with the first step at its end (a draft can be given none, so its line is the sentence alone), and the rest takes the room. That nothing is in its hands stands
 * under what it made, for the lead tells it only to whoever may know how it fared.
 */
import { computed } from 'vue';
import LinesPart from './LinesPart.vue';
import OfficerPart from './OfficerPart.vue';
import Piece from '../../layout/Piece.vue';
import ResultsPart from './ResultsPart.vue';
import SkillsPart from './SkillsPart.vue';
import StateBlock from '../../StateBlock.vue';
import UiButton from '../../UiButton.vue';
import WorkPart from './WorkPart.vue';
import { useI18n } from '../../../i18n/index.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';

const props = defineProps({
    one: { type: Object, required: true },
    /** Opens the window that gives it work, or null for whoever may give none. */
    give: { type: Function, default: null },
});

const { t } = useI18n();
const word = (key) => t(`workforce.people.employee.${key}`);
const who = `d${props.one.id}`;
const work = useWorkforceResource((ask) => ask('/orders', { who, stage: 'open', per_page: 6 }));
const results = useWorkforceResource((ask) => ask('/results', { who, per_page: 5 }));
/** Nothing, and known to be nothing. */
const none = (read) => read.data.value?.data.length === 0;
const noWork = computed(() => none(work));
const noResult = computed(() => none(results));
/** A draft has nearly always neither, so until both have answered the one line keeps its place and no two pieces come and go. */
const isAsking = computed(() => props.one.state === 'draft' && [work, results].some((read) => !read.data.value && !read.error.value));
/** The skills stand on the side that has room: under the results where the other side has more than the work. */
const isFull = computed(() => noResult.value || isAsking.value || props.one.officer !== null || props.one.leads.length + props.one.manages.length + props.one.reviews.length > 0);
</script>

<template>
  <div class="now">
    <Piece v-if="isAsking" class="now__none"><StateBlock state="loading" :rows="1" /></Piece>
    <Piece v-else-if="noWork && noResult" as="section" class="now__none" :aria-label="word('work')">
      <p>{{ word('nothingYet') }}</p>
      <UiButton v-if="give && one.state !== 'draft'" size="sm" @click="give">{{ word('give') }}</UiButton>
    </Piece>
    <div class="now__column">
      <OfficerPart :one="one" />
      <WorkPart v-if="(!noWork || results.error.value) && !isAsking" :who="who" :resource="work"><p v-if="noResult" class="now__quiet">{{ word('resultsNone') }}</p></WorkPart>
      <LinesPart :one="one" />
      <SkillsPart v-if="!isFull" :one="one" />
    </div>
    <div class="now__column">
      <ResultsPart v-if="!noResult && !isAsking" :one="one" :resource="results"><p v-if="noWork" class="now__quiet">{{ word('workNone') }}</p></ResultsPart>
      <SkillsPart v-if="isFull" :one="one" />
    </div>
  </div>
</template>

<style scoped>
.now { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-2); align-items: start; }
.now__none { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3) var(--space-4); grid-column: 1 / -1; min-block-size: 72px; padding: var(--space-3) var(--space-6); }
.now__none p { margin: 0; font-size: var(--type-3); line-height: var(--leading-body); font-weight: var(--weight-name); }
.now__column { display: flex; flex-direction: column; gap: var(--space-2); min-width: 0; }
.now__column:empty { display: none; }
.now__quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 1000px) { .now { grid-template-columns: minmax(0, 1fr); } }
</style>
