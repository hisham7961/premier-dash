<script setup>
/* The same matter as other guardians see it, each in its own words, and how many see it on figures this reader may not. */
import CenterRegion from '../CenterRegion.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SeverityChip from '../SeverityChip.vue';
import { guardianAt } from '../../../lib/strategy/guard.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ incident: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const said = (one) => sentenceOf(one, locale.value);
</script>

<template>
  <CenterRegion :title="t('strategy.guard.incident.parts')" :subtitle="t('strategy.guard.incident.partsNote')">
    <ul class="parts">
      <li v-for="one in incident.also_seen_by" :key="one.guardian">
        <h3><OpenableLink class="way" :to="guardianAt(one.guardian)">{{ said(one.guardian_name) }}</OpenableLink><SeverityChip :severity="one.severity" /></h3>
        <p><strong>{{ isolateFigures(said(one.title)) }}</strong></p>
        <p>{{ isolateFigures(said(one.said)) }}</p>
      </li>
    </ul>
    <p v-if="incident.parts_withheld > 0" class="withheld">{{ tn('strategy.guard.incident.partsWithheld', incident.parts_withheld) }}</p>
  </CenterRegion>
</template>

<style scoped>
.parts { margin: 0; padding: 0; list-style: none; }
.parts li { padding: 10px 0; }
.parts li + li { border-block-start: 1px solid var(--border); }
.parts h3 { display: flex; flex-wrap: wrap; align-items: center; gap: 0 12px; margin: 0; font-size: 14px; }
.parts p { margin: 2px 0 0; max-width: 46rem; font-size: 14px; line-height: 1.7; }
.way { display: inline-flex; align-items: center; min-height: 40px; font-weight: 600; color: var(--brand-ink); }
.withheld { margin: 8px 0 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
</style>
