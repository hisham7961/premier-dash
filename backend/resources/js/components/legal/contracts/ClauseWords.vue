<script setup>
/*
 * The clauses of a contract as they read, numbered as on its paper.
 *
 * A place nobody has filled keeps its square brackets and is marked. A contract in two languages is
 * read in both at once, clause by clause, because whoever approves it compares them. Under a clause
 * stands what cannot be seen in its words: that a model wrote them, that they are not those of the
 * approved template, and the rule they rest on.
 */
import { computed } from 'vue';
import StatusChip from '../../StatusChip.vue';
import { atOpenPlaces, clauseIn, writtenIn } from '../../../lib/contractTexts.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { named } from '../../../lib/legalWords.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    clauses: { type: Array, required: true },
    /** en | ar | both */
    language: { type: String, required: true },
    /** A draft says which of its clauses are not as the approved template has them. */
    draft: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const openable = useOpenable();

const languages = computed(() => writtenIn(props.language, locale.value));
const numberOf = (at) => formatNumber(at + 1, { locale: locale.value });
const word = (key, values) => t(`legal.contractText.clause.${key}`, values);

const sides = (clause) => languages.value.map((language) => ({ language, direction: language === 'ar' ? 'rtl' : 'ltr', ...clauseIn(clause, language) }));
const ruleOf = ({ rests_on: rule }) => isolateFigures(t('legal.contractText.versionOf', { title: named(inLocale(rule, 'title', locale.value)), n: rule.version }));
const history = (clause) => {
    if (clause.by === 'model') return null;
    if (clause.model) return word('takenOver', { who: named(clause.taken_over_by), when: formatDateTime(clause.taken_over_at, locale.value) });

    return props.draft && clause.by === 'person' ? word('changed') : null;
};
</script>

<template>
  <ol class="clauses">
    <li v-for="(clause, at) in clauses" :key="clause.key" class="clause">
      <div class="clause__sides">
        <div v-for="side in sides(clause)" :key="side.language" :lang="side.language" :dir="side.direction" class="side">
          <h3 class="side__heading"><bdi class="figures">{{ numberOf(at) }}.</bdi> {{ isolateFigures(side.heading) }}</h3>
          <p v-if="side.words" class="side__words"><template v-for="(piece, index) in atOpenPlaces(side.words)" :key="index"><mark v-if="piece.open">{{ piece.words }}</mark><template v-else>{{ isolateFigures(piece.words) }}</template></template></p>
          <p v-else class="side__none">{{ word('notWritten') }}</p>
        </div>
      </div>

      <div v-if="clause.by === 'model' || history(clause) || clause.rests_on || $slots.acts" class="clause__about">
        <StatusChip v-if="clause.by === 'model'" tone="warning" :label="inLocale(clause.by_label, 'name', locale)" />
        <p v-if="history(clause)">{{ isolateFigures(history(clause)) }}</p>
        <p v-if="clause.rests_on" :class="{ 'clause__old': !clause.rests_on.in_force }">
          {{ word('restsOn') }}
          <router-link v-if="openable(clause.rests_on.to)" :to="clause.rests_on.to">{{ ruleOf(clause) }}</router-link>
          <template v-else>{{ ruleOf(clause) }}</template>
          <template v-if="!clause.rests_on.in_force">({{ word('noLongerInForce') }})</template>
        </p>
        <div v-if="$slots.acts" class="clause__acts"><slot name="acts" :clause="clause" :nth="numberOf(at)" /></div>
      </div>
    </li>
  </ol>
</template>

<style scoped>
.clauses {
    container-type: inline-size;
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border-radius: var(--radius-lg);
}
.clause { display: grid; gap: var(--space-2); padding: var(--space-4) var(--space-4); border-block-end: 1px solid var(--border); }
.clause:last-child { border-block-end: 0; }
.clause__sides { display: grid; gap: var(--space-3) var(--space-6); }
.side { min-width: 0; }
.side__heading { margin: 0 0 var(--space-1); font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-word); color: var(--text); overflow-wrap: anywhere; }
.side__words { margin: 0; max-width: 44rem; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); white-space: pre-line; overflow-wrap: anywhere; }
.side__none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--warning-text); }
/* Under an open place, a line as on the paper, so that it is found without its colour. */
mark { padding-block-end: var(--space-1); color: var(--warning-text); font-weight: var(--weight-word); background: none; border-block-end: 1.5px dotted currentColor; }
.clause__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.clause__about p { margin: 0; }
.clause__about a { font-weight: var(--weight-word); color: var(--brand-ink); text-decoration-line: underline; }
.clause__old { color: var(--warning-text); }
.clause__acts { display: flex; flex-wrap: wrap; gap: var(--space-1); margin-inline-start: auto; margin-block: calc(-1 * var(--space-1)); }
.clause__acts:empty { display: none; }
@container (min-width: 44rem) {
    .clause__sides:has(> :nth-child(2)) { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
}
</style>
