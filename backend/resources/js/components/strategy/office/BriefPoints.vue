<script setup>
/*
 * The points of a brief: each with how grave it is, its day, the way to its page, what it rests on, and that it
 * no longer holds where that was corrected or is out of date since.
 */
import { computed } from 'vue';
import EvidenceList from '../EvidenceList.vue';
import FirstFew from '../../FirstFew.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import RowList from '../../legal/RowList.vue';
import SeverityChip from '../SeverityChip.vue';
import UiButton from '../../UiButton.vue';
import { evidenceOf } from '../../../lib/strategy/office.js';
import { figureNotes } from '../../../lib/figureNotes.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    facts: { type: Array, required: true },
    /** `{ rows, withheld }` of the whole brief. */
    evidence: { type: Object, default: null },
    /** `useBriefWork`, where this reader makes something of a point. */
    work: { type: Object, default: null },
    /** How many are in view until somebody asks for the others. What presses most comes first. */
    most: { type: Number, default: 10 },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.office.${key}`, values);

/** Its day, and that it is old in the same breath. */
function dayOf({ on, stale }) {
    const when = on ? formatDate(on, locale.value) : null;
    if (!stale) return when;

    return { tone: 'danger', text: t(stale === 'corrected' ? 'strategy.parts.evidence.corrected' : 'strategy.parts.fresh.old', { when: when ?? t('strategy.parts.fresh.unknown') }) };
}
const rows = computed(() => props.facts.map((fact) => {
    const said = sentenceOf(fact.said, locale.value);

    return {
        key: fact.key, fact, said, name: said, to: fact.link,
        about: [
            dayOf(fact),
            // The sentence says the figure. What it leaves out is only on what the figure rests.
            ...(fact.figure ? figureNotes([{ label: '', metric: fact.figure.metric }], { t, locale: locale.value, basis: true }).map(({ text }) => text).filter((text) => !said.includes(text)) : []),
        ].filter(Boolean),
        evidence: evidenceOf(props.evidence, fact),
    };
}));
</script>

<template>
  <FirstFew v-slot="{ rows: shown }" :rows="rows" :most="most">
    <RowList :rows="shown">
      <template #within="{ row }"><FoldedPart v-if="row.evidence" :label="word('brief.evidence')"><EvidenceList :evidence="row.evidence" /></FoldedPart></template>
      <template #aside="{ row }">
        <div class="beside">
          <!-- That nothing presses needs no chip on every point. -->
          <SeverityChip v-if="row.fact.severity && row.fact.severity !== 'low'" :severity="row.fact.severity" />
          <UiButton v-if="work?.mayFollowUp.value" size="sm" variant="ghost" :aria-label="word('acts.followUpOf', { what: row.said })" :loading="work.dialog.opening.value === row.key" @click="work.followUp(row.fact)">{{ word('acts.followUp') }}</UiButton>
        </div>
      </template>
    </RowList>
  </FirstFew>
</template>

<style scoped>
.beside { display: flex; align-items: center; gap: var(--space-1) var(--space-2); margin-block: calc(-1 * var(--space-1)); }
@media (max-width: 640px) {
    /* Beneath the point, and in line with its words where the button stands alone. */
    .beside { flex-basis: 100%; margin-block: calc(-1 * var(--space-1)) calc(-1 * var(--space-2)); }
    .beside > button:first-child { margin-inline-start: calc(-1 * var(--space-3)); }
}
</style>
