<script setup>
/*
 * What is on record in one country: people, premises, an agent. What was counted of each stands large, since that is what a rule reads,
 * and under it the time it has run up to the day looked at. A record nobody confirmed is hatched. What nobody counted is left out and
 * never read as none.
 */
import { computed } from 'vue';
import Stretch from '../../marks/Stretch.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { periodText, provenanceOf, provenanceTone } from '../../../lib/records.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The records with `says`, `facts` (sentences of what was counted) and `source_note`. */
    records: { type: Array, required: true },
    /** The day looked at: a record without an end runs up to it. */
    asOf: { type: String, required: true },
    mayWrite: { type: Boolean, default: false },
});
defineEmits(['confirm', 'correct', 'end']);
const { t, locale } = useI18n();

const at = (day) => Date.parse(`${day}T00:00:00Z`);
const start = computed(() => Math.min(...props.records.map((one) => at(one.effective_from ?? props.asOf))));
const span = computed(() => Math.max(1, ...props.records.map((one) => at(one.effective_to ?? props.asOf)), at(props.asOf)) - start.value || 1);
const share = (from, to) => `${Math.min(100, Math.max(1, ((to - from) / span.value) * 100))}%`;
const laneOf = (one) => {
    const from = at(one.effective_from ?? props.asOf), to = Math.max(from, at(one.effective_to ?? props.asOf));

    return { marginInlineStart: from === start.value ? 0 : share(start.value, from), inlineSize: share(from, to) };
};
</script>

<template>
  <ul class="presences">
    <li v-for="record in records" :key="record.id">
      <div class="presences__head"><h4>{{ isolateFigures(record.says) }}</h4><StatusChip :tone="provenanceTone(record)" :label="t(`legal.shared.${provenanceOf(record)}`)" /></div>
      <ul v-if="record.facts.length > 0" class="presences__facts"><li v-for="fact in record.facts" :key="fact">{{ isolateFigures(fact) }}</li></ul>
      <div class="presences__lane" aria-hidden="true"><Stretch :look="record.is_confirmed ? 'full' : 'open'" :hue="record.is_confirmed ? 'teal' : 'amber'" :round="7" :style="laneOf(record)" /></div>
      <p>{{ isolateFigures(periodText(record, { t, locale })) }}<template v-if="record.source_note"><br><bdi>{{ record.source_note }}</bdi></template></p>
      <div v-if="mayWrite" class="presences__acts">
        <UiButton v-if="!record.is_confirmed" size="sm" @click="$emit('confirm', record)">{{ t('legal.shared.confirm') }}</UiButton>
        <UiButton size="sm" variant="ghost" @click="$emit('correct', record)">{{ t('legal.shared.correct') }}</UiButton>
        <UiButton v-if="record.effective_to === null" size="sm" variant="ghost" @click="$emit('end', record)">{{ t('legal.shared.end') }}</UiButton>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.presences { display: grid; gap: var(--space-5); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.presences > li + li { padding-block-start: var(--space-5); border-block-start: 1px solid var(--line); }
.presences__head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-1) var(--space-3); }
h4 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-head); }
.presences__facts { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-head); }
.presences__lane { margin-block: var(--space-3) var(--space-2); border-radius: var(--corner-pill); background: var(--up); }
.presences__lane > .stretch { block-size: 14px; }
p { margin: 0; color: var(--text-2); }
.presences__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-3); }
</style>
