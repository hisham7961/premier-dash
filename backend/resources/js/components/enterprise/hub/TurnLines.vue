<script setup>
/*
 * Who heard of an event and what came of it with each. That it is done is the usual and has no word of its own in sight; what
 * waits or was set aside says so first, then why and when it is tried again.
 */
import UiIcon from '../../UiIcon.vue';
import { isUnsettled, say } from '../../../lib/enterprise/hub.js';
import { formatDateTime } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ turns: { type: Array, required: true } });
const { t, tn, locale } = useI18n();
const isDone = (turn) => turn.state.code === 'done';
const more = (turn) => inOneLine([turn.tries > 0 ? tn('enterprise.hub.trace.tries', turn.tries) : null, turn.next_at ? t('enterprise.hub.trace.next', { at: formatDateTime(turn.next_at, locale.value) }) : null], locale.value);
</script>

<template>
  <ul class="turns">
    <li v-for="turn in turns" :key="turn.hearer.code">
      <UiIcon v-if="isDone(turn)" name="done" :size="22" />
      <i v-else :class="{ 'is-open': isUnsettled(turn.state) }" aria-hidden="true" />
      <div>
        <h3>{{ say(turn.hearer, locale) }}<span :class="{ 'sr-only': isDone(turn) }">{{ ' ' }}{{ say(turn.state, locale) }}</span></h3>
        <p v-if="turn.came ?? turn.why">{{ isolateFigures(say(turn.came ?? turn.why, locale)) }}</p>
        <p v-if="more(turn)">{{ isolateFigures(more(turn)) }}</p>
      </div>
    </li>
  </ul>
</template>

<style scoped>
.turns { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.turns li { display: grid; grid-template-columns: 22px minmax(0, 1fr); gap: var(--space-3); }
.turns i { place-self: start center; inline-size: 18px; block-size: 18px; border: 2px solid currentcolor; border-radius: var(--corner-pill); }
.turns i.is-open { border-style: dashed; }
.turns h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.turns h3 span { font-weight: var(--weight-text); }
.turns p { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
</style>
