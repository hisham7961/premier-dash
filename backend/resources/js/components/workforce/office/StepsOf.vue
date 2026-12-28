<script setup>
/* The steps of the work that is done now, each with how it stands. A step that is closed to this reader says so by itself. */
import FoldedPart from '../../legal/FoldedPart.vue';
import UiIcon from '../../UiIcon.vue';
import { inLocale } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ steps: { type: Array, required: true } });
const { tn, locale } = useI18n();
const ICONS = { done: 'check', kept: 'check', running: 'running', waiting: 'pending', skipped: 'minus', asks: 'definitions', refused: 'blocked', failed: 'alert', stopped: 'stop', unclear: 'unknown' };
</script>

<template>
  <FoldedPart :label="tn('workforce.office.panel.steps', steps.length)">
    <ol class="steps">
      <li v-for="one in steps" :key="one.position" :class="`steps__one--${one.state}`">
        <UiIcon :name="ICONS[one.state] ?? 'unknown'" :size="15" />
        <span><bdi>{{ inLocale(one, 'title', locale) }}</bdi><small>{{ isolateFigures(inLocale(one.state_text, 'text', locale)) }}</small></span>
      </li>
    </ol>
  </FoldedPart>
</template>

<style scoped>
.steps { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.steps li { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: var(--space-2); color: var(--hq-muted); }
.steps li > :first-child { margin-block-start: var(--space-1); }
.steps span { display: flex; flex-wrap: wrap; gap: 0 var(--space-2); overflow-wrap: anywhere; }
.steps small { font-size: var(--type-0); color: var(--hq-muted); }
.steps__one--done > :first-child, .steps__one--kept > :first-child { color: var(--hq-lead); }
.steps .steps__one--running { font-weight: var(--weight-figure); color: var(--hq-ink); }
</style>
