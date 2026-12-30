<script setup>
/* The way of an account that is still being connected: which of its steps are done, which one is now, and what lies ahead. */
import UiIcon from '../../UiIcon.vue';
import { say } from '../../../lib/enterprise/hub.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ /** `steps` of `GET accounts/{account}/life`. */ steps: { type: Array, required: true } });
const { t, locale } = useI18n();
</script>

<template>
  <ol class="steps" :aria-label="t('enterprise.center.steps.list')">
    <li v-for="one in steps" :key="one.key" :class="`is-${one.state}`" :aria-current="one.state === 'now' ? 'step' : undefined">
      <i aria-hidden="true"><UiIcon v-if="one.state === 'done'" name="check" :size="14" /></i>
      <span>{{ say(one.title, locale) }}<span class="heard">, {{ t(`enterprise.center.steps.${one.state}`) }}</span></span>
    </li>
  </ol>
</template>

<style scoped>
.steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: var(--space-5) 0; margin: 0; padding: 0; list-style: none; }
.steps li { position: relative; display: grid; align-content: start; gap: var(--space-2); padding-inline-end: var(--space-3); font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-head); }
/* The way between two of them: solid as far as it was gone. */
.steps li::before { content: ''; position: absolute; inset-block-start: 12px; inset-inline: 30px 4px; border-block-start: 2px dashed color-mix(in srgb, var(--text) 26%, transparent); }
.steps .is-done::before { border-block-start: 3px solid var(--teal-hue); inset-block-start: 11px; }
.steps li:last-child::before { content: none; }
.steps i { display: grid; place-items: center; inline-size: 26px; block-size: 26px; border: 2px solid var(--border-control); border-radius: var(--corner-pill); }
.steps .is-done i { color: var(--teal-on); background: var(--teal-hue); border-color: var(--teal-hue); }
.steps .is-now i { border: 7px solid var(--lime-to); }
.steps .is-waits i { border: 2px dashed var(--amber-hue); }
.steps .is-later { color: var(--text-muted); }
.heard { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
@media (max-width: 760px) { .steps { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: var(--space-4) 0; } }
</style>
