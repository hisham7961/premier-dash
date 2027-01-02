<script setup>
/* Figures that are read and not looked at: side by side on one piece, each with its movement, its note and the course it came with. `facts` as `useTiles` reads them. */
import { computed } from 'vue';
import NoteLine from '../../ui/NoteLine.vue';
import { formatList } from '../../../lib/format.js';
import { isAvailable, isRange } from '../../../lib/metric.js';
import { useI18n } from '../../../i18n/index.js';
import BigFigure from './BigFigure.vue';
import ChangeBadge from '../../ChangeBadge.vue';
import OpenableName from '../../OpenableName.vue';
import Piece from '../../layout/Piece.vue';
import Tiny from '../../marks/Tiny.vue';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({ facts: { type: Array, required: true }, /** It stands under a block and beside the lead, narrow and tall. */ narrow: Boolean });

const { t, locale } = useI18n();
/** Three and more that nobody knows are one line of their names, and what each would say is folded under it: a row of empty places tells nothing six times. */
const unknown = computed(() => { const none = props.facts.filter(({ value }) => !isAvailable(value) && !isRange(value)); return none.length > 2 ? none : []; });
const shown = computed(() => props.facts.filter((one) => !unknown.value.includes(one)));
</script>

<template>
  <Piece as="dl" class="facts" :class="{ 'facts--narrow': narrow }">
    <div v-for="one in shown" :key="one.key" class="facts__one">
      <dt><OpenableName :to="one.link">{{ one.label }}</OpenableName></dt>
      <dd class="big facts__value"><BigFigure :metric="one.value" /></dd>
      <dd v-if="one.moved || one.before || one.note" class="facts__small"><ChangeBadge v-if="one.moved" :percent="one.change" :said="one.moved" :favourable="one.welcome" :unjudged="one.welcome === null" /><span v-if="one.before" class="figures">{{ one.before }}</span>{{ ' ' }}<span v-if="one.note">{{ isolateFigures(one.note) }}</span></dd>
      <dd v-if="one.hasCourse" class="facts__course"><Tiny :values="one.course" hue="teal" :height="28" :label="t('enterprise.ground.course', { title: one.label })" /></dd>
    </div>
    <div v-if="unknown.length > 0" class="facts__unknown">
      <dt><i aria-hidden="true" />{{ t('metric.unavailable') }}</dt>
      <dd>{{ formatList(unknown.map(({ label }) => label), locale) }}</dd>
      <dd v-if="unknown.some(({ note }) => note)" class="facts__small"><NoteLine :notes="unknown.filter(({ note }) => note).map(({ label, note }) => isolateFigures(`${label}: ${note.replace(/[.\s]+$/, '')}.`))" /></dd>
    </div>
  </Piece>
</template>

<style scoped>
.facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 168px), 1fr)); align-content: center; gap: var(--space-1); margin: 0; padding: var(--space-2); }
.facts--narrow { grid-template-columns: repeat(2, minmax(0, 1fr)); align-content: space-evenly; }
.facts__one { min-width: 0; padding: var(--space-3) var(--space-4); }
.facts__one dt { color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-head); }
.facts__one dd { margin: var(--space-2) 0 0; }
.facts__unknown { grid-column: 1 / -1; padding: var(--space-3) var(--space-4); }
.facts__unknown dt { display: flex; align-items: center; gap: var(--space-2); color: var(--text-3); font-size: var(--type-1); }
.facts__unknown dt i { flex: none; inline-size: 34px; block-size: 14px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 5px); }
.facts__unknown dd { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.facts__value { font-size: var(--figure-middle); }
.facts__one .facts__small { margin: var(--space-1) 0 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.facts__one .facts__course { max-inline-size: 160px; margin-block-start: var(--space-3); }
.facts__one :deep(a) { color: inherit; text-decoration-color: var(--edge); text-underline-offset: 0.3em; }
@media (max-width: 640px) { .facts { grid-template-columns: repeat(2, minmax(0, 1fr)); } .facts__one { padding: var(--space-3); } }
</style>
