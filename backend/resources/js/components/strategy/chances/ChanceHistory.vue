<script setup>
/*
 * Every step an opportunity took, the newest first, on one thread: a bead for each stage it came to, a day said once over what happened on it. A
 * step somebody had to answer stands large with its money and its answer. Nothing in it is changed afterwards.
 */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FirstFew from '../../FirstFew.vue';
import NothingYet from '../../legal/NothingYet.vue';
import StatusChip from '../../StatusChip.vue';
import { asWritten, runs } from '../../../lib/bilingual.js';
import { formatDate, formatDateTime, formatNumber } from '../../../lib/format.js';
import { labelOf, MOVE_TONES, sumOf } from '../../../lib/strategy/chances.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ one: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.history.${key}`, values);
const rows = computed(() => props.one.moves.map((move) => ({
    key: move.id, day: formatDate(move.at, locale.value), isLarge: Boolean(move.budget || move.answered_by || move.state.value !== 'made'), tone: MOVE_TONES[move.state.value], state: move.state.value === 'made' ? null : labelOf(move.state, locale.value), quote: move.because,
    name: move.kind.value === 'mandate' || !move.from || move.from.value === move.to.value ? labelOf(move.kind.value === 'step' ? move.to : move.kind, locale.value) : word('fromTo', { from: labelOf(move.from, locale.value), to: labelOf(move.to, locale.value) }),
    about: [
        word(move.by ? 'by' : 'byCenter', { name: move.by ? asWritten(move.by) : null, when: formatDateTime(move.at, locale.value) }), sentenceOf(move.said, locale.value),
        move.budget ? word('budget', { sum: sumOf(move.budget, locale.value) }) : null, move.is_outside ? word('outside') : null,
        move.person ? word('person', { name: asWritten(move.person.name) }) : null, move.due_on ? word('due', { day: formatDate(move.due_on, locale.value) }) : null,
        move.evidence_id ? word('withEvidence') : null,
        move.answered_by ? word('answered', { name: asWritten(move.answered_by), when: formatDateTime(move.answered_at, locale.value) }) : null,
        move.round > 1 ? word('round', { n: formatNumber(move.round, { locale: locale.value }) }) : null,
    ].filter(Boolean),
})));
</script>

<template>
  <CenterRegion :title="word('title')" :subtitle="word('note')">
    <FirstFew v-if="rows.length > 0" v-slot="{ rows: shown }" :rows="rows" :most="12">
      <ol class="steps">
        <li v-for="(row, at) in shown" :key="row.key" :class="{ 'is-large': row.isLarge, 'is-now': at === 0 }">
          <span class="steps__day">{{ row.day !== shown[at - 1]?.day ? row.day : '' }}</span><i aria-hidden="true" />
          <div class="steps__says">
            <p class="steps__name">{{ row.name }} <StatusChip v-if="row.state" :tone="row.tone" :label="row.state" /></p>
            <div class="steps__about"><p v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</p></div>
            <blockquote v-if="row.quote"><bdi :dir="runs(row.quote, locale)">{{ row.quote }}</bdi></blockquote>
          </div>
        </li>
      </ol>
    </FirstFew>
    <NothingYet v-else :text="word('none')" />
  </CenterRegion>
</template>

<style scoped>
.steps { margin: 0; padding: 0; list-style: none; }
.steps li { display: grid; grid-template-columns: 9rem 22px minmax(0, 1fr); gap: var(--space-4); }
.steps__day { padding-block-start: 2px; font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text-2); text-align: end; }
.steps i { position: relative; justify-self: center; inline-size: 14px; block-size: 14px; margin-block-start: var(--space-1); border-radius: var(--corner-pill); background: var(--body); }
.steps li { position: relative; }
.steps li:not(:last-child) i::after { content: ''; position: absolute; inset-block-start: 18px; inset-inline-start: 6px; inline-size: 2px; block-size: 400vh; background: var(--edge); }
.steps li { overflow: hidden; }
.steps .is-large i { background: linear-gradient(var(--teal-lit), var(--teal-hue)); }
.steps .is-now i { background: var(--bone); }
.steps__says { display: grid; gap: var(--space-1); padding-block-end: var(--space-5); }
.steps p, .steps blockquote { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); overflow-wrap: anywhere; }
.steps blockquote { font-size: var(--type-2); color: var(--text); }
.steps .steps__name { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); }
.steps .is-large .steps__name { font-size: var(--type-4); font-weight: var(--weight-lead); }
@media (min-width: 900px) { .steps__says { grid-template-columns: minmax(0, 1fr) minmax(0, 1.4fr); column-gap: var(--space-5); } .steps blockquote { grid-column: 1 / -1; } }
@media (max-width: 640px) { .steps li { grid-template-columns: 14px minmax(0, 1fr); gap: var(--space-3); } .steps__day { grid-column: 2; text-align: start; } .steps__day:empty { display: none; } .steps i { grid-column: 1; } }
</style>
