<script setup>
/* Every finding of an incident: what it says, its days, how it was worked out, what it does not cover, and the way to the records. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FirstFew from '../../FirstFew.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { spanOf } from '../../../lib/strategy/guard.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ incident: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.guard.incident.${key}`, values);
const said = (one) => sentenceOf(one, locale.value);
const listed = computed(() => props.incident.findings.map((one) => ({
    ...one, about: [spanOf(one.days, locale.value), one.data_as_of ? `${word('dataAsOf')} ${formatDateTime(one.data_as_of, locale.value)}` : null].filter(Boolean),
    to: one.look_at?.where?.route ? { path: one.look_at.where.route, query: one.look_at.where.query ?? {} } : null,
})));
</script>

<template>
  <CenterRegion :title="word('findings')" :subtitle="word('findingsNote')">
    <SaidLines class="missing" :title="word('missingData')" :said="incident.missing" />
    <FirstFew v-slot="{ rows }" :rows="listed" :most="4">
      <ul class="found">
        <li v-for="one in rows" :key="one.id">
          <h3>{{ isolateFigures(said(one.title)) }}</h3>
          <p>{{ isolateFigures(said(one.said)) }}</p>
          <p class="found__about"><span>{{ said(one.question_name) }}</span><span v-for="line in one.about" :key="line">{{ isolateFigures(line) }}</span></p>
          <p v-if="one.look_at?.said" class="found__look">{{ isolateFigures(said(one.look_at.said)) }}</p>
          <OpenableLink v-if="one.to" class="way" :to="one.to">{{ word('look') }}</OpenableLink>
          <FoldedPart :label="word('method')">
            <SaidLines :said="one.method" />
            <SaidLines :title="word('limitations')" :said="one.limitations" />
          </FoldedPart>
        </li>
      </ul>
    </FirstFew>
  </CenterRegion>
</template>

<style scoped>
.missing { margin-block-end: 14px; }
.found { margin: 0; padding: 0; list-style: none; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.found li { padding: 14px 16px; }
.found li + li { border-block-start: 1px solid var(--border); }
.found h3 { margin: 0; font-size: 15px; font-weight: 650; line-height: 1.6; }
.found p { margin: 4px 0 0; max-width: 46rem; font-size: 14px; line-height: 1.7; }
.found .found__about { display: flex; flex-wrap: wrap; gap: 0 16px; max-width: none; font-size: 13px; color: var(--text-muted); }
.found .found__look { color: var(--text-muted); }
.way { display: inline-flex; align-items: center; min-height: 40px; font-size: 14px; font-weight: 600; color: var(--brand-ink); }
</style>
