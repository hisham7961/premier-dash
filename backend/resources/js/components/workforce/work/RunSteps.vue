<script setup>
/*
 * The steps of one attempt in their order: what was done, what goes on, what comes, and of what was left out or
 * went wrong, why. Each was written down when it happened. Nobody guesses how long one takes.
 */
import StateMark from '../shared/StateMark.vue';
import WaysOut from '../shared/WaysOut.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatList, formatTime } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** The `steps` of `GET orders/{order}/runs/{run}`. */
    steps: { type: Array, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.work.step.${key}`, values);

const gave = ({ gave: it }) => {
    const parts = it ? ['figures', 'tables', 'findings', 'sources', 'unknown'].filter((name) => it[name] > 0).map((name) => tn(`workforce.work.step.gave.${name}`, it[name])) : [];

    return parts.length > 0 ? `${word('gaveLead')}: ${formatList(parts, locale.value)}` : null;
};
const about = (step) => [
    step.ended_at ? formatTime(step.ended_at, locale.value) : step.began_at ? word('began', { when: formatTime(step.began_at, locale.value) }) : null,
    step.tries > 1 ? tn('workforce.work.step.tries', step.tries) : null,
    step.may_be_missing && ['waiting', 'skipped'].includes(step.state) ? word('optional') : null,
].filter(Boolean);
</script>

<template>
  <ol class="steps">
    <li v-for="step in steps" :key="step.position" :class="{ 'steps--coming': step.state === 'waiting' }">
      <p class="steps__title">{{ isolateFigures(inLocale(step, 'title', locale) ?? word(`kinds.${step.kind}`)) }}</p>
      <StateMark v-if="step.state !== 'done' || step.why" of="step" :state="step.state" :why="step.why" />
      <!-- What the work came to a halt at is told above. This one was left out, and the work went on. -->
      <WaysOut v-if="step.state === 'skipped'" :ways="step.ways" />
      <p v-if="gave(step)" class="steps__about">{{ isolateFigures(gave(step)) }}</p>
      <p v-if="step.is_closed_to_you" class="steps__about">{{ word('closed') }}</p>
      <p v-if="about(step).length > 0" class="steps__about steps__when"><span v-for="one in about(step)" :key="one">{{ isolateFigures(one) }}</span></p>
    </li>
  </ol>
</template>

<style scoped>
.steps { container: steps / inline-size; list-style: none; margin: 0; padding: 0; }
.steps li { padding: var(--space-3) 0; color: var(--text-muted); font-variant-numeric: tabular-nums; }
.steps p { margin: 0; }
.steps__title { font-size: var(--type-2); font-weight: 500; line-height: var(--leading-body); color: var(--text); }
.steps--coming .steps__title { font-weight: 500; color: var(--text-muted); }
.steps__about { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); }
/* When a step ended stands across from its name where there is room for both. */
@container steps (min-width: 480px) {
  .steps li { display: grid; grid-template-columns: minmax(0, 1fr) auto; column-gap: var(--space-5); align-items: baseline; }
  .steps li > * { grid-column: 1 / -1; }
  .steps li > .steps__title { grid-area: 1 / 1; }
  .steps li > .steps__when { grid-area: 1 / 2; }
}
</style>
