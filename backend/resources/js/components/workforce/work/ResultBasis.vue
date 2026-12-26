<script setup>
/* What a result rests on: how much of it was read, what stayed unknown, what was taken for given, and the sources with their day. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import OpenableName from '../../OpenableName.vue';
import SaidLines from '../../strategy/SaidLines.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ result: { type: Object, required: true } });

const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
const within = (group, key) => t(`workforce.work.result.${group}.${key}`, {}, '') || word(`${group}.other`);

const coverage = computed(() => props.result.coverage.map((one) => word('coverageOf', { ...one, what: within('what', one.what) })));
const unknown = computed(() => props.result.unknown.map(({ why }) => why));
const assumptions = computed(() => props.result.assumptions.map(({ words }) => ({ text: words.en, text_ar: words.ar })));
</script>

<template>
  <div class="basis">
    <section v-if="result.opened?.length > 0">
      <h3>{{ word('opened') }}</h3>
      <ul><li v-for="(one, at) in result.opened" :key="at"><OpenableName :to="one.to"><bdi>{{ inLocale(one, 'title', locale) ?? within('sourceKind', one.kind) }}</bdi></OpenableName><p class="basis__of"><span v-if="one.title">{{ within('sourceKind', one.kind) }}</span><span v-if="!one.to">{{ word('openedClosed') }}</span></p></li></ul>
    </section>
    <section v-if="coverage.length > 0"><h3>{{ word('coverage') }}</h3><p v-for="line in [...new Set(coverage)]" :key="line">{{ isolateFigures(line) }}</p></section>
    <SaidLines :said="unknown" :title="word('unknown')" />
    <SaidLines :said="assumptions" :title="word('assumptions')" />
    <section>
      <h3>{{ word('sources') }}</h3>
      <p v-if="result.sources.length === 0">{{ word('noSources') }}</p>
      <FirstFew v-else v-slot="{ rows }" :rows="result.sources" :most="8">
        <ul>
          <li v-for="(one, at) in rows" :key="`${one.kind}-${one.id}-${at}`"><bdi>{{ inLocale(one, 'title', locale) ?? within('sourceKind', one.kind) }}</bdi><p class="basis__of"><span v-if="one.title">{{ within('sourceKind', one.kind) }}</span><span v-if="one.as_of">{{ isolateFigures(`${word('asOf')} ${formatDate(one.as_of, locale)}`) }}</span></p></li>
        </ul>
      </FirstFew>
    </section>
  </div>
</template>

<style scoped>
.basis { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; padding: 16px 18px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.basis h3 { margin: 0 0 4px; font-size: 13.5px; font-weight: 600; color: var(--text-muted); }
.basis p, .basis ul { margin: 0; padding: 0; font-size: 14px; line-height: 1.7; color: var(--text); }
.basis ul { list-style: none; }
.basis li { padding: 6px 0; font-size: 14px; line-height: 1.6; color: var(--text); overflow-wrap: anywhere; }
.basis .basis__of { display: flex; flex-wrap: wrap; gap: 0 14px; font-size: 13px; color: var(--text-muted); }
</style>
