<script setup>
/* What the keys and the hand do on the picture. Every one of it is a button or a field as well. */
import { useI18n } from '../../../i18n/index.js';

const { t } = useI18n();
const word = (key) => t(`workforce.arrange.keys.${key}`);
const KEYS = [['N', 'next'], ['Enter', 'into'], ['Esc', 'out'], ['↑ ↓ ← →', 'move'], ['R', 'turn'], ['Ctrl D', 'copy'], ['Delete', 'remove'], ['Ctrl Z', 'undo']];
</script>

<template>
  <details class="keys">
    <summary>{{ word('title') }}</summary>
    <p>{{ word('hand') }}</p>
    <dl><div v-for="[key, does] in KEYS" :key="key"><dt><kbd dir="ltr">{{ key }}</kbd></dt><dd>{{ word(does) }}</dd></div></dl>
  </details>
</template>

<style scoped>
.keys { padding-inline: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
summary { cursor: pointer; font-weight: var(--weight-name); }
summary:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: 2px; }
p { margin: var(--space-2) 0; max-width: 80ch; }
dl { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: var(--space-1) var(--space-4); margin: 0; }
dl div { display: flex; gap: var(--space-2); }
dd { margin: 0; }
kbd { display: inline-block; min-width: 26px; padding: 0 var(--space-2); border: 1px solid var(--border-strong); border-radius: var(--corner-mark); background: var(--surface-sunken); color: var(--text); font-family: inherit; font-size: var(--type-0); text-align: center; }
</style>
