<script setup>
/* The meetings that are held now, each a way into its room. */
import { isolateFigures } from '../../figureText.js';
import { sitIn } from '../../../lib/workforce/office.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({ gatherings: { type: Array, required: true } });
defineEmits(['pick']);
const { t, tn } = useI18n();
</script>

<template>
  <section class="meetings">
    <h3>{{ t('workforce.office.needs.meetings') }}</h3>
    <button v-for="one in gatherings" :key="one.id" type="button" class="meetings__one" :disabled="!one.room" @click="$emit('pick', one.room)"><bdi>{{ one.subject ?? t('workforce.office.panel.meetingClosed') }}</bdi><small>{{ isolateFigures(tn('workforce.office.needs.sit', sitIn(one))) }}</small></button>
  </section>
</template>

<style scoped>
.meetings { display: grid; gap: var(--space-2); margin-block-start: var(--space-3); }
.meetings h3 { margin: 0; font-size: var(--type-0); font-weight: var(--weight-name); color: var(--hq-muted); }
.meetings__one { display: grid; gap: 0; width: 100%; padding: var(--space-3) var(--space-4); font: inherit; font-size: var(--type-2); font-weight: var(--weight-figure); text-align: start; color: var(--hq-ink); background: var(--hq-tint); border: 0; border-radius: var(--corner-inner); cursor: pointer; overflow-wrap: anywhere; }
.meetings__one:disabled { cursor: default; }
.meetings__one small { font-size: var(--type-0); font-weight: 500; color: var(--hq-muted); }
.meetings__one:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
</style>
