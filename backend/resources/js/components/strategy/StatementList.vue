<script setup>
/*
 * What is said about a company, a brand or somebody else, a row each: what it is, what it says, and what
 * that rests on. Two sources that disagree stand beside one another, and neither replaces the other.
 */
import { ref } from 'vue';
import ConfidenceNote from './ConfidenceNote.vue';
import EvidenceDialog from './EvidenceDialog.vue';
import FactValue from './FactValue.vue';
import StandingChip from './StandingChip.vue';
import UiButton from '../UiButton.vue';
import { countryName } from '../../lib/countries.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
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
</script>

<template>
  <div>
    <ul class="statements">
      <li v-for="row in rows" :key="row.key">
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
    <EvidenceDialog v-if="evidenceAt" :path="opened?.path ?? null" :what="opened?.what ?? null" @close="opened = null" />
  </div>
</template>

<style scoped>
.statements { container-type: inline-size; margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.statements li { display: grid; gap: 8px 20px; padding: 14px 16px; }
.statements li + li { border-block-start: 1px solid var(--border); }
.statements__head { display: flex; flex-wrap: wrap; align-content: start; align-items: center; gap: 4px 10px; min-width: 0; }
.statements__head h3 { margin: 0; font-size: 14px; line-height: 1.6; font-weight: 600; color: var(--text-muted); overflow-wrap: anywhere; }
.statements__head p { flex-basis: 100%; margin: 0; font-size: 13px; line-height: 1.6; color: var(--text-muted); }
.statements__says { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 13rem), 1fr)); gap: 12px 20px; min-width: 0; }
.statements__one { display: grid; align-content: start; justify-items: start; gap: 4px; min-width: 0; }
.statements__one + .statements__one { padding-block-start: 12px; border-block-start: 1px dashed var(--border-strong); }
.statements__one > :deep(.btn) { margin-inline-start: -10px; color: var(--brand-ink); }
.statements__place { font-size: 13px; color: var(--text-muted); }
.statements__acts { display: flex; flex-wrap: wrap; align-content: start; gap: 6px; }
.statements__acts:empty { display: none; }
@container (min-width: 40rem) {
    .statements li { grid-template-columns: minmax(0, 13rem) minmax(0, 1fr) auto; }
    .statements__one + .statements__one { padding-block-start: 0; padding-inline-start: 20px; border-block-start: 0; border-inline-start: 1px dashed var(--border-strong); }
}
</style>
