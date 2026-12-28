<script setup>
/*
 * What is said about a company, a brand or somebody else, a line each: what it is, what it says, and what
 * that rests on. Two sources that disagree stand beside one another, each on a ground of its own, and neither replaces the
 * other. What most of the lines rest on is said once under them.
 */
import { ref } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import EvidenceDialog from './EvidenceDialog.vue';
import FactValue from './FactValue.vue';
import StandingChip from './StandingChip.vue';
import UiButton from '../UiButton.vue';
import UsualLine from './UsualLine.vue';
import { countryName } from '../../lib/countries.js';
import { provideUsual } from '../../composables/useUsual.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /**
     * `[{ key, title, says, note? }]`. `says` is a fact as `FactValue` takes it, or several that disagree,
     * each with `standing`, and where there are such `place`, `confidence` and `evidence` (that there is some).
     */
    rows: { type: Array, required: true },
    /** Where the server answers with what a saying rests on: `(row, fact) => '/brands/3/evidence?of=name'`. Without it nothing is offered. */
    evidenceAt: { type: Function, default: null },
});

/** What is open: `{ path, what }`. */
const opened = ref(null);

const { t, locale } = useI18n();
const each = (row) => [row.says ?? { standing: 'unknown' }].flat();
const usual = provideUsual(() => props.rows.flatMap((row) => [row.says].flat()));
</script>

<template>
  <div class="statements">
    <ul>
      <li v-for="row in rows" :key="row.key" :class="{ 'is-disputed': each(row).length > 1 }">
        <div class="statements__head">
          <h3><bdi>{{ row.title }}</bdi></h3>
          <StandingChip v-if="each(row).length > 1" standing="conflicting" />
          <p v-if="row.note">{{ row.note }}</p>
        </div>
        <div class="statements__says">
          <div v-for="(fact, index) in each(row)" :key="index" class="statements__one">
            <FactValue :fact="fact" />
            <span v-if="fact.place" class="statements__place">{{ countryName(fact.place, locale) }}</span>
            <ConfidenceNote v-if="fact.confidence" :confidence="fact.confidence" />
            <UiButton v-if="fact.evidence && evidenceAt" size="sm" variant="ghost" :aria-label="t('strategy.parts.evidence.openOf', { what: row.title })" @click="opened = { path: evidenceAt(row, fact), what: row.title }">{{ t('strategy.parts.evidence.open') }}</UiButton>
          </div>
        </div>
        <div v-if="$slots.acts" class="statements__acts"><slot name="acts" :row="row" /></div>
      </li>
    </ul>
    <UsualLine :usual="usual" />
    <EvidenceDialog v-if="evidenceAt" :path="opened?.path ?? null" :what="opened?.what ?? null" @close="opened = null" />
  </div>
</template>

<style scoped>
.statements { container-type: inline-size; display: grid; gap: var(--space-4); padding: var(--box-inset, var(--space-5)); background: var(--box-ground, var(--tile)); border-radius: var(--corner-tile); }
.statements ul { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; }
.statements li { display: grid; gap: var(--space-1) var(--space-5); }
.statements__head { display: flex; flex-wrap: wrap; align-content: start; align-items: center; gap: var(--space-1) var(--space-3); min-width: 0; }
.statements__head h3 { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-2); overflow-wrap: anywhere; }
.statements__head p { flex-basis: 100%; margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.statements__says { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: var(--space-2); min-width: 0; }
.statements__one { display: grid; align-content: start; justify-items: start; gap: var(--space-1); min-width: 0; }
.is-disputed .statements__one { padding: var(--space-3) var(--space-4); border-radius: var(--corner-inner); background: var(--up); }
.statements__one > :deep(.btn) { margin-inline-start: calc(-1 * var(--space-3)); }
.statements__place { font-size: var(--type-1); color: var(--text-3); }
.statements__acts { display: flex; flex-wrap: wrap; align-content: start; gap: var(--space-2); }
.statements__acts:empty { display: none; }
@container (min-width: 40rem) {
    .statements li { grid-template-columns: minmax(0, 13rem) minmax(0, 1fr) auto; }
}
</style>
