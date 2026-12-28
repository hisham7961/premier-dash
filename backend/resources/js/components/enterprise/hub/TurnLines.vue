<script setup>
/* Who heard of an event, a line each: how it stands with them, what came of it or why nothing did, and when it is tried again. */
import StatusChip from '../../StatusChip.vue';
import { STATE, say } from '../../../lib/enterprise/hub.js';
import { formatDateTime } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ turns: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const more = (turn) => [
    say(turn.came ?? turn.why, locale.value), turn.tries > 0 ? tn('enterprise.hub.trace.tries', turn.tries) : null,
    turn.next_at ? t('enterprise.hub.trace.next', { at: formatDateTime(turn.next_at, locale.value) }) : null,
].filter(Boolean);
</script>

<template>
  <ul class="turns">
    <li v-for="turn in turns" :key="turn.hearer.code">
      <span class="turns__who">{{ say(turn.hearer, locale) }}</span>
      <StatusChip :tone="STATE[turn.state.code]" :label="say(turn.state, locale)" />
      <span v-for="line in more(turn)" :key="line" class="turns__more">{{ isolateFigures(line) }}</span>
    </li>
  </ul>
</template>

<style scoped>
.turns { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.turns li { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.turns__who { font-weight: 500; color: var(--text); }
.turns__more { color: var(--text-muted); }
</style>
